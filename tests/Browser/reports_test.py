"""Browser tests for "Make a PDF" and the sheet it opens, saved as a real PDF, on a desktop and a phone.

Run: npm run build, then python -I tests/Browser/reports_test.py
Same throwaway SQLite setup as expense_forms_test.py. Set SHOTS=<folder> to keep screenshots and the PDF files.
"""

import os
import re
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402
import quick_record_test as quick  # noqa: E402

from playwright.sync_api import expect  # noqa: E402

# Last month is a full one, so nothing here depends on today
SEED = '''
$u = App\\Models\\User::where("email", "%s")->first();
App\\Models\\Income::query()->forceDelete(); App\\Models\\PersonalExpense::query()->forceDelete(); App\\Models\\Expense::query()->forceDelete();
$month = today()->startOfMonth()->subMonth();
$row = fn (int $day) => ["user_id" => $u->id, "date" => $month->copy()->addDays($day - 1)];
App\\Models\\Income::create([...$row(2), "description" => "Salary of the month", "source" => "Salary", "payment_method" => "Bank", "amount" => 32000]);
App\\Models\\Income::create([...$row(9), "description" => "Website work for a friend of the family with a very long name", "source" => "Freelance", "payment_method" => "UPI", "amount" => 6500.5]);
foreach (range(1, 60) as $i) {
    App\\Models\\Expense::create([...$row(2 + $i %% 25), "description" => "Lunch number ".$i, "payment_method" => "Cash", "amount" => 100 + $i]);
}
$copy = App\\Models\\Expense::create([...$row(12), "description" => "Electricity bill", "payment_method" => "UPI", "amount" => 1150]);
App\\Models\\PersonalExpense::create([...$row(12), "description" => "Electricity bill", "payment_method" => "UPI", "done_by" => "Me", "amount" => 1150, "expense_id" => $copy->id]);
app(App\\Services\\SpendingLimitService::class)->set($u->id, "normal", 0, "month", false, $month, 5000);
'''

# Two full years ago: an income and a few expenses each month, 22 categories, one name without a space in it
YEAR = '''
$u = App\\Models\\User::where("email", "%s")->first();
$start = today()->startOfYear()->subYears(2);
$names = ["Food", "Petrol", "A category with a really long name for the bars", "Averyveryverylongsinglewordwithoutanyspaceinit"];
$colors = ["#f97316", "#ef4444", "#8b5cf6", "#10b981", "#3b82f6", "#ec4899"];
$made = collect(range(0, 21))->map(fn (int $i) => App\\Models\\ExpenseCategory::create(["user_id" => $u->id, "name" => $names[$i] ?? "Category ".$i, "color" => $colors[$i %% 6]]));
foreach (range(0, 11) as $m) {
    $month = $start->copy()->addMonths($m);
    App\\Models\\Income::create(["user_id" => $u->id, "date" => $month->copy()->addDay(), "description" => "Salary", "source" => "Salary", "payment_method" => "Bank", "amount" => 41250.75]);
    foreach (range(0, 11) as $i) {
        $category = $made[($m * 5 + $i) %% 22];
        App\\Models\\Expense::create(["user_id" => $u->id, "category_id" => $category->id, "date" => $month->copy()->addDays(2 + $i * 2), "description" => $i === 3 ? "Averyveryverylongdescriptionwithoutanyspaceinitatall and more words after it" : "Bought something", "payment_method" => "UPI", "amount" => ($m === 6 ? 9000 : 1500) + $i * 250.5]);
    }
}
'''


