"""Browser tests for the Finance Hub tabs, predictions on Coming up, and Pause / Skip, on a desktop and a phone.

Run: npm run build, then python -I tests/Browser/finance_hub_test.py
Same throwaway SQLite setup as expense_forms_test.py. Set SHOTS=<folder> to keep screenshots.
"""

import os
import re
import sys
import unittest
from datetime import date, timedelta
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402
from phone_pages_test import OVERFLOW  # noqa: E402
from recurring_test import CLEAR  # noqa: E402

from playwright.sync_api import expect  # noqa: E402

TABS = {'All': '/finance', 'Personal expenses': '/finance?view=personal', 'Normal expenses': '/finance?view=normal'}

# Text of a card that reaches outside it, also when the page itself is not too wide
OUTSIDE_CARD = """() => [...document.querySelectorAll('main .rc-stat, main .rc-card, main .rounded-2xl, main .rounded-3xl')].flatMap((card) => {
    const edge = card.getBoundingClientRect();
    // A table scrolls sideways in its own box
    return [...card.querySelectorAll('*')].filter((item) => !item.closest('.rc-scroll, .overflow-x-auto') && item.getBoundingClientRect().right > edge.right + 1).map((item) => item.textContent.trim().slice(0, 40));
}).slice(0, 5)"""


# A ₹500 expense of today with ₹100 refunded, and ₹50 given back from an income of today
REFUND = r'''
$user = App\Models\User::query()->whereHas("roles")->orderBy("id")->first();
$expense = App\Models\Expense::create(["user_id" => $user->id, "amount" => 500, "date" => today(), "time" => "10:00", "description" => "Returned shoes", "payment_method" => "Cash"]);
App\Models\MoneyBack::create(["user_id" => $user->id, "kind" => "refund", "expense_id" => $expense->id, "amount" => 100, "payment_method" => "Cash", "date" => today()]);
$income = App\Models\Income::create(["user_id" => $user->id, "amount" => 800, "date" => today(), "time" => "09:00", "source" => "Shared cab", "payment_method" => "Cash"]);
App\Models\MoneyBack::create(["user_id" => $user->id, "kind" => "given_back", "income_id" => $income->id, "amount" => 50, "payment_method" => "Cash", "date" => today()]);
'''


class BrowserChecks:
    """One logged-in browser with the sample data, for a list of screen sizes."""

    name = ''
    sizes: list[tuple[int, int]] = []
    phone = False

    @classmethod
    def setUpClass(cls) -> None:
        cls.playwright = harness.sync_playwright().start()
        cls.browser = harness.launch_browser(cls.playwright)
        width, height = cls.sizes[0]
        cls.context = cls.browser.new_context(
            viewport={'width': width, 'height': height}, is_mobile=cls.phone, has_touch=cls.phone, base_url=harness.state['base'])
        cls.page = cls.context.new_page()
        cls.page.set_default_timeout(8000)
        cls.errors: list[str] = []
        cls.page.on('pageerror', lambda error: cls.errors.append(str(error)))
        cls.page.on('console', lambda message: cls.errors.append(message.text) if message.type == 'error' else None)
        page = cls.page
        page.goto('/login')
        page.fill('input[name="login"]', harness.EMAIL)
        page.fill('input[name="password"]', harness.PASSWORD)
        page.locator('form').filter(has=page.locator('input[name="password"]')).locator('button[type="submit"]').click()
        page.wait_for_url('**/dashboard')

    @classmethod
    def tearDownClass(cls) -> None:
        cls.context.close()
        cls.browser.close()
        cls.playwright.stop()

    def setUp(self) -> None:
        harness.artisan(harness.state['env'], 'tinker', '--execute', CLEAR)
        self.errors.clear()
        self.resize(*self.sizes[0])

    def tearDown(self) -> None:
        self.assertEqual([], self.errors)

    def resize(self, width: int, height: int) -> None:
        self.page.set_viewport_size({'width': width, 'height': height})

    def shot(self, name: str, full: bool = False) -> None:
        if os.environ.get('SHOTS'):
            self.page.wait_for_timeout(250)
            self.page.screenshot(path=os.path.join(os.environ['SHOTS'], f'{self.name}-{name}.png'), full_page=full)

    def press(self, target) -> None:
        target.scroll_into_view_if_needed()
        self.page.wait_for_timeout(150)
        target.tap() if self.phone else target.click()

    def row(self, name: str):
        return self.page.locator('table.rc tbody tr').filter(has=self.page.locator('.rc-name').get_by_text(name, exact=True))

    def menu(self, name: str, item: str) -> None:
        self.press(self.row(name).locator('[data-ra-btn]'))
        self.press(self.page.locator('.ra-menu:visible').get_by_text(item, exact=True))


