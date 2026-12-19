"""Browser tests for the recurring pages, Coming up, Duplicate and the last-amount line on the Add form.

Run: npm run build, then python -I tests/Browser/recurring_test.py
Same throwaway SQLite setup as expense_forms_test.py. Set SHOTS=<folder> to keep screenshots.
"""

import os
import re
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402

from playwright.sync_api import expect  # noqa: E402

CLEAR = r'''
App\Models\RecurringMark::query()->delete();
App\Models\PlannedEntry::query()->delete();
foreach ([App\Models\Expense::class, App\Models\PersonalExpense::class] as $class) { $class::withTrashed()->forceDelete(); }
foreach ([App\Models\Income::class, App\Models\CreditDebtPayment::class, App\Models\CreditDebt::class, App\Models\EntryPayment::class, App\Models\FriendSplit::class, App\Models\Settlement::class, App\Models\Friend::class] as $class) { $class::query()->delete(); }
require "tests/Browser/phone_pages_seed.php";
'''


class RecurringBrowserTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        cls.playwright = harness.sync_playwright().start()
        cls.browser = harness.launch_browser(cls.playwright)
        cls.context = cls.browser.new_context(viewport={'width': 1366, 'height': 768}, base_url=harness.state['base'])
        cls.page = cls.context.new_page()
        cls.page.set_default_timeout(8000)
        cls.errors: list[str] = []
        cls.page.on('pageerror', lambda error: cls.errors.append(str(error)))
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

    def tearDown(self) -> None:
        self.assertEqual([], self.errors)

    def shot(self, name: str) -> None:
        if os.environ.get('SHOTS'):
            self.page.wait_for_timeout(300)
            self.page.screenshot(path=os.path.join(os.environ['SHOTS'], name + '.png'))

    def section(self, title: str):
        return self.page.locator('section.rc-card').filter(has=self.page.get_by_role('heading', name=title, exact=True))

    def row(self, name: str):
        return self.page.locator('table.rc tbody tr').filter(has=self.page.get_by_role('link', name=name, exact=True))

    def found(self, name: str):
        return self.section('Found by the app').locator('tbody tr').filter(has=self.page.locator(f'.rc-hist:text-is("{name}")'))

    def choose(self, box, text: str) -> None:
        """Pick from the timing list: the searchable button when there is one, else the plain list."""
        select = box.locator('select[data-timing]')
        button = select.locator('xpath=preceding-sibling::button[contains(@class,"ss-btn")]')
        if button.count():
            button.scroll_into_view_if_needed()
            button.click()
            self.page.locator('.ss-pop').get_by_text(text, exact=True).click()
        else:
            select.select_option(label=text)

    def menu(self, name: str, item: str) -> None:
        button = self.row(name).locator('[data-ra-btn]')
        button.scroll_into_view_if_needed()
        self.page.wait_for_timeout(150)
        button.click()
        self.page.locator('.ra-menu:visible').get_by_text(item, exact=True).click()

    def test_track_with_an_own_gap_and_not_recurring(self) -> None:
        page = self.page
        page.goto('/finance/recurring')
        self.found('Airtel recharge').locator('.rc-hist').click()
        page.wait_for_url('**/finance/recurring/normal/history?entry=*')
        expect(page.locator('canvas[data-rec-chart]')).to_be_visible()
        expect(page.get_by_role('heading', name='Category check')).to_be_visible()
        self.assertGreater(page.locator('section[aria-label="Entries"] tbody tr').count(), 2)
        dates = page.locator('section[aria-label="Entries"] tbody td[data-l="Date"]')
        newest = dates.first.inner_text()
        page.locator('.rc-sort a').first.click()
        expect(page.locator('.rc-sort a').first).to_contain_text('oldest first')
        expect(dates.last).to_have_text(newest)
        self.shot('found-history')
        page.goto('/finance/recurring')
        self.choose(self.found('Airtel recharge'), 'Set my own gap…')
        dialog = page.locator('#rec-own')
        expect(dialog).to_be_visible()
        self.shot('own-gap')
        dialog.locator('[data-own-count]').fill('0')
        dialog.get_by_role('button', name='Use this').click()
        expect(dialog.locator('[data-own-error]')).to_be_visible()
        dialog.locator('[data-own-count]').fill('28')
        dialog.locator('[data-own-unit]').select_option('day')
        dialog.get_by_role('button', name='Use this').click()
        expect(dialog).to_be_hidden()
        self.assertEqual('28 day', self.found('Airtel recharge').locator('select[data-timing]').input_value())
        expect(self.found('Airtel recharge').locator('form')).to_contain_text('Every 28 days')
        self.found('Airtel recharge').get_by_role('button', name='Track', exact=True).click()
        expect(self.row('Airtel recharge')).to_be_visible()
        self.assertEqual('28 day', self.row('Airtel recharge').locator('select[data-timing]').input_value())

        self.found('Bus to college').get_by_role('button', name='Not recurring').click()
        expect(page.get_by_role('heading', name='Found by the app')).to_have_count(0)

    def test_the_picked_timing_goes_along_to_edit(self) -> None:
        page = self.page
        page.goto('/finance/recurring')
        self.choose(self.found('Airtel recharge'), 'Yearly')
        self.found('Airtel recharge').get_by_role('link', name='Edit', exact=True).click()
        expect(page.locator('form[data-rec-form] input[name="name"]')).to_have_value('Airtel recharge')
        self.assertEqual('1 year', page.locator('[data-rec-one] select[name="timing"]').input_value())
        page.locator('input[name="usual_amount"]').press('Enter')
        self.assertIn('/add', page.url)
        page.keyboard.press('Control+Enter')
        expect(self.row('Airtel recharge')).to_be_visible()

    def test_change_the_timing_stop_start_again_and_delete(self) -> None:
        page = self.page
        page.goto('/finance/recurring')
        self.choose(self.row('Broadband bill'), 'Weekly')
        expect(self.section('Weekly').get_by_role('link', name='Broadband bill', exact=True)).to_be_visible()
        self.choose(self.row('Broadband bill'), 'Monthly')
        expect(self.section('Monthly').get_by_role('link', name='Broadband bill', exact=True)).to_be_visible()

        self.menu('Broadband bill', 'Stop')
        dialog = page.locator('#rec-stop')
        expect(dialog.get_by_role('heading')).to_have_text('Broadband bill has stopped')
        self.shot('stop')
        dialog.locator('input[name="stop_reason"]').fill('Moved house')
        dialog.get_by_role('button', name='Save').click()
        expect(self.section('Stopped')).to_contain_text('Moved house')
        page.goto('/finance/coming-up')
        expect(page.locator('main')).not_to_contain_text('Broadband bill')

        page.goto('/finance/recurring')
        self.menu('Broadband bill', 'Start again')
        page.locator('#rec-start').get_by_role('button', name='Start again').click()
        expect(self.section('Monthly').get_by_role('link', name='Broadband bill', exact=True)).to_be_visible()

        self.menu('Broadband bill', 'Delete')
        page.locator('dialog[open], [role="dialog"]:visible').last.get_by_text('Delete', exact=True).last.click()
        expect(self.row('Broadband bill')).to_have_count(0)
        page.goto('/finance/expenses?search=Broadband')
        expect(page.locator('main')).to_contain_text('Broadband bill')

    def test_a_category_asks_for_each_subcategory(self) -> None:
        page = self.page
        page.goto('/finance/recurring/normal/add')
        page.get_by_text('Everything in a category').click()
        expect(page.locator('[data-rec-name-field]')).to_be_hidden()
        page.locator('main select[name="category_id"]').evaluate(
            '(select) => { select.value = select.querySelector(\'option[data-name="Internet"]\').dataset.parentId; select.dispatchEvent(new Event("change", { bubbles: true })); }'
        )
        rows = page.locator('.rc-sub')
        expect(rows).to_have_count(2)
        expect(page.locator('[data-rec-one]')).to_be_hidden()
        self.shot('subcategories')
        rows.filter(has_text='Internet').locator('[data-s="on"]').uncheck()
        rows.filter(has_text='Mobile recharge').locator('[data-s="usual_amount"]').fill('abc')
        page.keyboard.press('Control+Enter')
        expect(page.locator('.fe-msg:visible').first).to_have_text('Enter a number, 0 or more.')
        rows.filter(has_text='Mobile recharge').locator('[data-s="usual_amount"]').fill('299')
        page.keyboard.press('Control+Enter')
        expect(self.row('Mobile recharge')).to_contain_text('Everything in this category')

    def test_history_chart_and_reason(self) -> None:
        page = self.page
        page.goto('/finance/recurring')
        self.row('Broadband bill').get_by_role('link', name='Broadband bill', exact=True).click()
        self.assertTrue(page.locator('canvas[data-rec-chart]').evaluate(
            '(canvas) => canvas.width > 0 && canvas.getContext("2d").getImageData(0, 0, canvas.width, canvas.height).data.some((value) => value > 0)'
        ))
        page.locator('table.rc tbody tr').first.locator('[data-ra-btn]').scroll_into_view_if_needed()
        page.wait_for_timeout(150)
        page.locator('table.rc tbody tr').first.locator('[data-ra-btn]').click()
        page.locator('.ra-menu:visible').get_by_text('reason', exact=False).first.click()
        dialog = page.locator('#rec-reason')
        dialog.locator('input[name="amount_change_note"]').fill('New plan')
        dialog.get_by_role('button', name='Save').click()
        expect(page.locator('table.rc tbody tr').first).to_contain_text('New plan')

    def test_duplicate_and_the_last_amount_line(self) -> None:
        page = self.page
        page.goto('/finance/expenses?search=Broadband')
        button = page.locator('main tr').filter(has_text='Broadband bill').locator('[data-ra-btn]:visible').first
        button.scroll_into_view_if_needed()
        page.wait_for_timeout(150)
        button.click()
        page.locator('.ra-menu:visible').get_by_text('Duplicate', exact=True).click()
        page.wait_for_url(re.compile(r'/finance/expenses/create\?from=\d+'))
        description = page.locator('main input[name="description"]')
        expect(description).to_be_focused()
        self.assertEqual(description.input_value(), page.evaluate('window.getSelection().toString()'))
        page.locator('main input[name="amount"]').first.fill('700')
        hint = page.locator('[data-rec-hint]')
        expect(hint).to_contain_text('Broadband bill: last ₹589')
        expect(hint).to_contain_text('+₹111 (19%)')
        hint.get_by_role('button', name='+ Add reason').click()
        hint.locator('input').fill('Price went up')
        self.shot('hint')
        page.keyboard.press('Control+Enter')
        page.wait_for_url(re.compile(r'/finance/expenses(\?|$)'))
        page.goto('/finance/recurring')
        expect(self.row('Broadband bill')).to_contain_text('₹700')
        expect(self.row('Broadband bill')).to_contain_text('Price went up')

    def test_coming_up_opens_the_filled_form(self) -> None:
        page = self.page
        page.goto('/finance/coming-up')
        page.locator('table.rc tbody tr').filter(has_text='Monthly money from home').get_by_role('link', name='Got it').click()
        page.wait_for_url(re.compile(r'/finance/income/create\?recurring=\d+'))
        expect(page.locator('main input[name="description"]')).to_have_value('Monthly money from home')


if __name__ == '__main__':
    harness.start_app()
    try:
        passed = unittest.main(argv=sys.argv[:1], exit=False, verbosity=2).result.wasSuccessful()
    finally:
        harness.stop_app()
    sys.exit(0 if passed else 1)