class ReportChecks(quick.QuickChecks):
    def setUp(self) -> None:
        super().setUp()
        harness.artisan(harness.state['env'], 'tinker', '--execute', SEED % harness.EMAIL)

    def save_pdf(self, name: str) -> list[str]:
        """The page as the browser saves it; the text of each PDF page."""
        import fitz
        data = self.page.pdf(prefer_css_page_size=True)
        if os.environ.get('SHOTS'):
            Path(os.environ['SHOTS'], f'{self.name}-{name}.pdf').write_bytes(data)
        document = fitz.open(stream=data, filetype='pdf')
        for sheet in document:
            self.assertEqual((595, 842), (round(sheet.rect.width), round(sheet.rect.height)), 'A4')
        return [sheet.get_text() for sheet in document]

    def colours(self, data: bytes) -> set[str]:
        """The colours drawn in a PDF, as #rrggbb."""
        import fitz
        found = set()
        for sheet in fitz.open(stream=data, filetype='pdf'):
            for drawing in sheet.get_drawings():
                for colour in (drawing.get('fill'), drawing.get('color')):
                    if colour:
                        found.add('#' + ''.join(f'{round(part * 255):02x}' for part in colour))
        return found

    def test_a_full_year_with_charts(self) -> None:
        page = self.page
        harness.artisan(harness.state['env'], 'tinker', '--execute', YEAR % harness.EMAIL)
        year = page.evaluate('new Date().getFullYear()') - 2
        page.goto(f'/reports/pdf?period=custom&from_date={year}-01-01&to_date={year}-12-31&put[]=income&put[]=expenses&show[]=charts&show[]=tallies&show[]=list')
        expect(page.locator('.rp-sheet h1')).to_have_text(f'Report, {year}')
        expect(page.locator('.rp-sheet')).to_contain_text('15 more')
        self.assertEqual(12, page.locator('.is-pairs > div').count())
        self.fits('year')
        # Nothing on the sheet is drawn over its edge, apart from what slides in its own box
        for width, height in self.sizes:
            self.resize(width, height)
            over = page.evaluate("""() => { const sheet = document.querySelector('.rp-sheet').getBoundingClientRect();
                return [...document.querySelectorAll('.rp-sheet *')].filter(item => !item.closest('.rp-slide') && item.getBoundingClientRect().right > sheet.right).map(item => item.className.baseVal ?? item.className ?? item.tagName); }""")
            self.assertEqual([], over, width)
        self.resize(*self.sizes[0])
        pages = self.save_pdf('year')
        text = '\n'.join(pages)
        for wanted in ('Expenses against income', 'Month by month', 'Money left, day by day', 'Totals by category', 'Total, 144 entries'):
            self.assertIn(wanted, text)
        # The charts keep their colours in the saved file
        colours = self.colours(page.pdf(prefer_css_page_size=True))
        for wanted in ('#f97316', '#ef4444', '#8b5cf6', '#257de0', '#00b894', '#0f766e', '#fb7185'):
            self.assertIn(wanted, colours)

    def test_the_pdf_button_of_each_list(self) -> None:
        page = self.page
        lists = {
            '/finance/income': ('source=Freelance', 'Income report', 'Source: Freelance', '₹6,500.50'),
            '/finance/expenses': ('search=number+1', 'Expenses report', 'Search: number 1', '₹1,246'),
            '/finance/personal-expenses': ('done_by=Me', 'Personal expenses report', 'Done by: Me', '₹1,150'),
        }
        for address, (query, title, filters, total) in lists.items():
            with self.subTest(address):
                page.goto(f'{address}?period=last_month&{query}')
                button = page.get_by_role('link', name='PDF of this list')
                button.scroll_into_view_if_needed()
                self.fits('list' + address.replace('/', '-'))
                self.press(button)
                expect(page.locator('.rp-sheet h1')).to_contain_text(title)
                expect(page.locator('.rp-sheet')).to_contain_text(f'Filters used: {filters}')
                expect(page.locator('.rp-sec-h b')).to_have_text(total)
                self.fits('listed' + address.replace('/', '-'))
                self.assertIn('Filters used', self.save_pdf('listed' + address.replace('/', '-'))[0])
                self.press(page.get_by_role('link', name='Back'))
                page.wait_for_url(re.compile(re.escape(address) + r'\?.*' + re.escape(query.split('=')[0])))
                expect(page.locator('select[name="period"]')).to_have_value('last_month')

    def total(self, part: str):
        return self.page.locator(f'[data-live="{part}-total"]')

    def test_choosing_and_the_amounts(self) -> None:
        page = self.page
        page.goto('/reports')
        self.press(page.get_by_role('link', name='Make a PDF'))
        expect(page.locator('main h1')).to_have_text('Make a PDF')
        expect(page.locator('select[name="period"]')).to_have_value('month')
        expect(self.total('income')).to_have_text('₹0')

        page.locator('select[name="period"]').select_option('last_month')
        expect(self.total('income')).to_have_text('₹38,500.50')
        expect(self.total('expenses')).to_have_text('₹7,830')
        expect(page.locator('[data-live="expenses"]')).to_contain_text('1 entry of ₹1,150 is also in Personal expenses')
        self.assertRegex(page.locator('input[name="from_date"]').input_value(), r'-01$')
        self.fits('make')

        # Without Personal the copy counts here
        page.locator('input[value="personal"]').uncheck()
        expect(self.total('expenses')).to_have_text('₹8,980')
        with page.expect_download() as download:
            self.press(page.get_by_role('link', name='Income as CSV'))
        self.assertRegex(download.value.suggested_filename, r'^income_report_.*\.csv$')

        # A typed date is Custom
        start = page.locator('input[name="from_date"]')
        start.fill(start.input_value()[:8] + '09')
        expect(page.locator('select[name="period"]')).to_have_value('custom')
        expect(self.total('income')).to_have_text('₹6,500.50')

        for part in ('income', 'expenses'):
            page.locator(f'input[value="{part}"]').uncheck()
        button = page.get_by_role('button', name='Open the PDF page')
        expect(button).to_be_disabled()
        expect(page.locator('[data-report-count]')).to_have_text('Tick at least one')
        page.wait_for_timeout(600)
        page.reload()
        expect(button).to_be_disabled()
        page.locator('input[value="limits"]').check()
        expect(page.locator('[data-report-count]')).to_have_text('1 report in one PDF')

    def test_the_sheet_and_the_saved_pdf(self) -> None:
        page = self.page
        page.goto('/reports/make?period=last_month')
        page.locator('input[value="limits"]').check()
        self.press(page.get_by_role('button', name='Open the PDF page'))
        page.wait_for_url(re.compile('/reports/pdf'))
        expect(page.locator('.rp-sheet h1')).to_contain_text('Report, ')
        expect(page.locator('.rp-sums')).to_contain_text('₹29,520.50')
        self.fits('sheet')
        # Short words stay whole on the narrowest screen
        self.resize(*self.sizes[-1])
        wide = page.evaluate("() => [...document.querySelectorAll('.rp-list')].filter(table => table.getBoundingClientRect().right > table.parentElement.getBoundingClientRect().right + 1).length")
        self.assertEqual(0, wide, 'a table is wider than the sheet')
        for word in ('Salary', 'Freelance', 'Source'):
            cell = page.locator('.rp-list :is(td, th)', has_text=re.compile(rf'^\s*{word}\s*$')).first
            lines = cell.evaluate("cell => { const range = document.createRange(); range.selectNodeContents([...cell.childNodes].find(node => node.nodeType === 3 && node.data.trim())); return range.getClientRects().length; }")
            self.assertEqual(1, lines, word)
        self.resize(*self.sizes[0])

        pages = self.save_pdf('report')
        text = '\n'.join(pages)
        self.assertGreater(len(pages), 1)
        self.assertIn('LifeTracker', pages[0])
        for wanted in ('Salary of the month', 'Lunch number 60', 'Total, 60 entries', 'Electricity bill', '₹3,980 over'):
            self.assertIn(wanted, text.replace('\xa0', ' '))
        for unwanted in ('Save as PDF', 'Back', 'Quick Record', 'Finance Hub', 'Calendar'):
            self.assertNotIn(unwanted, text)
        self.assertEqual(1, text.count('Total, 60 entries'))

        self.press(page.get_by_role('link', name='Back'))
        expect(page.locator('select[name="period"]')).to_have_value('last_month')
        expect(page.locator('input[value="limits"]')).to_be_checked()


# The checks of the "+" menu have their own file
for name in [name for name in dir(quick.QuickChecks) if name.startswith('test_')]:
    setattr(ReportChecks, name, None)


class DesktopReports(ReportChecks, unittest.TestCase):
    name = 'desktop'
    sizes = [(1371, 600), (1024, 768), (768, 900)]


class PhoneReports(ReportChecks, unittest.TestCase):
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