class HubChecks(BrowserChecks):
    def test_the_tabs_and_the_month(self) -> None:
        page = self.page
        for label, path in TABS.items():
            for width, height in self.sizes:
                with self.subTest(label, width=width):
                    self.resize(width, height)
                    page.goto(path)
                    expect(page.locator('.scroll-tabs [aria-current="page"]')).to_have_text(label)
                    self.assertEqual([], page.evaluate(OVERFLOW))
                    tops = page.eval_on_selector_all('.scroll-tabs a', 'tabs => [...new Set(tabs.map((tab) => Math.round(tab.getBoundingClientRect().top)))]')
                    self.assertEqual(1, len(tops), 'the three tabs are on one line')
                    tab = page.locator('.scroll-tabs [aria-current="page"]').bounding_box()
                    self.assertGreaterEqual(tab['x'], 0)
                    self.assertLessEqual(tab['x'] + tab['width'], width)
                    self.assertEqual([], page.evaluate(OUTSIDE_CARD))
                    self.shot(f'hub-{label.split()[0].lower()}-{width}', full=True)
        self.resize(*self.sizes[0])
        page.goto('/finance')
        self.press(page.locator('.scroll-tabs').get_by_text('Normal expenses'))
        page.wait_for_url('**/finance?view=normal')
        self.press(page.locator('.hub-month a').first)
        page.wait_for_url(re.compile(r'view=normal&month=\d{4}-\d\d'))
        expect(page.locator('.scroll-tabs [aria-current="page"]')).to_have_text('Normal expenses')
        self.assertEqual([], page.evaluate(OVERFLOW))

    def test_a_prediction_from_start_to_real(self) -> None:
        page = self.page
        page.goto('/finance/coming-up')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            self.shot(f'coming-up-{width}', full=True)
        self.resize(*self.sizes[0])

        self.press(page.get_by_role('button', name='+ Add prediction'))
        dialog = page.locator('#rec-plan')
        expect(dialog).to_be_visible()
        self.press(dialog.get_by_role('button', name='Save'))
        expect(dialog.locator('.fe-msg:visible').first).to_be_visible()
        dialog.locator('input[name="name"]').fill('New tyres')
        dialog.locator('input[name="amount"]').fill('abc')
        self.press(dialog.get_by_role('button', name='Save'))
        expect(dialog.locator('.fe-msg:visible')).to_have_text('Enter a number, 0 or more.')
        self.shot('prediction')
        dialog.locator('input[name="amount"]').fill('1500')
        dialog.locator('input[name="due_on"]').fill((date.today() + timedelta(days=6)).isoformat())

        # The category list follows the type, and stays inside the screen
        expect(dialog.locator('[data-plan-book="personal"]')).to_be_hidden()
        dialog.locator('select[name="book"]').select_option('personal')
        expect(dialog.locator('[data-plan-book="normal"]')).to_be_hidden()
        dialog.locator('select[name="book"]').select_option('normal')
        self.press(dialog.locator('[data-plan-book="normal"] .ss-btn'))
        popup = page.locator('.ss-pop:visible')
        expect(popup).to_be_visible()
        page.wait_for_timeout(300)
        expect(popup).to_be_visible()
        box = popup.bounding_box()
        self.assertGreaterEqual(box['x'], 0)
        self.assertLessEqual(box['x'] + box['width'], page.viewport_size['width'])
        self.assertLessEqual(box['y'] + box['height'], page.viewport_size['height'] + 1)
        self.shot('prediction-category')
        self.press(popup.get_by_text('Transport', exact=True).first)
        self.press(dialog.get_by_role('button', name='Save'))
        expect(self.row('New tyres')).to_contain_text('₹1,500')

        # Edit shows what was saved, also in the category button
        self.menu('New tyres', 'Edit')
        expect(dialog.locator('input[name="name"]')).to_have_value('New tyres')
        expect(dialog.locator('[data-plan-book="normal"] .ss-btn')).to_contain_text('Transport')
        dialog.locator('input[name="amount"]').fill('1600')
        self.press(dialog.get_by_role('button', name='Save'))
        expect(self.row('New tyres')).to_contain_text('₹1,600')

        # After Edit, Add starts empty again
        self.press(page.get_by_role('button', name='+ Add prediction'))
        expect(dialog.locator('input[name="name"]')).to_have_value('')
        expect(dialog.locator('[data-plan-book="normal"] .ss-btn')).to_contain_text('Choose later')
        self.press(dialog.get_by_role('button', name='Cancel'))

        self.press(self.row('New tyres').get_by_role('link', name='Make it real'))
        page.wait_for_url(re.compile(r'/finance/expenses/create\?planned=\d+'))
        expect(page.locator('main input[name="description"]')).to_have_value('New tyres')
        page.locator('main input[name="amount"]').first.fill('1550')
        page.keyboard.press('Control+Enter')
        page.wait_for_url(re.compile(r'/finance/expenses(\?|$)'))
        expect(page.locator('main')).to_contain_text('New tyres')
        page.goto('/finance/coming-up')
        expect(self.row('New tyres')).to_have_count(0)

    def test_delete_a_prediction(self) -> None:
        self.page.goto('/finance/coming-up')
        self.menu('Bike service', 'Delete')
        self.press(self.page.locator('dialog[open], [role="dialog"]:visible').last.get_by_text('Delete', exact=True).last)
        expect(self.row('Bike service')).to_have_count(0)

    def test_skip_pause_and_resume(self) -> None:
        page = self.page
        page.goto('/finance/coming-up')
        before = self.row('Broadband bill').locator('td').first.inner_text()
        self.menu('Broadband bill', 'Skip this time')
        expect(page.locator('main')).to_contain_text('Coming up')
        expect(self.row('Broadband bill').filter(has_text=before)).to_have_count(0)

        page.goto('/finance/recurring')
        self.menu('Broadband bill', 'Undo skip')
        self.menu('Broadband bill', 'Pause')
        dialog = page.locator('#rec-pause')
        expect(dialog.get_by_role('heading')).to_have_text('Pause Broadband bill')
        self.shot('pause')
        self.press(dialog.get_by_role('button', name='Pause'))
        paused = page.locator('section.rc-card').filter(has=page.get_by_role('heading', name='Paused', exact=True))
        expect(paused).to_contain_text('Broadband bill')
        self.assertEqual([], page.evaluate(OVERFLOW))
        self.shot('paused', full=True)
        page.goto('/finance/coming-up')
        expect(self.row('Broadband bill')).to_have_count(0)

        page.goto('/finance/recurring')
        self.menu('Broadband bill', 'Resume')
        expect(paused.filter(has_text='Broadband bill')).to_have_count(0)
        expect(self.row('Broadband bill')).to_be_visible()

    def test_hub_links_open_their_page(self) -> None:
        page = self.page
        page.goto('/finance')
        links = page.eval_on_selector_all('main a[href]', 'links => [...new Set(links.map((link) => link.href))]')
        self.assertGreater(len(links), 20)
        for link in links:
            with self.subTest(link):
                self.assertLess(page.goto(link).status, 400)


    def test_given_back_income_shows_next_to_the_totals(self) -> None:
        page = self.page
        harness.artisan(harness.state['env'], 'tinker', '--execute', REFUND)
        pages = {'dashboard': '/dashboard', 'hub': '/finance', 'reports': '/reports', 'income-report': '/reports/pdf?put[]=income&show[]=list'}
        for name, path in pages.items():
            for width, height in self.sizes:
                with self.subTest(name, width=width):
                    self.resize(width, height)
                    page.goto(path)
                    note = page.get_by_text(re.compile(r'₹50(\.00)? given back')).locator('visible=true').first
                    expect(note).to_be_visible()
                    note.scroll_into_view_if_needed()
                    self.shot(f'given-{name}-{width}')
                    self.assertEqual([], page.evaluate(OVERFLOW))

    def test_money_back_shows_next_to_the_totals(self) -> None:
        page = self.page
        harness.artisan(harness.state['env'], 'tinker', '--execute', REFUND)
        today = date.today().isoformat()
        pages = {
            'dashboard': '/dashboard', 'hub': '/finance?view=normal', 'calendar': f'/calendar?date={today}',
            'analytics': '/analytics', 'all': '/finance/all-expenses', 'breakdown': '/finance/expenses/breakdown',
            'report': '/reports/pdf?put[]=expenses&show[]=list',
        }
        for name, path in pages.items():
            for width, height in self.sizes:
                with self.subTest(name, width=width):
                    self.resize(width, height)
                    page.goto(path)
                    note = page.get_by_text(re.compile(r'₹100(\.00)? back')).locator('visible=true').first
                    expect(note).to_be_visible()
                    note.scroll_into_view_if_needed()
                    self.shot(f'back-{name}-{width}')
                    self.assertEqual([], page.evaluate(OVERFLOW))

class DesktopHub(HubChecks, unittest.TestCase):
    name = 'desktop'
    sizes = [(1371, 600), (768, 1024), (1024, 768), (1180, 800), (1440, 900), (1920, 1080)]


class PhoneHub(HubChecks, unittest.TestCase):
    name = 'phone'
    sizes = [(390, 844), (320, 640), (360, 740), (430, 932)]
    phone = True


if __name__ == '__main__':
    harness.start_app()
    try:
        passed = unittest.main(argv=sys.argv[:1], exit=False, verbosity=2).result.wasSuccessful()
    finally:
        harness.stop_app()
    sys.exit(0 if passed else 1)
