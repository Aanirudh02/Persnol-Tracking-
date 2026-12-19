"""Browser tests for the Calendar: a day with everything on it, and kinds switched off, on a desktop and a phone.

Run: npm run build, then python -I tests/Browser/calendar_test.py
Same throwaway SQLite setup as expense_forms_test.py. Set SHOTS=<folder> to keep screenshots.
"""

import re
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402
import quick_record_test as quick  # noqa: E402

from playwright.sync_api import expect  # noqa: E402

SEED = '''
$u = App\\Models\\User::where("email", "%s")->first();
App\\Models\\Note::query()->delete(); App\\Models\\TodoTask::query()->delete();
foreach ([[0, 12345.5], [1, 60], [3, 800]] as [$days, $amount]) {
    $row = ["user_id" => $u->id, "date" => today()->startOfMonth()->addDays(9 + $days)];
    App\\Models\\Expense::create([...$row, "description" => "Lunch with a long name of a place", "payment_method" => "Cash", "amount" => $amount]);
    App\\Models\\PersonalExpense::create([...$row, "description" => "Electricity bill", "payment_method" => "UPI", "done_by" => "Me", "amount" => 1150]);
    App\\Models\\Note::create([...$row, "title" => "Ration shop", "content" => "Closed on Monday"]);
    App\\Models\\TodoTask::create(["user_id" => $u->id, "title" => "Pay the fees", "priority" => "high", "due_on" => $row["date"]]);
    App\\Models\\Activity::create([...$row, "title" => "Gym"]);
}
'''


class CalendarChecks(quick.QuickChecks):
    def setUp(self) -> None:
        super().setUp()
        harness.artisan(harness.state['env'], 'tinker', '--execute', SEED.replace('%s', harness.EMAIL))

    def test_a_day_and_switching_kinds_off(self) -> None:
        page = self.page
        page.goto('/calendar')
        day = page.locator('.cal-day:not(.is-blank)').nth(9)
        self.press(day)
        page.wait_for_url(re.compile(r'date=.*#day$'))
        day = page.locator('.cal-day:not(.is-blank)').nth(9)
        expect(day).to_have_attribute('aria-current', 'date')
        listed = page.locator('#day')
        expect(listed).to_be_in_viewport()
        for text in ('Lunch with a long name', 'Electricity bill', 'Ration shop', 'Pay the fees', 'Gym'):
            expect(listed).to_contain_text(text)
        page.evaluate('window.scrollTo(0, 0)')
        self.fits('calendar')

        page.locator('[data-cal-kind="personal"]').uncheck()
        expect(listed.get_by_text('Electricity bill')).to_be_hidden()
        expect(day.locator('.cal-ev.is-personal')).to_be_hidden()
        # Remembered, also on another month
        page.reload()
        expect(page.locator('[data-cal-kind="personal"]')).not_to_be_checked()
        expect(page.locator('#day').get_by_text('Electricity bill')).to_be_hidden()
        for kind in ('expense', 'note', 'todo', 'other'):
            page.locator(f'[data-cal-kind="{kind}"]').uncheck()
        expect(page.locator('[data-cal-none]')).to_be_visible()
        for kind in ('expense', 'personal', 'note', 'todo', 'other'):
            page.locator(f'[data-cal-kind="{kind}"]').check()
        expect(page.locator('[data-cal-none]')).to_be_hidden()

        self.press(listed.get_by_role('link', name=re.compile('Ration shop')))
        expect(page.locator('main h1')).to_have_text('Ration shop')

    def test_another_month(self) -> None:
        page = self.page
        page.goto('/calendar?month=2026-03')
        expect(page.locator('input[name="month"]')).to_have_value('2026-03')
        self.press(page.get_by_role('link', name='The month before'))
        expect(page.locator('input[name="month"]')).to_have_value('2026-02')
        expect(page.locator('#day')).to_contain_text('Nothing on this day.')
        self.press(page.get_by_role('link', name='See the day by the clock'))
        expect(page.locator('main h1')).to_contain_text('February 01, 2026')


# The checks of the "+" menu have their own file
for name in [name for name in dir(quick.QuickChecks) if name.startswith('test_')]:
    setattr(CalendarChecks, name, None)


class DesktopCalendar(CalendarChecks, unittest.TestCase):
    name = 'desktop'
    sizes = [(1371, 600), (1024, 768), (768, 900)]


class PhoneCalendar(CalendarChecks, unittest.TestCase):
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
