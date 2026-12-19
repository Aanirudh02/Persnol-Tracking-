"""Phone check (360 px): every finance page fits the screen and its menus work, on the throwaway SQLite app.

Run: npm run build, then python -I tests/Browser/phone_pages_test.py
"""

import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402

from playwright.sync_api import expect  # noqa: E402

PAGES = [
    '/finance/friends', '/finance/friends/1', '/finance/friends/1/edit', '/finance/friend-splits',
    '/finance/credits?type=credit', '/finance/credits?type=debt&add=1',
    '/finance/expenses', '/finance/expenses?search=tea', '/finance/expenses/create',
    '/finance/personal-expenses', '/finance/personal-expenses/create', '/finance/income',
    '/calendar', '/finance/limits', '/notes', '/notes/create', '/todos', '/todos/create', '/activities/create', '/scooter/create',
    '/reports', '/reports/make?period=all', '/reports/pdf?period=all&put[]=income&put[]=expenses&put[]=personal&put[]=limits&show[]=charts&show[]=tallies&show[]=list', '/finance', '/finance?view=personal', '/finance?view=normal',
    '/settings#income', '/finance/all-expenses', '/settings#choices', '/finance/bulk-entry', '/finance/family', '/finance/family?tab=moves', '/finance/family?tab=who', '/finance/family/members/1', '/finance/family/members/2',
    '/finance/recurring', '/finance/recurring/personal', '/finance/recurring/income', '/finance/coming-up',
    '/finance/recurring/normal/add', '/finance/recurring/items/1', '/finance/recurring/items/2', '/finance/recurring/items/1/edit',
]

# Anything wider than the screen that is not inside its own sideways-scrolling box
OVERFLOW = """() => {
    const width = document.documentElement.clientWidth;
    const found = document.documentElement.scrollWidth > width + 1 ? ['page ' + document.documentElement.scrollWidth] : [];
    document.querySelectorAll('main *, .ra-menu *').forEach((element) => {
        const box = element.getBoundingClientRect();
        if (!box.width || box.right <= width + 1) return;
        for (let parent = element.parentElement; parent && parent !== document.body; parent = parent.parentElement) {
            if (/(auto|scroll|hidden|clip)/.test(getComputedStyle(parent).overflowX)) return;
        }
        found.push(element.tagName + '.' + String(element.className).slice(0, 60) + ' ' + Math.round(box.right));
    });
    return found.slice(0, 5);
}"""


class PhonePagesTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        harness.artisan(harness.state['env'], 'tinker', '--execute', 'require "tests/Browser/phone_pages_seed.php";')
        cls.playwright = harness.sync_playwright().start()
        cls.browser = harness.launch_browser(cls.playwright)
        cls.context = cls.browser.new_context(
            viewport={'width': 360, 'height': 780}, is_mobile=True, has_touch=True, base_url=harness.state['base'])
        cls.page = cls.context.new_page()
        cls.errors = []
        cls.page.on('pageerror', lambda error: cls.errors.append(str(error)))
        cls.page.goto('/login')
        cls.page.fill('input[name="login"]', harness.EMAIL)
        cls.page.fill('input[name="password"]', harness.PASSWORD)
        cls.page.locator('form').filter(has=cls.page.locator('input[name="password"]')).locator('button[type="submit"]').click()
        cls.page.wait_for_url('**/dashboard')

    @classmethod
    def tearDownClass(cls) -> None:
        cls.context.close()
        cls.browser.close()
        cls.playwright.stop()

    def test_pages_fit_the_screen(self) -> None:
        for path in PAGES:
            with self.subTest(path):
                response = self.page.goto(path)
                self.assertEqual(200, response.status)
                self.assertEqual([], self.page.evaluate(OVERFLOW))
        self.assertEqual([], self.errors)

    def test_a_line_opens_in_place_and_its_menu_is_a_sheet(self) -> None:
        self.page.goto('/finance/credits?type=credit')
        line = self.page.locator('[data-ledger-toggle]').first
        line.click()
        expect(line).to_have_attribute('aria-expanded', 'true')
        self.assertEqual([], self.page.evaluate(OVERFLOW))
        self.page.get_by_role('button', name='File as').first.click()
        menu = self.page.locator('.ra-menu:visible')
        expect(menu).to_have_count(1)
        box = menu.bounding_box()
        self.assertEqual(360, round(box['width']))
        self.page.keyboard.press('Escape')
        expect(menu).to_have_count(0)


    def test_each_recurring_item_has_a_history_button_in_view(self) -> None:
        for name in ('Airtel recharge', 'Broadband bill', 'Gym membership'):
            self.page.goto('/finance/recurring')
            button = self.page.get_by_role('link', name=f'History: {name}').first
            box = button.bounding_box()
            self.assertLess(box['x'] + box['width'], 360)
            button.click()
            expect(self.page.locator('main h1')).to_have_text(name)
        self.page.goto('/finance/recurring')
        self.page.get_by_role('link', name='History: Airtel recharge').click()
        # The amounts are in view without sliding the table
        amount = self.page.locator('section[aria-label="Entries"] td[data-l="Amount"]').first.bounding_box()
        self.assertLess(amount['x'] + amount['width'], 360)

    def test_the_other_lists_are_tables_too(self) -> None:
        for path in ('/finance/recurring', '/finance/coming-up', '/finance/family', '/finance/family?tab=moves'):
            with self.subTest(path):
                self.page.goto(path)
                table = self.page.locator('.rc-scroll table.rc').first
                self.assertEqual('table', table.evaluate('(table) => getComputedStyle(table).display'))
                expect(table.locator('thead')).to_be_visible()
                self.assertEqual(0, self.page.locator('table.rc:not(.rc-scroll table)').count())
                self.assertEqual([], self.page.evaluate(OVERFLOW))

    def test_expense_rows_have_one_actions_menu(self) -> None:
        for path in ('/finance/expenses', '/finance/personal-expenses'):
            with self.subTest(path):
                self.page.goto(path)
                # A table that scrolls sideways in its own box, as on a computer
                table = self.page.locator('table.xr').first
                expect(table.locator('thead').first).to_be_visible()
                self.assertEqual('table-row', table.locator('tbody > tr').first.evaluate('row => getComputedStyle(row).display'))
                self.assertGreater(table.evaluate('table => table.parentElement.scrollWidth - table.parentElement.clientWidth'), 100)
                self.assertEqual([], self.page.evaluate(OVERFLOW))
                button = self.page.locator('.xr-act [data-ra-btn]').first
                button.scroll_into_view_if_needed()
                self.page.wait_for_timeout(300)
                button.click()
                items = self.page.locator('.ra-menu:visible [role="menuitem"]')
                expect(items.filter(has_text='Edit')).to_have_count(1)
                expect(items.last).to_have_text('Delete')
                self.page.keyboard.press('Escape')


if __name__ == '__main__':
    harness.start_app()
    try:
        unittest.main(verbosity=2)
    finally:
        harness.stop_app()
