"""Browser tests (Playwright for Python) for the shared field-by-field validation.

Run from the project folder, after `npm run build`:

    python -I tests/Browser/field_validation_test.py

Same throwaway SQLite setup as expense_forms_test.py (it is reused from there). Every form is sent
empty and with wrong values, on desktop (1280x800) and phone (390x844); each message must sit right
under its own field, the field must be outlined red, nothing may be saved, the cursor must land on
the first wrong field, and the message must clear once the field is fixed. Server errors (the browser
check switched off) must come back under the same field with the typed values kept.
"""

import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402

from playwright.sync_api import expect  # noqa: E402

UNDER = """(selector) => {
    const field = document.querySelector(selector);
    if (!field) return { found: false };
    const control = field.ssButton || field;
    const id = control.getAttribute('aria-describedby');
    const msg = id ? document.getElementById(id) : null;
    const box = control.getBoundingClientRect();
    if (!msg) return { found: true, bad: control.classList.contains('fe-bad'), text: null };
    const m = msg.getBoundingClientRect();
    return {
        found: true,
        bad: control.classList.contains('fe-bad'),
        text: msg.textContent.trim(),
        below: m.top >= box.bottom - 2 && m.top - box.bottom < 90,
        overlap: m.left < box.right && m.right > box.left,
        visible: m.height > 0 && m.width > 0,
        focused: document.activeElement === control,
    };
}"""

SUBMIT = """(selector) => { const form = document.querySelector(selector); form.requestSubmit(form.querySelector('[data-xf="save"], [data-if="save"]') || undefined); }"""


