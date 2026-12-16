"""Browser tests (Playwright for Python) for breaking credit/debt links.

Run from the project folder, after `npm run build`:

    python -I tests/Browser/credit_unlink_test.py

Same throwaway SQLite setup as expense_forms_test.py (reused from there). Covers the shared
"what should happen to the link?" dialog: deleting a filed payment, deleting the expense filed
from it (the question comes back from the server), filing it again, editing a filed payment
(tick which fields to copy), and deleting the credit itself. Cancel must change nothing.
"""

import re
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402

from playwright.sync_api import expect  # noqa: E402

DIALOG = '#link-choice-dialog'


class CreditUnlinkBrowserTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        harness.artisan(harness.state['env'], 'tinker', '--execute',
                        '$u = App\\Models\\User::where("email", "' + harness.EMAIL + '")->first();'
                        'App\\Models\\Friend::firstOrCreate(["user_id" => $u->id, "name" => "Ravi"], ["role" => "Friend"]);')
        cls.playwright = harness.sync_playwright().start()
        cls.browser = harness.launch_browser(cls.playwright)
        cls.context = cls.browser.new_context(viewport={'width': 1280, 'height': 800}, base_url=harness.state['base'])
        cls.page = cls.context.new_page()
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

    def credits_page(self) -> None:
        self.page.goto('/finance/credits?type=credit')
        # Lines open in place, and stay open after a save
        toggle = self.page.locator('[data-ledger-toggle]').first
        if toggle.count() and toggle.get_attribute('aria-expanded') != 'true':
            toggle.click()

    def add_payment(self, amount: str, register: bool) -> None:
        form = self.page.locator('form[action$="/payments"]').first
        form.locator('input[name="amount"]').fill(amount)
        form.locator('input[name="register_as_expense"]').set_checked(register)
        form.get_by_role('button', name='Add', exact=True).click()
        self.page.wait_for_load_state()

    def expense_id(self) -> int:
        text = self.page.locator('a', has_text=re.compile(r'✅ Expense #\d+')).first.inner_text()
        return int(re.search(r'#(\d+)', text).group(1))

    def test_every_way_of_breaking_a_credit_link_asks_first(self) -> None:
        page = self.page
        self.credits_page()
        page.get_by_role('button', name='+ Add credit').click()
        add = page.locator('form[action$="/finance/credits"]')
        add.locator('input[name="amount"]').fill('1000')
        add.locator('input[name="file_initial"]').uncheck()
        add.get_by_role('button', name='Save credit').click()
        page.wait_for_load_state()
        self.credits_page()

        # 1. Delete a filed payment: Cancel keeps it
        self.add_payment('400', True)
        first_expense = self.expense_id()
        page.get_by_label('Delete payment').first.click()
        dialog = page.locator(DIALOG)
        expect(dialog).to_be_visible()
        expect(dialog.get_by_role('button', name=f'Also delete Expense #{first_expense}')).to_be_visible()
        expect(dialog.get_by_role('button', name='Delete payment only')).to_be_visible()
        dialog.get_by_role('button', name='Cancel').click()
        expect(dialog).to_be_hidden()
        expect(page.get_by_text(f'✅ Expense #{first_expense}')).to_be_visible()

        # 2. Edit the filed payment: the tick list copies the amount to the expense
        page.get_by_role('button', name='Edit', exact=True).first.click()
        edit = page.locator('form[id^="edit-payment-"]').first
        edit.locator('input[name="amount"]').fill('350')
        edit.get_by_role('button', name='Save').click()
        prompt = page.locator('[id^="linked-sync-edit-payment-"]').first
        expect(prompt).to_be_visible()
        expect(prompt.get_by_text('Amount: 400.00 → 350')).to_be_visible()
        prompt.get_by_role('button', name='Update both places').click()
        page.wait_for_load_state()
        expect(page.get_by_text(f'Expense #{first_expense} updated to match.')).to_be_visible()

        # 3. Delete the expense from the expense list: the server asks, then unlink only
        page.goto('/finance/expenses')
        page.evaluate(f"openExpenseDeleteModal({first_expense}, 'Credit payment', 350, '05 Oct 2026', false)")
        page.locator('#action-delete-form button').click()
        page.wait_for_load_state()
        expect(dialog).to_be_visible()
        expect(dialog.get_by_text('Delete linked expense?')).to_be_visible()
        dialog.get_by_role('button', name='Delete expense only').click()
        page.wait_for_load_state()
        self.credits_page()
        expect(page.get_by_text(f'Expense #{first_expense} in trash')).to_be_visible()

        # 4. File the payment again, then delete payment and its new expense together
        page.get_by_role('button', name='📗 Register as expense').first.click()
        page.wait_for_load_state()
        second_expense = self.expense_id()
        self.assertNotEqual(first_expense, second_expense)
        page.get_by_label('Delete payment').first.click()
        dialog.get_by_role('button', name=f'Also delete Expense #{second_expense}').click()
        page.wait_for_load_state()
        expect(page.get_by_text(f'Expense #{second_expense} deleted too.')).to_be_visible()
        expect(page.get_by_label('Delete payment')).to_have_count(0)

        # 5. Delete the credit: Cancel keeps it, then delete it
        self.add_payment('100', True)
        page.locator('form[action*="/finance/credits/"][data-link-choice]').filter(has=page.get_by_role('button', name='Delete', exact=True)).first.get_by_role('button', name='Delete', exact=True).click()
        expect(dialog.get_by_role('button', name='Delete credit and linked records')).to_be_visible()
        dialog.get_by_role('button', name='Cancel').click()
        expect(page.get_by_label('Delete payment')).to_have_count(1)
        page.locator('form[action*="/finance/credits/"][data-link-choice]').filter(has=page.get_by_role('button', name='Delete', exact=True)).first.get_by_role('button', name='Delete', exact=True).click()
        dialog.get_by_role('button', name='Delete credit only').click()
        page.wait_for_load_state()
        expect(page.get_by_text('Credit deleted; linked records were kept.')).to_be_visible()
        expect(page.get_by_label('Delete payment')).to_have_count(0)


if __name__ == '__main__':
    harness.start_app()
    try:
        unittest.main(verbosity=2)
    finally:
        harness.stop_app()
