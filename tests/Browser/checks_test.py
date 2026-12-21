"""Browser tests for the error and check fixes of 2026-12-21, on a desktop and a phone: buttons whose
text has an apostrophe or a new line, the petrol form with its time and receipt photo, Classify
Expenses with its categories and pages, "Log trip" with its two times, and saved places.

Run: npm run build, then python -I tests/Browser/checks_test.py
Same throwaway SQLite setup as expense_forms_test.py. Set SHOTS=<folder> to keep screenshots.
"""

import base64
import re
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402
import finance_hub_test as hub  # noqa: E402
from phone_pages_test import OVERFLOW  # noqa: E402

from playwright.sync_api import expect  # noqa: E402

SEED = '''
$u = App\\Models\\User::where("email", "%s")->first();
foreach ([App\\Models\\Saving::class, App\\Models\\DailyBalance::class, App\\Models\\FuelEntry::class, App\\Models\\ScooterTrip::class, App\\Models\\SavedPlace::class, App\\Models\\Expense::class, App\\Models\\PersonalExpense::class] as $model) { $model::query()->forceDelete(); }
App\\Models\\Vehicle::firstOrCreate(["user_id" => $u->id, "name" => "Asha's scooty"], ["is_default" => true, "vehicle_type" => "scooty", "fuel_type" => "Petrol"]);
App\\Models\\Saving::create(["user_id" => $u->id, "source" => "Asha's gift", "amount" => 500, "saved_date" => today(), "status" => "active"]);
App\\Models\\DailyBalance::create(["user_id" => $u->id, "record_date" => today(), "categories_data" => ["Cash" => ["adjustment" => 5]], "notes" => "Counted the drawer.\\nAsha's \\"spare\\" note"]);
$food = App\\Models\\ExpenseCategory::firstOrCreate(["name" => "Check food", "user_id" => $u->id]);
$home = App\\Models\\PersonalExpenseCategory::firstOrCreate(["name" => "Check home", "user_id" => $u->id]);
foreach (range(1, 101) as $number) {
    App\\Models\\Expense::create(["user_id" => $u->id, "date" => today(), "amount" => 1, "description" => "Lunch ".$number, "category_id" => $food->id]);
}
App\\Models\\PersonalExpense::create(["user_id" => $u->id, "date" => today(), "amount" => 900, "description" => "Shirt", "category_id" => $home->id]);
'''

# The smallest picture there is
PHOTO = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')


