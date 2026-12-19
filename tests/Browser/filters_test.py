"""Browser tests for the standard filter box on Income, Expenses and Personal expenses, on a desktop and a phone.

Run: npm run build, then python -I tests/Browser/filters_test.py
Same throwaway SQLite setup as expense_forms_test.py. Set SHOTS=<folder> to keep screenshots.
"""

import re
import sys
import unittest
from datetime import date
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402
import quick_record_test as quick  # noqa: E402

from playwright.sync_api import expect  # noqa: E402

SEED = '''
$u = App\\Models\\User::where("email", "%s")->first();
App\\Models\\Income::query()->forceDelete(); App\\Models\\Expense::query()->forceDelete(); App\\Models\\PersonalExpense::query()->forceDelete();
$last = today()->startOfMonth()->subDay();
$food = App\\Models\\ExpenseCategory::firstOrCreate(["name" => "Filter food", "user_id" => $u->id]);
$home = App\\Models\\PersonalExpenseCategory::firstOrCreate(["name" => "Filter home", "user_id" => $u->id]);
foreach ([["Rice", "Cash", today()], ["Bus pass", "UPI", today()], ["Old bill", "UPI", $last]] as [$name, $method, $day]) {
    $row = ["user_id" => $u->id, "description" => $name, "payment_method" => $method, "date" => $day, "amount" => 120];
    App\\Models\\Expense::create([...$row, "category_id" => $food->id, "classification" => "necessary"]);
    App\\Models\\PersonalExpense::create([...$row, "category_id" => $home->id, "done_by" => "Me"]);
    App\\Models\\Income::create([...$row, "source" => $name === "Rice" ? "Salary" : "Refund", "notes" => "Note of ".$name]);
}
'''


class FilterChecks(quick.QuickChecks):
    def setUp(self) -> None:
        super().setUp()
        harness.artisan(harness.state['env'], 'tinker', '--execute', SEED.replace('%s', harness.EMAIL))

    def rows(self) -> int:
        return self.page.locator('main table tbody tr').count()

    def check_box(self, path: str, shot: str) -> None:
        page = self.page
        page.goto(path)
        self.assertEqual(3, self.rows())
        self.fits(shot)
        page.locator('.flt [name="period"]').select_option('last_month')
        page.wait_for_url(re.compile(r'period=last_month$'))
        self.assertEqual(1, self.rows())
        expect(page.locator('main table')).to_contain_text('Old bill')
        page.locator('.flt [name="payment_method"]').select_option('UPI')
        page.locator('.flt [name="period"]').select_option('all')
        page.wait_for_url(re.compile(r'\?payment_method=UPI$'))
        self.assertEqual(2, self.rows())
        page.locator('.flt [name="from_date"]').fill(date.today().isoformat())
        expect(page.locator('.flt [name="period"]')).to_have_value('custom')
        page.locator('.flt [name="search"]').fill('bus')
        page.locator('.flt [name="search"]').press('Enter')
        page.wait_for_url(re.compile('search=bus'))
        self.assertEqual(1, self.rows())
        self.press(page.locator('.flt').get_by_role('link', name='Reset'))
        page.wait_for_url(re.compile(re.escape(path) + '$'))
        self.assertEqual(3, self.rows())

    def test_expenses(self) -> None:
        self.check_box('/finance/expenses', 'filter-expenses')
        # The category tab stays while searching
        page = self.page
        self.press(page.locator('.ct-tab', has_text='Filter food').first)
        page.wait_for_url(re.compile('category_id='))
        page.locator('.flt [name="search"]').fill('rice')
        page.locator('.flt [name="search"]').press('Enter')
        page.wait_for_url(re.compile('search=rice'))
        self.assertIn('category_id=', page.url)

    def test_personal_expenses(self) -> None:
        self.check_box('/finance/personal-expenses', 'filter-personal')

    def test_income(self) -> None:
        self.check_box('/finance/income', 'filter-income')
        page = self.page
        page.locator('.flt [name="search"]').fill('note of rice')
        page.locator('.flt [name="search"]').press('Enter')
        page.wait_for_url(re.compile('search='))
        self.assertEqual(1, self.rows())
        self.press(page.locator('main').get_by_role('link', name='Source', exact=True))
        page.wait_for_url(re.compile('by=source'))
        self.assertIn('search=', page.url)
        self.assertEqual(1, self.rows())


# The checks of the "+" menu have their own file
for name in [name for name in dir(quick.QuickChecks) if name.startswith('test_')]:
    setattr(FilterChecks, name, None)


class DesktopFilters(FilterChecks, unittest.TestCase):
    name = 'desktop'
    sizes = [(1371, 600), (1024, 768), (768, 900)]


class PhoneFilters(FilterChecks, unittest.TestCase):
    name = 'phone'
    sizes = [(390, 844), (320, 640)]
    phone = True


if __name__ == '__main__':
    harness.start_app()
    try:
        passed = unittest.main(argv=sys.argv[:1], exit=False, verbosity=2).result.wasSuccessful()
    finally:
        harness.stop_app()
    sys.exit(0 if passed else 1)
