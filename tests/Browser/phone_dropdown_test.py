"""Phone test for the searchable dropdowns: the list must stay open and still when the keyboard or the
address bar changes the size of the page. A list that opened and vanished again was reported as flicker.

Run: npm run build, then python -I tests/Browser/phone_dropdown_test.py
Same throwaway SQLite setup as expense_forms_test.py. Set SHOTS=<folder> to keep screenshots.
"""

import os
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402

from playwright.sync_api import expect  # noqa: E402

WIDTH, HEIGHT = 390, 780
KEYBOARD = 320
# Every time a list is added or removed, and every place it was drawn at
WATCH = """() => {
    window.popLog = []; window.popTops = [];
    new MutationObserver((records) => records.forEach((record) => {
        record.addedNodes.forEach((node) => node.classList?.contains('ss-pop') && window.popLog.push('open'));
        record.removedNodes.forEach((node) => node.classList?.contains('ss-pop') && window.popLog.push('close'));
    })).observe(document.body, { childList: true, subtree: true });
    const frame = () => {
        const pop = document.querySelector('.ss-pop');
        if (pop) { const button = document.querySelector('.ss-btn[aria-expanded="true"]'); window.popTops.push(Math.round(pop.getBoundingClientRect().top - button.getBoundingClientRect().bottom)); }
        requestAnimationFrame(frame);
    };
    frame();
}"""
PAGES = {
    '/finance/expenses/create': 'main [data-xf="category"]',
    '/finance/personal-expenses/create': 'main [data-xf="category"]',
    '/finance/recurring/normal/add': 'main select[name="category_id"]',
    '/finance/credits?type=credit&add=1': 'main form select.ss-native',
}


class PhoneDropdownTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        harness.artisan(harness.state['env'], 'tinker', '--execute', 'require "tests/Browser/phone_pages_seed.php";')
        cls.playwright = harness.sync_playwright().start()
        cls.browser = harness.launch_browser(cls.playwright)
        cls.context = cls.browser.new_context(
            viewport={'width': WIDTH, 'height': HEIGHT}, base_url=harness.state['base'], has_touch=True, is_mobile=True, device_scale_factor=2,
        )
        cls.page = cls.context.new_page()
        cls.page.set_default_timeout(8000)
        cls.errors: list[str] = []
        cls.page.on('pageerror', lambda error: cls.errors.append(str(error)))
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

    def tearDown(self) -> None:
        self.assertEqual([], self.errors)

    def size(self, height: int, width: int = WIDTH) -> None:
        self.page.set_viewport_size({'width': width, 'height': height})
        self.page.wait_for_timeout(250)

    def shot(self, name: str) -> None:
        if os.environ.get('SHOTS'):
            self.page.screenshot(path=os.path.join(os.environ['SHOTS'], name + '.png'))

    def open_list(self, path: str, field: str):
        page = self.page
        self.size(HEIGHT)
        page.goto(path)
        page.evaluate(WATCH)
        button = page.locator(field).first.locator('xpath=preceding-sibling::button[1]')
        button.scroll_into_view_if_needed()
        page.wait_for_timeout(150)
        button.tap()
        expect(page.locator('.ss-pop')).to_be_visible()
        page.wait_for_timeout(250)
        return button, page.locator('.ss-pop')

    def assert_below_and_inside(self, button, pop, height: int) -> None:
        at, box = button.bounding_box(), pop.bounding_box()
        self.assertGreaterEqual(box['y'], at['y'] + at['height'])
        self.assertLess(box['y'] - at['y'] - at['height'], 8)
        self.assertGreaterEqual(at['y'], 0)
        self.assertLessEqual(box['y'] + box['height'], height + 1)
        self.assertGreaterEqual(box['x'], 0)
        self.assertLessEqual(box['x'] + box['width'], WIDTH)

    def test_the_list_stays_open_while_the_keyboard_comes_and_goes(self) -> None:
        page = self.page
        for path, field in PAGES.items():
            with self.subTest(path):
                button, pop = self.open_list(path, field)
                # The keyboard must not jump up by itself
                self.assertFalse(page.evaluate('document.activeElement.matches(".ss-search")'))
                self.assert_below_and_inside(button, pop, HEIGHT)
                if pop.locator('.ss-search:not(.ss-hidden)').count() == 0:
                    continue
                pop.locator('.ss-search').tap()
                self.size(HEIGHT - KEYBOARD)
                expect(pop).to_be_visible()
                self.assert_below_and_inside(button, pop, HEIGHT - KEYBOARD)
                self.shot('phone-keyboard-' + path.strip('/').split('?')[0].replace('/', '-'))
                pop.locator('.ss-search').press_sequentially('b', delay=30)
                self.assert_below_and_inside(button, pop, HEIGHT - KEYBOARD)
                self.size(HEIGHT)
                expect(pop).to_be_visible()
                self.assertEqual(['open'], page.evaluate('window.popLog'))
                self.assertEqual(1, len(set(page.evaluate('window.popTops'))), 'the list never moves away from its field')

    def test_the_address_bar_and_scrolling_do_not_move_or_close_it(self) -> None:
        page = self.page
        button, pop = self.open_list('/finance/expenses/create', PAGES['/finance/expenses/create'])
        for height in (HEIGHT + 56, HEIGHT, HEIGHT + 56):
            self.size(height)
            expect(pop).to_be_visible()
        page.evaluate('window.scrollBy({ top: 40, behavior: "instant" })')
        page.wait_for_timeout(150)
        at, box = button.bounding_box(), pop.bounding_box()
        self.assertLess(abs(box['y'] - at['y'] - at['height'] - 4), 2)
        self.assertEqual(['open'], page.evaluate('window.popLog'))

    def test_a_tap_opens_a_branch_picks_and_closes(self) -> None:
        page = self.page
        button, pop = self.open_list('/finance/expenses/create', PAGES['/finance/expenses/create'])
        arrow = pop.locator('.ss-arrow').first
        before = pop.locator('.ss-opt').count()
        arrow.tap()
        self.assertNotEqual(before, pop.locator('.ss-opt').count())
        self.assert_below_and_inside(button, pop, HEIGHT)
        arrow.tap()
        self.assertEqual(before, pop.locator('.ss-opt').count())
        pop.locator('.ss-opt', has_text='Internet').first.tap()
        expect(pop).to_have_count(0)
        expect(button).to_contain_text('Internet')
        page.wait_for_timeout(300)
        self.assertEqual(['open', 'close'], page.evaluate('window.popLog'))
        button.tap()
        expect(pop).to_be_visible()
        page.locator('h1').first.tap()
        expect(pop).to_have_count(0)

    def test_turning_the_phone_keeps_the_list_below_its_field(self) -> None:
        button, pop = self.open_list('/finance/expenses/create', PAGES['/finance/expenses/create'])
        self.size(WIDTH, 740)
        expect(pop).to_be_visible()
        at, box = button.bounding_box(), pop.bounding_box()
        self.assertLess(abs(box['y'] - at['y'] - at['height'] - 4), 2)
        self.assertLess(abs(box['x'] - at['x']), 2)

    def test_an_actions_menu_stays_open_when_the_address_bar_moves(self) -> None:
        page = self.page
        self.size(HEIGHT)
        page.goto('/finance/expenses')
        button = page.locator('main [data-ra-btn]:visible').first
        button.scroll_into_view_if_needed()
        page.wait_for_timeout(200)
        button.tap()
        expect(page.locator('.ra-menu:visible')).to_have_count(1)
        self.size(HEIGHT + 56)
        expect(page.locator('.ra-menu:visible')).to_have_count(1)
        box = page.locator('.ra-menu:visible').bounding_box()
        self.assertLessEqual(box['y'] + box['height'], HEIGHT + 57)


if __name__ == '__main__':
    harness.start_app()
    try:
        passed = unittest.main(argv=sys.argv[:1], exit=False, verbosity=2).result.wasSuccessful()
    finally:
        harness.stop_app()
    sys.exit(0 if passed else 1)