class CheckChecks(hub.BrowserChecks):
    def setUp(self) -> None:
        super().setUp()
        harness.artisan(harness.state['env'], 'tinker', '--execute', SEED.replace('%s', harness.EMAIL))

    def fits(self, name: str) -> None:
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], self.page.evaluate(OVERFLOW), (name, width))
            self.shot(f'{name}-{width}', full=True)
        self.resize(*self.sizes[0])

    def test_buttons_with_an_apostrophe_or_a_new_line(self) -> None:
        page = self.page
        page.goto('/finance/savings')
        self.press(page.get_by_role('button', name='Withdraw').first)
        expect(page.locator('#max-withdraw-label')).to_contain_text("Asha's gift")
        page.goto('/finance/daily-balances')
        self.press(page.locator('button:visible', has_text='Adjust').first)
        # The box is one line, so the browser drops the line break itself
        expect(page.locator('#adj_modal_notes')).to_have_value('Counted the drawer.Asha\'s "spare" note')

    def test_the_minus_of_an_adjustment_stays(self) -> None:
        page = self.page
        page.goto('/finance/daily-balances')
        self.press(page.locator('button:visible', has_text='Adjust').first)
        box, sign = page.locator('#modal_Cash_adjustment'), page.locator('#btn_sign_Cash')
        saved = page.locator('#modal_Cash_adjustment_signed')
        closing = page.locator('#modal_Cash_closing')
        expect(sign).to_have_text('+')
        start = float(closing.input_value()) - 5

        # The amount first, then the sign
        box.fill('50')
        self.press(sign)
        expect(sign).to_have_text('\u2212')
        expect(box).to_have_value('50')
        expect(saved).to_have_value('-50')
        # Typing again does not bring the plus back
        box.fill('')
        box.press_sequentially('70')
        expect(sign).to_have_text('\u2212')
        expect(saved).to_have_value('-70')
        self.assertAlmostEqual(start - 70, float(closing.input_value()))

        # The sign first, then the amount; and twice gives plus again
        self.press(sign)
        expect(sign).to_have_text('+')
        box.fill('')
        self.press(sign)
        box.press_sequentially('12.5')
        expect(sign).to_have_text('\u2212')
        expect(saved).to_have_value('-12.5')
        # A typed minus means the same as the button
        self.press(sign)
        box.fill('-30')
        box.blur()
        expect(sign).to_have_text('\u2212')
        expect(box).to_have_value('30')
        expect(saved).to_have_value('-30')
        self.shot('adjustment', full=False)

        self.press(page.locator('#adjustment-modal button[type="submit"]'))
        page.wait_for_load_state()
        self.press(page.locator('button:visible', has_text='Adjust').first)
        expect(sign).to_have_text('\u2212')
        expect(box).to_have_value('30')
        expect(saved).to_have_value('-30')

    def test_a_petrol_fill_with_its_time_and_receipt(self) -> None:
        page = self.page
        page.goto('/petrol')
        self.press(page.get_by_role('button', name='+ Record Petrol Fill'))
        window = page.locator('#add-petrol-modal')
        expect(window.locator('[name="time"]')).to_have_value(re.compile(r'^\d\d:\d\d'))
        window.locator('[name="amount"]').fill('500')
        window.locator('[name="litres"]').fill('5')
        window.locator('[name="receipt_image"]').set_input_files({'name': 'bill.png', 'mimeType': 'image/png', 'buffer': PHOTO})
        self.shot('petrol-form', full=False)
        self.press(window.get_by_role('button', name='Save Petrol Entry'))
        expect(page.locator('main table tbody tr [data-lightbox-gallery]')).to_be_visible()
        self.fits('petrol-list')

    def test_log_a_trip_with_its_start_and_end_time(self) -> None:
        page = self.page
        page.goto('/scooter/plan')
        start, end = page.locator('#start_time'), page.locator('#end_time')
        expect(end).to_have_value(re.compile(r'^\d\d:\d\d'))
        page.locator('[name="date"]').fill('2026-12-01')
        # Places picked before, so nothing is looked up
        page.evaluate("""() => { for (const [id, value] of Object.entries({ from_label: 'Home', to_label: 'Office',
            start_latitude: '11.01', start_longitude: '77.01', end_latitude: '11.03', end_longitude: '77.03' })) document.getElementById(id).value = value; }""")
        end.fill('09:40')
        # A real key press: from now on the field no longer follows the clock
        end.press('ArrowUp')
        end.press('ArrowDown')
        save = page.get_by_role('button', name='Save completed trip')
        self.press(save)
        # No start time: the form stays
        expect(page).to_have_url(re.compile('/scooter/plan'))
        start.fill('09:05')
        self.fits('log-trip')
        self.press(save)
        page.wait_for_url(re.compile(r'/scooter($|\?)'))
        expect(page.locator('main')).to_contain_text('9:05 AM')
        expect(page.locator('main')).to_contain_text('9:40 AM')
        page.locator('a[href$="/edit"]:visible').first.click()
        expect(page.locator('#start_time')).to_have_value('09:05')
        expect(page.locator('#end_time')).to_have_value('09:40')
        self.fits('trip-edit')

    def test_saved_places_are_added_changed_and_offered(self) -> None:
        page = self.page
        page.route('**/geo/search*', lambda route: route.fulfill(status=200, content_type='application/json',
                   body='[{"label": "Town hall, Big Bazaar Street, Coimbatore 641001", "lat": 11.0012, "lng": 76.9629}]'))
        page.goto('/scooter/places')
        self.press(page.get_by_role('button', name='+ Add place'))
        window = page.locator('#place-modal')
        window.locator('#place-name').fill("Amma's house")
        window.locator('#place-find').press_sequentially('Town')
        self.press(window.locator('#place-suggest button').first)
        expect(window.locator('#place-latitude')).to_have_value('11.0012')
        window.locator('#place-keywords').fill('amma, home')
        self.shot('place-form', full=False)
        self.press(window.get_by_role('button', name='Save place'))
        row = page.locator('main table tbody tr')
        expect(row).to_contain_text("Amma's house")
        expect(row).to_contain_text('Also: amma, home')
        self.fits('places')

        self.press(row.get_by_role('button').first)
        self.press(page.get_by_role('menuitem', name='Edit'))
        expect(window.locator('#place-name')).to_have_value("Amma's house")
        window.locator('#place-name').fill('Home')
        self.press(window.get_by_role('button', name='Save place'))
        expect(row).to_contain_text('Home')

        page.unroute('**/geo/search*')

    def test_a_silent_map_server_is_said(self) -> None:
        page = self.page
        page.route('**/geo/search*', lambda route: route.fulfill(status=503, content_type='application/json', body='{"message": "x"}'))
        page.goto('/scooter/plan')
        page.locator('#from_label').press_sequentially('Central')
        expect(page.locator('#from_suggest')).to_contain_text('The map search is not answering')
        # A tap outside closes the list, which lies over the button below
        self.press(page.get_by_role('heading', name='Log trip'))
        self.press(page.get_by_role('button', name='Add stop (via)'))
        page.locator('.stop-row input[type="text"]').press_sequentially('Library')
        expect(page.locator('.stop-row .geo-suggest')).to_contain_text('The map search is not answering')
        self.fits('maps-silent')
        # The browser notes each 503 itself
        page.unroute('**/geo/search*')
        self.errors[:] = [error for error in self.errors if '503' not in error]

    def test_a_picked_tag_shows_its_colour_at_once(self) -> None:
        page = self.page
        page.goto('/finance/classification?domain=all')
        row = page.locator('#classification-form input[value=""]').first.locator('xpath=../..')
        pills = row.locator('input[type="radio"]:not([value=""]) + span')
        def colour(number: int) -> str:
            page.wait_for_function('() => !document.getAnimations().length')
            return pills.nth(number).evaluate('element => getComputedStyle(element).backgroundColor')

        self.press(row.locator('input[value=""] + span'))
        plain = colour(0)
        self.press(pills.nth(0))
        first = colour(0)
        self.assertNotEqual(plain, first)
        self.press(pills.nth(1))
        self.assertEqual(plain, colour(0))
        self.assertNotEqual(plain, colour(1))
        self.shot('classify-tag', full=False)

    def test_classify_expenses_by_category_and_page(self) -> None:
        page = self.page
        page.goto('/finance/classification?domain=all')
        expect(page.locator('#classification-form [name^="classifications["][value=""]')).to_have_count(100)
        expect(page.locator('#classification-form')).to_contain_text('100 of 102 on this page')
        self.fits('classify-all')
        value = page.locator('#filter-form [name="category_id"] option', has_text='Check home').get_attribute('value')
        page.locator('#filter-form [name="category_id"]').select_option(value)
        page.wait_for_url(re.compile('category_id=personal-'))
        expect(page.locator('#classification-form [name^="classifications["][value=""]')).to_have_count(1)
        expect(page.locator('#classification-form')).to_contain_text('Shirt')
        self.fits('classify-personal')


class DesktopChecks(CheckChecks, unittest.TestCase):
    name = 'desktop'
    sizes = [(1371, 600), (1024, 768)]


class PhoneChecks(CheckChecks, unittest.TestCase):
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
