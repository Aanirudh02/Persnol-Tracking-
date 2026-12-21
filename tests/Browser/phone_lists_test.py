"""Phone check (390 px) of every page with sample data: it opens, it fits, and Actions, amounts and the chosen tab are in view
without sliding, on the throwaway SQLite app.

Run: npm run build, then python -I tests/Browser/phone_lists_test.py
"""

import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402
from phone_pages_test import OVERFLOW  # noqa: E402

from playwright.sync_api import expect  # noqa: E402

WIDTH = 390

# Pages that phone_pages_test.py does not open
PAGES = [
    '/dashboard', '/finance/approximations', '/finance/classification', '/finance/classification?period=custom', '/finance/daily-balances',
    '/finance/income/1', '/finance/expenses/1', '/finance/expenses/breakdown', '/finance/personal-expenses/1',
    '/finance/money-back/waiting', '/finance/reconcile/gpay-auditor', '/finance/recurring/normal/history?category=1', '/finance/savings', '/finance/savings/1/edit',
    '/finance/statements', '/finance/statements/1', '/finance/statements/create?type=normal', '/food', '/lessons', '/lessons/1/edit', '/mistakes', '/mistakes/1',
    '/notes/1', '/odometer', '/odometer/1', '/petrol', '/petrol/1/edit', '/petrol/statement', '/scooter', '/scooter/places', '/scooter/plan', '/scooter/1/edit', '/search?q=a',
    '/settings', '/settings/permissions', '/settings/old-entries', '/sleep', '/todos/1', '/vehicles', '/vehicles/1', '/vehicles/1/edit', '/activities',
    '/analytics', '/family-members',
]

# Lists with an Actions button in each row
LISTS = [
    '/finance/expenses', '/finance/personal-expenses', '/finance/income', '/finance/approximations', '/finance/recurring', '/finance/recurring/personal',
    '/finance/recurring/items/1', '/finance/coming-up', '/finance/family', '/finance/family?tab=moves', '/finance/daily-balances', '/todos', '/food',
    '/petrol', '/odometer', '/family-members', '/analytics', '/scooter/places',
]

# Pages where the amount (or the date of a task) stands under the name on a phone
AMOUNTS = [
    '/finance/expenses', '/finance/personal-expenses', '/finance/income', '/finance/all-expenses', '/finance/approximations', '/finance/recurring',
    '/finance/coming-up', '/finance/family?tab=moves', '/finance/daily-balances', '/finance/statements/1', '/finance/income/1', '/reports?preset=this_year',
    '/food', '/petrol', '/analytics', '/todos',
]

# A chosen tab far to the right
TABS = ['/finance/all-expenses', '/finance/coming-up', '/reports?preset=this_year', '/finance/money-back/waiting', '/todos?tab=done', '/notes?section=normal']

ACTIONS_OUT_OF_VIEW = """(width) => [...document.querySelectorAll('td:is(.act-cell, .xr-act, .rc-act) :is(button, a)')]
    .filter((button) => !button.closest('.ra-menu') && button.getClientRects().length)
    .map((button) => [button.getAttribute('aria-label') || button.innerText, button.getBoundingClientRect()])
    .filter(([, box]) => box.left < 0 || box.right > width || box.height < 36)
    .map(([name, box]) => `${name} ${Math.round(box.left)}-${Math.round(box.right)} h${Math.round(box.height)}`).slice(0, 4)"""

UNDER = """(width) => [...document.querySelectorAll('[data-under]:not([data-under=""])')].filter((cell) => cell.getClientRects().length).map((cell) => {
    const box = cell.getBoundingClientRect();
    return {isShown: getComputedStyle(cell, '::after').content.includes(cell.dataset.under), left: box.left};
})"""

CHOSEN_OUT_OF_VIEW = """(width) => [...document.querySelectorAll('.scroll-tabs, [data-tabs]')]
    .map((line) => line.querySelector('.is-on, [aria-current], [aria-selected="true"], [aria-pressed="true"]'))
    .filter((tab) => tab && tab.getClientRects().length).map((tab) => [tab.innerText, tab.getBoundingClientRect()])
    .filter(([, box]) => box.left < -1 || (box.right > width + 1 && box.width < width)).map(([name]) => name)"""


class PhoneListsTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        for seed in ('phone_pages_seed', 'every_page_seed'):
            harness.artisan(harness.state['env'], 'tinker', '--execute', f'require "tests/Browser/{seed}.php";')
        cls.playwright = harness.sync_playwright().start()
        cls.browser = harness.launch_browser(cls.playwright)
        cls.context = cls.browser.new_context(
            viewport={'width': WIDTH, 'height': 844}, is_mobile=True, has_touch=True, base_url=harness.state['base'])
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

    def test_every_page_opens_and_fits(self) -> None:
        for path in PAGES:
            with self.subTest(path):
                self.assertEqual(200, self.page.goto(path).status)
                self.assertEqual([], self.page.evaluate(OVERFLOW))
        self.assertEqual([], self.errors)

    def test_actions_are_in_view_without_sliding(self) -> None:
        for path in LISTS:
            with self.subTest(path):
                self.page.goto(path)
                self.assertGreater(self.page.locator('td:is(.act-cell, .xr-act, .rc-act)').count(), 0)
                self.assertEqual([], self.page.evaluate(ACTIONS_OUT_OF_VIEW, WIDTH))

    def test_amounts_are_in_view_without_sliding(self) -> None:
        for path in AMOUNTS:
            with self.subTest(path):
                self.page.goto(path)
                cells = self.page.evaluate(UNDER, WIDTH)
                self.assertGreater(len(cells), 0)
                self.assertTrue(all(cell['isShown'] and cell['left'] < WIDTH - 150 for cell in cells), cells[:3])

    def test_the_chosen_tab_is_in_view(self) -> None:
        for path in TABS:
            with self.subTest(path):
                self.page.goto(path)
                self.assertGreater(self.page.locator('.scroll-tabs, [data-tabs]').count(), 0)
                self.assertEqual([], self.page.evaluate(CHOSEN_OUT_OF_VIEW, WIDTH))

    def test_the_menu_of_a_fixed_actions_cell_lies_over_everything(self) -> None:
        for path in ('/food', '/petrol', '/odometer', '/family-members', '/finance/expenses', '/finance/coming-up'):
            with self.subTest(path):
                self.page.goto(path)
                button = self.page.locator('td:is(.act-cell, .xr-act, .rc-act) [data-ra-btn]:visible').first
                button.scroll_into_view_if_needed()
                self.page.wait_for_timeout(300)
                button.click()
                last = self.page.locator('.ra-menu:visible [role="menuitem"]:visible').last
                expect(last).to_be_in_viewport()
                self.assertTrue(last.evaluate("""(item) => {
                    const box = item.getBoundingClientRect();
                    return item.contains(document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2));
                }"""))
                self.page.keyboard.press('Escape')

    def test_the_graph_of_each_day_and_the_add_type_button_work(self) -> None:
        self.page.goto('/analytics')
        labels = self.page.evaluate("() => window.Chart.getChart('dailyExpenseBarChart').data.labels")
        self.assertTrue(labels)
        self.assertRegex(labels[0], r'^\d\d/\d\d$')
        self.page.goto('/finance/classification')
        form = self.page.locator('#add-type')
        expect(form).to_be_hidden()
        self.page.get_by_role('button', name='+ Add Type').click()
        expect(form).to_be_visible()

    def test_an_item_is_deleted_from_the_new_menu_after_a_question(self) -> None:
        self.page.goto('/family-members')
        rows = self.page.locator('td.act-cell')
        before = rows.count()
        button = rows.last.locator('[data-ra-btn]')
        button.scroll_into_view_if_needed()
        self.page.wait_for_timeout(300)
        button.click()
        self.page.locator('.ra-menu:visible').get_by_role('menuitem', name='Delete').click()
        dialog = self.page.locator('dialog[open], [role="dialog"]:visible').first
        expect(dialog).to_contain_text('Remove')
        dialog.get_by_role('button', name='Delete').or_(dialog.locator('label', has_text='Delete')).first.click()
        self.page.wait_for_load_state()
        expect(rows).to_have_count(before - 1)


if __name__ == '__main__':
    harness.start_app()
    try:
        unittest.main(verbosity=2)
    finally:
        harness.stop_app()