class FieldValidationCases:
    viewport = {'width': 1280, 'height': 800}

    @classmethod
    def setUpClass(cls) -> None:
        cls.playwright = harness.sync_playwright().start()
        cls.browser = harness.launch_browser(cls.playwright)
        cls.context = cls.browser.new_context(viewport=cls.viewport, base_url=harness.state['base'])
        page = cls.context.new_page()
        page.goto('/login')
        page.fill('input[name="login"]', harness.EMAIL)
        page.fill('input[name="password"]', harness.PASSWORD)
        page.locator('form').filter(has=page.locator('input[name="password"]')).locator('button[type="submit"]').click()
        page.wait_for_url('**/dashboard')
        page.close()

    @classmethod
    def tearDownClass(cls) -> None:
        cls.context.close()
        cls.browser.close()
        cls.playwright.stop()

    def setUp(self) -> None:
        self.page = self.context.new_page()
        self.errors: list[str] = []
        self.page.on('pageerror', lambda error: self.errors.append(str(error)))

    def tearDown(self) -> None:
        self.page.close()
        self.assertEqual([], self.errors, 'no JavaScript errors')

    # ---------- helpers ----------
    def under(self, selector: str) -> dict:
        return self.page.evaluate(UNDER, selector)

    def assert_message(self, selector: str, text: str | None = None, focused: bool | None = None) -> None:
        info = self.under(selector)
        self.assertTrue(info['found'], f'{selector} exists')
        self.assertTrue(info['bad'], f'{selector} is outlined red')
        self.assertIsNotNone(info['text'], f'{selector} has a message')
        if text is not None:
            self.assertIn(text, info['text'], f'{selector} message')
        self.assertTrue(info['visible'], f'{selector} message is visible')
        self.assertTrue(info['below'], f'{selector} message sits right under the field')
        self.assertTrue(info['overlap'], f'{selector} message lines up with the field')
        if focused is not None:
            self.assertEqual(focused, info['focused'], f'{selector} has the cursor')

    def pick_any_category(self) -> None:
        self.page.evaluate("""() => {
            const select = document.querySelector('#expense-form [data-xf="category"]');
            select.value = [...select.options].find((option) => option.value).value;
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }""")

    def assert_clear(self, selector: str) -> None:
        info = self.under(selector)
        self.assertFalse(info['bad'], f'{selector} is no longer red')
        self.assertIsNone(info['text'], f'{selector} message cleared')

    def submit(self, form_selector: str) -> None:
        self.page.evaluate(SUBMIT, form_selector)
        self.page.wait_for_timeout(150)

    def form_at(self, path: str) -> str:
        return f'form[action="{harness.state["base"]}{path}"]'

    # ---------- expense ----------
    def test_expense_empty_then_fixed(self) -> None:
        page = self.page
        page.goto('/finance/expenses/create')
        page.locator('[data-xf="amount"]').focus()
        page.keyboard.press('Control+Enter')
        page.wait_for_timeout(150)
        self.assertIn('/finance/expenses/create', page.url, 'nothing was sent')
        self.assert_message('[data-xf="amount"]', 'Enter the amount.', focused=True)
        self.assert_message('[data-xf="description"]', 'Enter a description.')
        self.assert_message('[data-xf="category"]', 'Pick a category.')
        expect(page.locator('#expense-form [data-xf="msg"]')).to_contain_text('Fix 3 fields')

        page.locator('[data-xf="amount"]').fill('0')
        self.assert_message('[data-xf="amount"]', 'Enter the amount.')
        page.locator('[data-xf="amount"]').fill('45')
        self.assert_clear('[data-xf="amount"]')
        self.assert_message('[data-xf="description"]')
        expect(page.locator('#expense-form [data-xf="msg"]')).to_contain_text('Fix 2 fields')
        page.locator('[data-xf="description"]').fill('Browser tea')
        self.assert_clear('[data-xf="description"]')
        expect(page.locator('#expense-form [data-xf="msg"]')).to_have_text('Pick a category.')
        self.pick_any_category()
        self.assert_clear('[data-xf="category"]')

    def test_expense_server_errors_come_back_under_the_field(self) -> None:
        page = self.page
        page.goto('/finance/expenses/create')
        page.locator('[data-xf="description"]').fill('Browser server check')
        # Switch the browser check off so the server answers
        page.evaluate("""() => { const f = document.getElementById('expense-form'); f.feCheck = null; f.setAttribute('data-no-fe', ''); }""")
        self.submit('#expense-form')
        page.wait_for_load_state('networkidle')
        self.assertIn('/finance/expenses/create', page.url)
        self.assert_message('[data-xf="amount"]', 'amount', focused=True)
        expect(page.locator('[data-xf="description"]')).to_have_value('Browser server check')
        expect(page.locator('#expense-form .xf-errors')).to_be_hidden()

    def test_personal_expense_needs_amount_and_category(self) -> None:
        page = self.page
        page.goto('/finance/personal-expenses/create')
        self.submit('form[data-expense-form]')
        self.assert_message('form[data-expense-form] [data-xf="amount"]', 'Enter the amount.', focused=True)
        self.assert_message('form[data-expense-form] [data-xf="category"]', 'Pick a category.')

    # ---------- income ----------
    def test_income_empty_and_wrong_amount(self) -> None:
        page = self.page
        page.goto('/finance/income/create')
        page.locator('[data-if="amount"]').fill('abc')
        page.locator('[data-if="amount"]').press('Control+Enter')
        page.wait_for_timeout(150)
        self.assertIn('/finance/income/create', page.url)
        self.assert_message('[data-if="amount"]', 'Enter the amount.', focused=True)
        page.locator('[data-if="amount"]').fill('250')
        self.assert_clear('[data-if="amount"]')

    # ---------- bulk add ----------
    def test_bulk_add_marks_the_bad_cell(self) -> None:
        page = self.page
        page.goto('/finance/bulk-entry')
        first = 'tbody[data-row]:first-of-type'
        page.locator(f'{first} input[data-field="description"]').fill('Tea without amount')
        self.submit('form:has(tbody[data-row])')
        self.assertIn('/finance/bulk-entry', page.url)
        self.assert_message(f'{first} input[data-field="amount"]', 'Enter the amount.', focused=True)
        page.locator(f'{first} input[data-field="amount"]').fill('20')
        self.assert_clear(f'{first} input[data-field="amount"]')

    # ---------- food ----------
    def test_food_needs_an_item_name(self) -> None:
        page = self.page
        page.goto('/food?add=1')
        self.submit('#food-log-form')
        self.assert_message('#food-log-form [name="items[0][item_name]"]', 'Enter at least one item name.', focused=True)
        page.locator('#food-log-form [name="items[0][item_name]"]').fill('Dosa')
        page.locator('#food-log-form [name="items[0][amount]"]').fill('abc')
        page.locator('#food-log-form [data-ff="mode-chips"]').focus()
        page.keyboard.press('3')
        self.submit('#food-log-form')
        self.assert_clear('#food-log-form [name="items[0][item_name]"]')
        self.assert_message('#food-log-form [name="items[0][amount]"]', 'Enter a valid amount.', focused=True)
        self.assert_message('#food-log-form [name="parent_expense_id"]', 'Pick the expense')

    # ---------- quick add ----------
    def test_quick_add_expense_empty_and_negative(self) -> None:
        page = self.page
        page.goto('/finance/expenses')
        page.evaluate('window.openQuickAdd()')
        self.submit('#qtab-expense')
        self.assert_message('#qtab-expense [name="amount"]', 'Enter the amount.', focused=True)
        self.assert_message('#qtab-expense [name="description"]', 'Enter the description.')
        page.locator('#qtab-expense [name="amount"]').fill('-5')
        self.submit('#qtab-expense')
        self.assert_message('#qtab-expense [name="amount"]', 'more than 0')
        expect(page.locator('#qtab-expense [name="category_id"]')).to_have_value('')

    # ---------- money back ----------
    def test_money_back_amount(self) -> None:
        page = self.page
        page.goto('/finance/expenses/create')
        page.locator('[data-xf="amount"]').fill('100')
        page.locator('[data-xf="description"]').fill('Money back browser check')
        self.pick_any_category()
        page.locator('[data-xf="description"]').press('Control+Enter')
        page.wait_for_url('**/finance/expenses')
        page.get_by_text('Money back browser check').first.click()
        page.wait_for_load_state('networkidle')
        if '/finance/expenses/' not in page.url:
            href = page.locator('a[href*="/finance/expenses/"]').filter(has_text='Money back browser check').first.get_attribute('href')
            page.goto(href)
        form = 'form[id^="money-back-expense-"]'
        self.submit(form)
        self.assert_message(f'{form} [name="amount"]', 'Enter the amount.', focused=True)
        page.locator(f'{form} [name="amount"]').fill('500')
        self.submit(form)
        self.assert_message(f'{form} [name="amount"]', 'at most')

    # ---------- vehicles, odometer, petrol ----------
    def test_vehicle_add_name_and_mileage(self) -> None:
        page = self.page
        page.goto('/vehicles/create')
        form = '#vehicle-form'
        page.locator(f'{form} [name="name"]').fill('')
        page.locator(f'{form} [name="default_mileage_kmpl"]').fill('500')
        self.submit(form)
        self.assert_message(f'{form} [name="name"]', 'Enter the', focused=True)
        self.assert_message(f'{form} [name="default_mileage_kmpl"]', 'at most 200')

    def test_odometer_reading_needs_km(self) -> None:
        page = self.page
        page.goto('/odometer')
        form = self.form_at('/odometer')
        self.submit(form)
        self.assert_message(f'{form} [name="odometer_km"]', 'Enter the', focused=True)

    def test_odometer_large_jump_asks_about_skipped_readings(self) -> None:
        page = self.page
        page.goto('/odometer')
        form = '#odometer-reading-form'
        base = page.evaluate("() => { const s = vehicleSnapshots[document.getElementById('vehicle_id').value]; return Math.ceil((s && s.last_km) || 35000) + 509; }")
        page.evaluate("switchToTab('source')")
        expect(page.locator('#new-cycle-row')).to_be_hidden()
        page.locator(f'{form} [name="odometer_km"]').fill(str(base))
        self.submit(form)
        page.wait_for_load_state('networkidle')

        page.evaluate("switchToTab('intermediate')")
        expect(page.locator('#new-cycle-row')).to_be_visible()
        expect(page.locator('#new-cycle-row')).to_contain_text('Start a new cycle (skipped readings)')
        page.locator(f'{form} [name="odometer_km"]').fill(str(base + 10))
        expect(page.locator('#skip-question')).to_be_hidden()
        page.locator(f'{form} [name="odometer_km"]').fill(str(base + 1180))
        expect(page.locator('#skip-question')).to_be_visible()
        expect(page.locator('#skip-question')).to_contain_text('Did you skip readings?')
        expect(page.locator('#skip-question-detail')).to_contain_text('1,180 km since the last reading')

        self.submit(form)
        self.assertIn('/odometer', page.url)
        self.assert_message('#skip-question', 'Pick Start new cycle or Continue this cycle.')

        page.locator('#skip-question [data-cycle-choice="new"]').click()
        page.wait_for_load_state('networkidle')
        expect(page.get_by_text('stay untracked').first).to_be_visible()

    def test_petrol_fill_amount_and_litres(self) -> None:
        page = self.page
        page.goto('/petrol')
        page.evaluate("document.getElementById('add-petrol-modal').classList.remove('hidden')")
        form = self.form_at('/petrol')
        page.locator(f'{form} [name="litres"]').fill('0.05')
        self.submit(form)
        self.assert_message(f'{form} [name="amount"]', 'Enter the', focused=True)
        self.assert_message(f'{form} [name="litres"]', 'at least 0.1')

    # ---------- settings, family, friends ----------
    def test_settings_list_add_needs_a_name(self) -> None:
        page = self.page
        page.goto('/settings#lists')
        form = self.form_at('/categories/food')
        self.submit(form)
        self.assert_message(f'{form} [name="name"]', 'Enter the', focused=True)

    def test_family_member_needs_a_name(self) -> None:
        page = self.page
        page.goto('/family-members')
        page.evaluate("document.getElementById('family-member-modal').classList.remove('hidden')")
        self.submit('#family-form')
        self.assert_message('#family-form [name="name"]', 'Enter the', focused=True)

    def test_friend_needs_a_name(self) -> None:
        page = self.page
        page.goto('/finance/friends')
        page.evaluate("document.getElementById('add-friend-modal').classList.remove('hidden')")
        form = self.form_at('/finance/friends/store')
        self.submit(form)
        self.assert_message(f'{form} [name="name"]', 'Enter the', focused=True)

    def test_server_error_reopens_a_hidden_popup_on_its_field(self) -> None:
        page = self.page
        page.goto('/finance/friends')
        form = self.form_at('/finance/friends/store')
        page.evaluate("""(selector) => { const f = document.querySelector(selector); f.setAttribute('data-no-fe', ''); f.requestSubmit(); }""", form)
        page.wait_for_load_state('networkidle')
        expect(page.locator('#add-friend-modal')).to_be_visible()
        self.assert_message(f'{form} [name="name"]', 'required', focused=True)


class DesktopFieldValidationTest(FieldValidationCases, unittest.TestCase):
    viewport = {'width': 1280, 'height': 800}


class PhoneFieldValidationTest(FieldValidationCases, unittest.TestCase):
    viewport = {'width': 390, 'height': 844}


if __name__ == '__main__':
    harness.start_app()
    try:
        unittest.main(verbosity=2)
    finally:
        harness.stop_app()
