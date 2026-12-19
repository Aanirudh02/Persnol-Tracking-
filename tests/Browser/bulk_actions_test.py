"""Browser tests (Playwright for Python) for the bulk actions on Expenses and Personal expenses.

Run from the project folder, after `npm run build`:

    python -I tests/Browser/bulk_actions_test.py

Same throwaway SQLite setup as expense_forms_test.py (reused from there). Set SHOTS=<folder>
to keep screenshots.
"""

import os
import re
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402

from playwright.sync_api import expect  # noqa: E402

SEED = r'''
$u = App\Models\User::where("email", "__EMAIL__")->first();
App\Models\Expense::withTrashed()->where("user_id", $u->id)->forceDelete();
App\Models\PersonalExpense::withTrashed()->where("user_id", $u->id)->forceDelete();
App\Models\ExpenseGroup::query()->delete();
App\Models\PersonalExpenseGroup::query()->delete();
$cat = fn ($class, $name) => $class::firstOrCreate(["name" => $name, "user_id" => $u->id, "parent_id" => null]);
$snacks = App\Models\ExpenseCategory::where("name", "Snacks")->first();
$other = $cat(App\Models\ExpenseCategory::class, "Personal");
$cat(App\Models\ExpenseCategory::class, "Entertainment");
$make = fn ($class, $data) => $class::create($data + ["user_id" => $u->id, "gst_amount" => 0, "payment_method" => "UPI", "is_voluntary" => false, "date" => now()->toDateString()]);
foreach (range(1, 18) as $n) { $make(App\Models\Expense::class, ["description" => "Tea number $n", "amount" => 10, "category_id" => $snacks->id, "date" => now()->subDays(2)->toDateString()]); }
$group = App\Models\ExpenseGroup::create(["user_id" => $u->id, "name" => "Weekend trip"]);
foreach (["Bus ticket", "Lunch"] as $d) { $make(App\Models\Expense::class, ["description" => $d, "amount" => 150, "category_id" => $other->id, "expense_group_id" => $group->id, "date" => now()->subDay()->toDateString()]); }
$make(App\Models\Expense::class, ["description" => "Spotify", "amount" => 119, "category_id" => $snacks->id]);
$make(App\Models\Expense::class, ["description" => "Spotify family", "amount" => 89, "category_id" => $other->id]);
$me = $cat(App\Models\PersonalExpenseCategory::class, "Personal");
$music = $cat(App\Models\PersonalExpenseCategory::class, "Entertainment");
$make(App\Models\PersonalExpense::class, ["description" => "Headphones", "amount" => 900, "category_id" => $me->id]);
$make(App\Models\PersonalExpense::class, ["description" => "Concert", "amount" => 500, "category_id" => $me->id])->syncLinkedNormalExpense();
$pg = App\Models\PersonalExpenseGroup::create(["user_id" => $u->id, "name" => "Shopping day"]);
foreach (["Shirt", "Shoes"] as $d) { $make(App\Models\PersonalExpense::class, ["description" => $d, "amount" => 700, "category_id" => $me->id, "personal_expense_group_id" => $pg->id]); }
'''


class BulkActionsBrowserTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        cls.playwright = harness.sync_playwright().start()
        cls.browser = harness.launch_browser(cls.playwright)
        cls.context = cls.browser.new_context(viewport={'width': 1366, 'height': 768}, base_url=harness.state['base'])
        cls.page = cls.context.new_page()
        cls.page.set_default_timeout(8000)
        cls.errors: list[str] = []
        cls.page.on('pageerror', lambda exc: cls.errors.append(str(exc)))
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
        harness.artisan(harness.state['env'], 'tinker', '--execute', SEED.replace('__EMAIL__', harness.EMAIL))
        self.errors.clear()
        self.page.set_viewport_size({'width': 1366, 'height': 768})

    def tearDown(self) -> None:
        self.assertEqual(self.errors, [])

    def shot(self, name: str) -> None:
        if os.environ.get('SHOTS'):
            self.page.wait_for_timeout(350)
            self.page.screenshot(path=os.path.join(os.environ['SHOTS'], name + '.png'))

    def row(self, text: str):
        return self.page.get_by_role('checkbox', name=f'Select {text}', exact=True)

    def pick(self, label: str, typed: str) -> None:
        """Choose from a searchable list with the keyboard only."""
        button = self.page.locator(f'#bulk-dialog .ss-btn[aria-label="{label}"]')
        if button.count() == 0:
            button = self.page.locator(f'#bulk-dialog label:text-is("{label}") + .ss-btn')
        button.focus()
        self.page.keyboard.press('Enter')
        expect(self.page.locator('#bulk-dialog .ss-pop')).to_be_visible()
        self.page.keyboard.type(typed)
        self.page.keyboard.press('Enter')
        expect(self.page.locator('.ss-pop')).to_have_count(0)

    def assert_no_sideways_scroll(self) -> None:
        self.assertLessEqual(self.page.evaluate('document.documentElement.scrollWidth'), self.page.viewport_size['width'])

    def change_category_and_undo(self, url: str, first: str, second: str, shots: str) -> None:
        page = self.page
        page.goto(url)
        expect(page.locator('[data-bulk-idle]')).to_contain_text('Tick rows to change, group or delete them.')
        self.shot(f'{shots}_1_idle')
        self.row(first).check()
        self.row(second).check()
        self.shot(f'{shots}_2_ticked')
        page.locator('[data-bulk-action="category"]').click()
        dialog = page.locator('#bulk-dialog')
        expect(dialog).to_be_visible()
        expect(dialog.locator('[data-bulk-count]')).to_contain_text('2 expenses')

        dialog.locator('[data-bulk-submit]').click()
        expect(dialog.locator('.fe-msg')).to_contain_text('category')
        self.pick('Category', 'Entertain')
        self.pick('Subcategory', '+ New')
        page.locator('#bulk-new-subcategory').fill('Music apps')
        self.shot(f'{shots}_3_dialog')
        dialog.locator('[data-bulk-submit]').click()
        expect(page.locator('[data-bulk-result]')).to_contain_text('2 expenses changed')
        expect(page.locator('tbody').first).to_contain_text(re.compile(r'Entertainment\s*Subcategory: Music apps'))
        self.shot(f'{shots}_4_changed')

        page.get_by_role('button', name='Undo').click()
        page.wait_for_load_state('networkidle')
        expect(page.locator('tbody').first).not_to_contain_text('Music apps')

    def test_categories_are_one_line_that_slides(self) -> None:
        more = """$u = App\\Models\\User::where("email", "%s")->first();
foreach ([[App\\Models\\ExpenseCategory::class, App\\Models\\Expense::class], [App\\Models\\PersonalExpenseCategory::class, App\\Models\\PersonalExpense::class]] as [$category, $expense]) {
foreach (range(1, 18) as $n) { $expense::create(["user_id" => $u->id, "gst_amount" => 0, "payment_method" => "UPI", "is_voluntary" => false, "date" => now()->toDateString(), "description" => "Slide $n", "amount" => 5 + $n, "category_id" => $category::firstOrCreate(["name" => "Slide category $n", "user_id" => $u->id, "parent_id" => null])->id]); } }""" % harness.EMAIL
        harness.artisan(harness.state['env'], 'tinker', '--execute', more)
        page = self.page
        for name, path in (('normal', '/finance/expenses'), ('personal', '/finance/personal-expenses')):
            for width, height in ((1371, 600), (1920, 900), (390, 844), (320, 640)):
                with self.subTest(name, width=width):
                    page.set_viewport_size({'width': width, 'height': height})
                    page.goto(path)
                    strip = page.locator('[data-strip]').first
                    left, right = strip.locator('[data-slide="-1"]'), strip.locator('[data-slide="1"]')
                    tops = strip.locator('.ct-tab').evaluate_all('tabs => new Set(tabs.map((tab) => Math.round(tab.getBoundingClientRect().top))).size')
                    self.assertEqual(1, tops)
                    self.assertLessEqual(page.evaluate('document.documentElement.scrollWidth - window.innerWidth'), 0)
                    expect(left).to_be_disabled()
                    right.click()
                    expect(left).to_be_enabled()
                    if os.environ.get('SHOTS'):
                        page.screenshot(path=str(Path(os.environ['SHOTS']) / f'strip-{name}-{width}.png'))
            # The chosen category is in view after the page opens again
            strip.locator('.ct-tab').last.click()
            page.wait_for_url('**category_id=*')
            # Only down the page: the line itself must already have slid to the tab
            page.locator('[data-strip]').first.scroll_into_view_if_needed()
            expect(page.locator('[data-strip]').first.locator('.is-on')).to_be_in_viewport(ratio=0.9)
        self.assertEqual([], self.errors)

    def test_normal_change_category_and_undo(self) -> None:
        self.change_category_and_undo('/finance/expenses', 'Spotify', 'Spotify family', 'normal')

    def test_personal_change_category_and_undo(self) -> None:
        self.change_category_and_undo('/finance/personal-expenses', 'Headphones', 'Concert', 'personal')

    def test_strip_stays_on_screen_and_offers_all_results(self) -> None:
        page = self.page
        page.goto('/finance/expenses')
        page.locator('thead [data-bulk-all]').check()
        expect(page.locator('[data-bulk-select-results]')).to_have_text('Select all 23 results')
        page.locator('[data-bulk-select-results]').click()
        expect(page.locator('[data-bulk-summary]')).to_have_text('All 23 results selected · ₹1,188')
        page.evaluate('window.scrollTo(0, document.body.scrollHeight * 0.75)')
        bar = page.locator('[data-bulk-bar]').bounding_box()
        header = page.locator('header').first.bounding_box()
        self.assertAlmostEqual(bar['y'], header['y'] + header['height'], delta=2, msg='the strip must stay under the header')
        self.shot('normal_5_scrolled')
        page.locator('[data-bulk-clear]').click()
        expect(page.locator('[data-bulk-idle]')).to_be_visible()

    def test_group_tick_delete_dialog_and_escape(self) -> None:
        page = self.page
        page.goto('/finance/expenses')
        group = page.get_by_role('checkbox', name='Select every expense in Weekend trip')
        group.check()
        expect(page.locator('[data-bulk-summary]')).to_have_text('2 selected · ₹300')
        page.get_by_role('button', name='Show individual expenses').click()
        self.row('Lunch').uncheck()
        self.assertTrue(group.evaluate('box => box.indeterminate'))
        self.row('Lunch').check()
        self.row('Spotify').check()

        page.locator('[data-bulk-action="delete"]:visible').click()
        dialog = page.locator('#bulk-dialog')
        expect(dialog).to_contain_text('A whole group is ticked.')
        expect(dialog).to_contain_text('3 expenses · ₹419')
        expect(dialog.get_by_label('Delete all 3 expenses')).to_be_focused()
        self.shot('normal_6_delete')
        page.keyboard.press('Escape')
        expect(dialog).to_be_hidden()

        page.locator('[data-bulk-action="delete"]:visible').click()
        dialog.locator('[data-bulk-submit]').click()
        expect(dialog.locator('.fe-msg')).to_contain_text('Choose what happens to the whole group.')
        dialog.get_by_label('Delete all 3 expenses').check()
        dialog.locator('[data-bulk-submit]').click()
        expect(page.locator('[data-bulk-result]')).to_contain_text('3 expenses deleted')

        page.goto('/finance/expenses?status=archived')
        self.row('Spotify').check()
        self.row('Lunch').check()
        expect(page.locator('[data-bulk-action="restore"]')).to_be_visible()
        self.shot('normal_7_archived')
        page.locator('[data-bulk-action="restore"]').click()
        expect(page.locator('#bulk-dialog [data-bulk-submit]')).to_have_text('Restore 2 expenses')
        page.locator('#bulk-dialog [data-bulk-submit]').click()
        expect(page.locator('[data-bulk-result]')).to_contain_text('2 expenses restored')

    def test_phone_strip_more_sheet_and_dialog(self) -> None:
        page = self.page
        page.set_viewport_size({'width': 390, 'height': 780})
        for url, first, second, shots in (
            ('/finance/expenses', 'Spotify', 'Spotify family', 'phone_normal'),
            ('/finance/personal-expenses', 'Headphones', 'Concert', 'phone_personal'),
        ):
            page.goto(url)
            expect(page.locator('[data-bulk-idle]')).to_be_visible()
            self.assert_no_sideways_scroll()
            self.shot(f'{shots}_1_idle')
            self.row(first).check()
            self.row(second).check()
            bar = page.locator('[data-bulk-bar]')
            expect(bar.locator('[data-bulk-action="group"].bulk-desk-only')).to_be_hidden()
            expect(bar.locator('[data-bulk-action="delete"].bulk-desk-only')).to_be_hidden()
            self.assert_no_sideways_scroll()
            self.shot(f'{shots}_2_ticked')

            bar.get_by_role('button', name='More').click()
            menu = page.locator('[data-bulk-bar] [data-ra-menu]')
            expect(menu.get_by_role('menuitem', name='Group', exact=True)).to_be_visible()
            expect(menu.get_by_role('menuitem', name='Delete', exact=True)).to_be_visible()
            box = menu.bounding_box()
            self.assertAlmostEqual(box['y'] + box['height'], 780, delta=2, msg='the sheet sits at the bottom')
            # Nothing (header, bottom bar) lies over the sheet
            self.assertTrue(page.evaluate(
                "() => !!document.elementFromPoint(195, window.innerHeight - 20).closest('[data-ra-menu]')"))
            self.shot(f'{shots}_3_more')
            page.keyboard.press('Escape')

            bar.locator('[data-bulk-action="category"]').click()
            dialog = page.locator('#bulk-dialog')
            expect(dialog).to_be_visible()
            self.pick('Category', 'Entertain')
            box = dialog.bounding_box()
            self.assertGreaterEqual(box['x'], 0)
            self.assertLessEqual(box['x'] + box['width'], 390)
            self.shot(f'{shots}_4_dialog')
            page.keyboard.press('Escape')
            expect(dialog).to_be_hidden()

    def test_copy_in_normal_asks_for_the_personal_category(self) -> None:
        page = self.page
        page.goto('/finance/expenses')
        self.row('[Personal] Concert').check()
        page.locator('[data-bulk-action="category"]').click()
        dialog = page.locator('#bulk-dialog')
        expect(dialog.locator('[data-bulk-copies]')).to_be_visible()
        self.pick('Category', 'Entertain')
        expect(dialog.locator('#bulk-personal-category option:checked')).to_have_text('Entertainment')
        self.shot('normal_8_copy')
        dialog.locator('[data-bulk-submit]').click()
        expect(page.locator('[data-bulk-result]')).to_contain_text('1 expense changed')
        page.goto('/finance/personal-expenses?search=Concert')
        expect(page.locator('tbody').first).to_contain_text('Entertainment')

    def test_statement_from_ticked_rows(self) -> None:
        page = self.page
        page.goto('/finance/expenses')
        self.row('Spotify').check()
        page.locator('[data-bulk-bar]').get_by_role('button', name='More').click()
        page.get_by_role('menuitem', name='Create statement').click()
        page.locator('#bulk-statement-title').fill('Spotify only')
        page.keyboard.press('Enter')
        page.wait_for_url('**/statements/*')
        expect(page.locator('body')).to_contain_text('Spotify only')


if __name__ == '__main__':
    harness.start_app()
    try:
        result = unittest.TextTestRunner(verbosity=2).run(unittest.defaultTestLoader.loadTestsFromTestCase(BulkActionsBrowserTest))
    finally:
        harness.stop_app()
    sys.exit(0 if result.wasSuccessful() else 1)
