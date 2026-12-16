"""Browser tests (Playwright for Python) for merging categories and the Rules dialog in Settings.

Run from the project folder, after `npm run build`:

    python -I tests/Browser/category_merge_test.py

Same throwaway SQLite setup as expense_forms_test.py (reused from there).
"""

import os
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402

from playwright.sync_api import expect  # noqa: E402


class CategoryMergeBrowserTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        harness.artisan(harness.state['env'], 'tinker', '--execute',
                        '$u = App\\Models\\User::where("email", "' + harness.EMAIL + '")->first();'
                        'foreach (["Mine", "Own"] as $n) { App\\Models\\PersonalExpenseCategory::create(["user_id" => $u->id, "name" => $n, "color" => "#3b82f6"]); }')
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

    def shot(self, name: str) -> None:
        if os.environ.get('SHOTS'):
            self.page.screenshot(path=os.path.join(os.environ['SHOTS'], name + '.png'))

    def test_rules_open_and_close(self) -> None:
        page = self.page
        page.goto('/settings#categories')
        page.locator('[data-open-rules]').click()
        expect(page.locator('#category-rules')).to_be_visible()
        self.shot('rules')
        page.set_viewport_size({'width': 390, 'height': 800})
        self.shot('rules_phone')
        page.set_viewport_size({'width': 1280, 'height': 800})
        page.keyboard.press('Escape')
        expect(page.locator('#category-rules')).to_be_hidden()

    def test_dropping_a_category_asks_subcategory_or_merge(self) -> None:
        page = self.page
        page.goto('/settings#categories')
        page.locator('[data-kind-button="personal"]').click()
        panel = page.locator('[data-kind-panel="personal"]')

        def row(name: str):
            return panel.locator('[data-cat]', has=page.get_by_role('button', name=f'Actions for {name}', exact=True))

        row('Tour').drag_to(row('Shopping'))
        ask = page.locator('[data-drop-ask]')
        expect(ask).to_contain_text('What should happen to Tour?')
        self.shot('drop')
        ask.get_by_role('button', name='Merge it into Shopping').click()
        expect(page.locator('#merge-cat-new-name')).to_have_value('Shopping')
        expect(page.locator('#merge-cat-confirm')).to_be_enabled()
        self.shot('drop_merge')
        page.locator('#merge-cat-modal [data-merge-close]').first.click()

        row('Tour').drag_to(row('Shopping'))
        ask.get_by_role('button', name='Make it a subcategory of Shopping').click()
        expect(page.locator('#move-cat-confirm')).to_be_enabled()
        page.locator('#move-cat-confirm').click()
        page.wait_for_load_state('networkidle')

        # Already under Shopping: dropping it there again can only mean a merge
        toggle = panel.get_by_role('button', name='Show subcategories of Shopping')
        if toggle.get_attribute('aria-expanded') != 'true':
            toggle.click()
        row('Tour').drag_to(row('Shopping'))
        expect(ask.get_by_role('button', name='Merge it into Shopping')).to_be_visible()
        expect(ask.get_by_role('button', name='Make it a subcategory')).to_have_count(0)
        page.keyboard.press('Escape')

        # A locked category takes nothing
        row('Own').drag_to(row('Me'))
        expect(ask).to_have_count(0)

    def test_merge_asks_the_name_and_can_be_brought_back(self) -> None:
        page = self.page
        errors: list[str] = []
        page.on('pageerror', lambda exc: errors.append(str(exc)))
        page.goto('/settings#categories')
        page.locator('[data-kind-button="personal"]').click()
        page.get_by_role('button', name='Actions for Mine', exact=True).click()
        page.get_by_role('button', name='Merge into').click()
        expect(page.locator('#merge-cat-confirm')).to_be_disabled()

        # Set through the real <select>: the searchable list sits on top of it
        page.locator('#merge-cat-target').evaluate(
            "(s) => { s.value = [...s.options].find((o) => o.text === 'Own').value; s.dispatchEvent(new Event('change', { bubbles: true })); }")
        expect(page.locator('#merge-cat-confirm')).to_be_enabled()
        expect(page.locator('#merge-cat-new-name')).to_have_value('Own')
        page.locator('#merge-cat-name-picks button', has_text='Mine').click()
        expect(page.locator('#merge-cat-new-name')).to_have_value('Mine')
        self.shot('merge')
        page.locator('#merge-cat-confirm').click()
        page.wait_for_load_state('networkidle')

        expect(page.get_by_role('button', name='Undo this merge')).to_be_visible()
        panel = page.locator('[data-kind-panel="personal"]')
        panel.locator('summary', has_text='Merged (1)').click()
        expect(panel.locator('[data-merged]')).to_contain_text('Mine is now in Mine')
        self.shot('merged')
        panel.get_by_role('button', name='Bring back').click()
        page.wait_for_load_state('networkidle')
        for name in ('Mine', 'Own'):
            expect(page.get_by_role('button', name=f'Actions for {name}', exact=True)).to_be_visible()
        self.assertEqual(errors, [])


if __name__ == '__main__':
    harness.start_app()
    try:
        result = unittest.TextTestRunner(verbosity=2).run(unittest.defaultTestLoader.loadTestsFromTestCase(CategoryMergeBrowserTest))
    finally:
        harness.stop_app()
    sys.exit(0 if result.wasSuccessful() else 1)
