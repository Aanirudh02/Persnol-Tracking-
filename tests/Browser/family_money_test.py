"""Browser tests for Family money: money moves, give back, starting amounts and unknown names, on a desktop and a phone.

Run: npm run build, then python -I tests/Browser/family_money_test.py
Same throwaway SQLite setup as expense_forms_test.py. Set SHOTS=<folder> to keep screenshots.
"""

import re
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402
import finance_hub_test as hub  # noqa: E402
from phone_pages_test import OVERFLOW  # noqa: E402

from playwright.sync_api import expect  # noqa: E402


class FamilyChecks(hub.BrowserChecks):
    def fits(self, name: str) -> None:
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], self.page.evaluate(OVERFLOW), width)
            self.assertEqual([], self.page.evaluate(hub.OUTSIDE_CARD), width)
            self.shot(f'{name}-{width}', True)
        self.resize(*self.sizes[0])

    def row(self, text: str):
        return self.page.locator('table.rc tbody tr').filter(has_text=text).first

    def more(self, row, text: str) -> None:
        self.press(row.locator('[data-ra-btn]'))
        self.press(self.page.locator('.ra-menu:visible').get_by_text(text, exact=True))

    def test_1_balances_and_settings(self) -> None:
        page = self.page
        page.goto('/finance/family')
        self.fits('balance')
        self.press(page.get_by_role('button', name='Set what Abba started with'))
        dialog = page.locator('#rec-member')
        dialog.locator('[name="opening_balance"]').fill('900')
        dialog.locator('[name="opening_as_of"]').fill('')
        self.press(dialog.get_by_role('button', name='Save'))
        # The server refused it: the form is open again with what was typed, and the reason
        expect(dialog.locator('.fe-msg:visible')).to_have_text('Pick the day.')
        expect(dialog.locator('[name="opening_balance"]')).to_have_value('900')
        expect(dialog.get_by_role('heading')).to_have_text('Abba')
        self.shot('refused')
        dialog.locator('[name="opening_as_of"]').fill('2020-01-01')
        dialog.locator('[name="add_to_expense"]').check()
        self.press(dialog.get_by_role('button', name='Save'))
        expect(self.row('Abba')).to_contain_text('₹600')
        self.more(self.row('Abba'), 'Settings')
        expect(dialog.locator('[name="add_to_expense"]')).to_be_checked()
        expect(dialog.locator('[name="add_to_income"]')).not_to_be_checked()
        self.press(dialog.get_by_role('button', name='Cancel'))

        # What Abba really has: the difference is a correction that can be removed
        hand = page.locator('#rec-hand')
        self.press(self.row('Abba').get_by_role('button', name='Correct it'))
        expect(hand.locator('[name="in_hand"]')).to_have_value('600')
        hand.locator('[name="in_hand"]').fill('')
        self.press(hand.get_by_role('button', name='Save'))
        expect(hand.locator('.fe-msg:visible')).to_have_text('Enter the amount.')
        hand.locator('[name="in_hand"]').fill('550')
        self.shot('in-hand')
        self.press(hand.get_by_role('button', name='Save'))
        expect(self.row('Abba')).to_contain_text('₹550')
        expect(self.row('Abba')).to_contain_text('Corrected −₹50')
        self.fits('corrected')
        self.press(self.row('Abba').get_by_role('link', name='Abba'))
        expect(page.locator('table.rc tbody tr').first).to_contain_text('Corrected to ₹550')
        self.fits('corrected-line')
        self.press(page.get_by_role('button', name='Remove'))
        expect(page.locator('body')).not_to_contain_text('Corrected to')
        page.goto('/finance/family')
        expect(self.row('Abba')).to_contain_text('₹600')

        # A name that is no member
        unknown = page.get_by_role('region', name='Names that are no family member')
        expect(unknown).to_contain_text('Grandmother')
        unknown.locator('select').first.select_option(label='This is Mother')
        self.press(unknown.get_by_role('button', name='Save').first)
        expect(page.get_by_role('region', name='Names that are no family member')).to_have_count(0)

    def test_2_a_money_move(self) -> None:
        page = self.page
        page.goto('/finance/family?tab=moves')
        self.press(page.get_by_role('button', name='+ Add money move'))
        dialog = page.locator('#rec-move')
        linked = dialog.locator('[name="is_linked"]')
        expect(linked).to_be_hidden()
        self.press(dialog.get_by_role('button', name='Save'))
        expect(dialog.locator('.fe-msg:visible')).to_have_count(3)
        self.shot('move-empty')
        dialog.locator('[name="from"]').select_option('outside')
        dialog.locator('[name="to"]').select_option('me')
        dialog.locator('[name="amount"]').fill('250')
        self.press(dialog.get_by_role('button', name='Save'))
        expect(dialog.locator('.fe-msg:visible')).to_have_text('Money that comes to you from outside is an income. Add it in Income.')
        # Father's money is my Income by his setting; Mother's is not
        dialog.locator('[name="from"]').select_option(label='Father')
        expect(linked).to_be_checked()
        expect(dialog.get_by_text('Add to my Income')).to_be_visible()
        dialog.locator('[name="from"]').select_option(label='Mother')
        expect(linked).not_to_be_checked()
        # Money I give can be my expense, with a category
        dialog.locator('[name="from"]').select_option('me')
        dialog.locator('[name="to"]').select_option(label='Mother')
        linked.check()
        self.press(dialog.get_by_role('button', name='Save'))
        expect(dialog.locator('.fe-msg:visible')).to_have_text('Pick a category.')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            self.shot(f'move-form-{width}')
        self.resize(*self.sizes[0])
        self.press(dialog.locator('.ss-btn'))
        self.press(dialog.locator('.ss-pop:visible, .ss-pop').get_by_text('Food', exact=True).first)
        self.press(dialog.get_by_role('button', name='Save'))
        row = self.row('Me → Mother')
        expect(row).to_contain_text('In my normal expenses')

        # Give back a part, then too much
        self.more(row, 'Give back')
        expect(dialog.get_by_role('heading')).to_have_text('Mother gives back to Me')
        expect(dialog.locator('[name="from"]')).to_be_hidden()
        dialog.locator('[name="amount"]').fill('999')
        self.press(dialog.get_by_role('button', name='Save'))
        expect(dialog.locator('.fe-msg:visible')).to_have_text('Only ₹250.00 is not given back yet.')
        expect(dialog.locator('[name="from"]')).to_be_hidden()
        dialog.locator('[name="amount"]').fill('100')
        self.press(dialog.get_by_role('button', name='Save'))
        expect(self.row('Me → Mother')).to_contain_text('₹150 not given back yet')
        expect(self.row('Mother → Me')).to_contain_text('Gives back ₹250')
        self.fits('moves')

        self.more(self.row('Me → Mother'), 'Edit')
        expect(linked).to_be_checked()
        expect(dialog.locator('[name="category_id"]')).not_to_have_value('')
        self.press(dialog.get_by_role('button', name='Cancel'))
        self.more(self.row('Me → Mother'), 'Delete')
        ask = page.locator('dialog:visible, [role="dialog"]:visible').last
        expect(ask).to_contain_text('What was given back is deleted too.')
        self.shot('delete')
        self.press(ask.get_by_text('Delete', exact=True))
        expect(page.locator('table.rc')).not_to_contain_text('Me → Mother')
        expect(page.locator('table.rc')).not_to_contain_text('Mother → Me')

    def test_3_the_other_pages(self) -> None:
        page = self.page
        page.goto('/finance/family?tab=who')
        expect(page.get_by_role('region', name='Who gave whom')).to_contain_text('₹45,000')
        self.fits('who')
        page.goto('/finance/family')
        self.press(page.locator('table.rc').get_by_role('link', name='Father', exact=True))
        expect(page.get_by_role('region', name='Every line')).to_contain_text('Taken from Outside')
        self.fits('member')
        if self.phone:
            page.goto('/dashboard')
            self.assertGreater(page.locator('a[href$="/finance/family"]').count(), 0)


class DesktopFamily(FamilyChecks, unittest.TestCase):
    name = 'desktop'
    sizes = [(1371, 600), (768, 1024), (1024, 768), (1920, 1080)]


class PhoneFamily(FamilyChecks, unittest.TestCase):
    name = 'phone'
    sizes = [(390, 844), (320, 640), (360, 740)]
    phone = True


if __name__ == '__main__':
    harness.start_app()
    try:
        passed = unittest.main(argv=sys.argv[:1], exit=False, verbosity=2).result.wasSuccessful()
    finally:
        harness.stop_app()
    sys.exit(0 if passed else 1)
