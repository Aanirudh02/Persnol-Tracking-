"""Browser tests for the "+" menu and its way back, notes in sections and the to-do page, on a desktop and a phone.

Run: npm run build, then python -I tests/Browser/quick_record_test.py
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


class QuickChecks(hub.BrowserChecks):
    def plus(self, name: str) -> None:
        self.press(self.page.locator('[onclick="window.openQuickAdd()"]:visible').first)
        menu = self.page.locator('#quick-add-modal')
        expect(menu).to_be_visible()
        self.press(menu.get_by_role('link', name=name, exact=True))
        self.page.wait_for_url(re.compile(r'[?&]back='))

    def fits(self, name: str) -> None:
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], self.page.evaluate(OVERFLOW), (name, width))
            self.shot(f'{name}-{width}')
        self.resize(*self.sizes[0])

    def test_the_menu_opens_the_real_forms_and_comes_back(self) -> None:
        page = self.page
        page.goto('/calendar')
        self.press(page.locator('[onclick="window.openQuickAdd()"]:visible').first)
        expect(page.locator('#quick-add-modal a')).to_have_count(11)
        self.fits('quick-menu')
        page.keyboard.press('Escape')
        expect(page.locator('#quick-add-modal')).to_be_hidden()

        self.plus('Expense')
        page.locator('[data-xf="amount"]').fill('45')
        page.locator('[data-xf="description"]').fill('Quick tea')
        page.locator('[data-xf="category"]').evaluate(
            "select => { select.value = [...select.options].find((item) => item.value).value; select.dispatchEvent(new Event('change', { bubbles: true })); }")
        page.locator('[data-xf="description"]').press('Control+Enter')
        page.wait_for_url(re.compile(r'/calendar$'))
        expect(page.locator('#toast-container > div', has_text='Expense')).to_be_visible()
        page.goto('/finance/expenses?search=Quick+tea')
        expect(page.locator('main')).to_contain_text('Quick tea')

        self.plus('Food')
        expect(page.locator('#food-log-form')).to_be_visible()

    def test_a_trip_and_an_activity(self) -> None:
        page = self.page
        page.goto('/notes')
        self.plus('Activity')
        self.fits('activity-form')
        page.locator('main [name="title"]').fill('Gym')
        self.press(page.locator('main form button[type="submit"]'))
        page.wait_for_url(re.compile(r'/notes$'))

        self.plus('Trip')
        self.press(page.locator('[data-trip-add-stop]'))
        page.locator('[data-trip-stops] input').fill('Bakery')
        self.assertEqual('[{"label":"Bakery"}]', page.locator('[name="stops"]').input_value())
        self.fits('trip-form')
        self.press(page.locator('[data-trip-form] button[type="submit"]'))
        page.wait_for_url(re.compile(r'/notes$'))

    def test_notes(self) -> None:
        page = self.page
        page.goto('/notes')
        page.locator('main textarea').fill('A calm day')
        self.press(page.locator('main form:has(textarea) button[type="submit"]'))
        page.wait_for_load_state()
        expect(page.locator('main textarea')).to_have_value('A calm day')
        self.fits('my-day')

        page.goto('/notes/create')
        title = page.locator('main [name="title"]')
        page.locator('[name="note_section_id"]').select_option('day')
        expect(title).to_be_hidden()
        page.locator('[name="note_section_id"]').select_option(label='Ideas')
        self.press(page.locator('main form button[type="submit"]'))
        expect(page.locator('main .fe-msg:visible')).to_have_count(2)
        title.fill('Shop list app')
        page.locator('main [name="content"]').fill('First line\nSecond line')
        self.fits('note-form')
        self.press(page.locator('main form button[type="submit"]'))
        page.wait_for_load_state()
        expect(page.locator('.ct-tab.is-on')).to_contain_text('Ideas')
        self.press(page.locator('.note-text summary').first)
        expect(page.locator('.note-text details p').first).to_contain_text('Second line')
        self.fits('notes-ideas')

    def test_todo(self) -> None:
        page = self.page
        page.goto('/dashboard')
        self.plus('To-do')
        expect(page.locator('main [name="title"]')).to_be_focused()
        page.locator('main [name="title"]').fill('Pay college fees')
        page.locator('main [name="priority"]').select_option('high')
        self.press(page.locator('.todo-form button[type="submit"]'))
        page.wait_for_url(re.compile(r'/dashboard$'))
        page.goto('/todos')
        row = page.locator('tr', has_text='Pay college fees').first
        expect(row).to_contain_text('High')
        self.fits('todo')
        self.press(row.get_by_role('button', name='Done', exact=True))
        page.wait_for_load_state()
        expect(page.locator('tr', has_text='Pay college fees')).to_have_count(0)
        page.goto('/todos?tab=done')
        expect(page.locator('tr', has_text='Pay college fees').first).to_contain_text('Done')


class DesktopQuick(QuickChecks, unittest.TestCase):
    name = 'desktop'
    sizes = [(1371, 600), (1024, 768), (768, 900)]


class PhoneQuick(QuickChecks, unittest.TestCase):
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
