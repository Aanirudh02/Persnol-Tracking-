"""Going from page to page is calm: no half-finished page, no jumping menu, nothing that moves after it is shown,
and a page that opens itself again (Search, a tab, Save) stays where it was.

Run: npm run build, then python -I tests/Browser/page_switch_test.py
"""

import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402

WATCH = """window.moved = []; new PerformanceObserver((list) => list.getEntries().forEach((entry) => moved.push(entry.value))).observe({ type: 'layout-shift', buffered: true });"""
MENU_TOP = """(href) => Math.round([...document.querySelectorAll('[data-sidebar-nav] a')].find((link) => link.getAttribute('href') === href).getBoundingClientRect().top)"""
# The first picture of the page comes after its scripts changed it
PAINTED_LATE = """() => performance.getEntriesByName('first-contentful-paint')[0].startTime - performance.getEntriesByType('navigation')[0].domContentLoadedEventStart"""


class PageSwitchTest(unittest.TestCase):
    size = {'width': 1371, 'height': 650}
    is_phone = False

    @classmethod
    def setUpClass(cls) -> None:
        harness.artisan(harness.state['env'], 'tinker', '--execute', 'if (! App\\Models\\Expense::query()->exists()) { require "tests/Browser/phone_pages_seed.php"; }')
        cls.playwright = harness.sync_playwright().start()
        try:
            # With a scrollbar that takes room, like on a computer
            cls.browser = cls.playwright.chromium.launch(channel='chrome', ignore_default_args=['--hide-scrollbars'])
        except Exception:
            cls.browser = harness.launch_browser(cls.playwright)
        cls.context = cls.browser.new_context(viewport=cls.size, base_url=harness.state['base'], is_mobile=cls.is_phone, has_touch=cls.is_phone)
        cls.page = cls.context.new_page()
        cls.page.goto('/login')
        cls.page.fill('input[name="login"]', harness.EMAIL)
        cls.page.fill('input[name="password"]', harness.PASSWORD)
        cls.page.locator('form').filter(has=cls.page.locator('input[name="password"]')).locator('button[type="submit"]').click()
        cls.page.wait_for_url('**/dashboard')
        cls.context.add_init_script(WATCH)

    @classmethod
    def tearDownClass(cls) -> None:
        cls.context.close()
        cls.browser.close()
        cls.playwright.stop()

    def shown_at_once(self, path: str) -> None:
        self.page.wait_for_load_state('load')
        self.page.wait_for_function("performance.getEntriesByName('first-contentful-paint').length")
        self.page.wait_for_timeout(300)
        self.assertGreaterEqual(self.page.evaluate(PAINTED_LATE), 0, f'{path} was shown half-finished')
        self.assertLess(sum(self.page.evaluate('moved')), 0.002, f'{path} moved after it was shown')

    def keeps_its_place(self, act, top: int = 260) -> None:
        self.page.evaluate('(top) => window.scrollTo(0, top)', top)
        before = self.page.evaluate('scrollY')
        self.assertGreater(before, 50)
        with self.page.expect_navigation():
            act()
        self.page.wait_for_load_state('load')
        room = self.page.evaluate('document.documentElement.scrollHeight - innerHeight')
        self.assertLess(abs(self.page.evaluate('scrollY') - min(before, room)), 2)

    def test_pages_are_shown_complete_and_do_not_move(self) -> None:
        for path in ('/finance/expenses', '/finance', '/finance/income/create', '/food?add=1', '/settings#choices', '/settings/permissions', '/finance/bulk-entry', '/scooter/plan', '/notes', '/analytics'):
            with self.subTest(path):
                self.page.goto('about:blank')
                self.page.goto(path)
                self.shown_at_once(path)

    def test_searching_and_saving_keep_the_place(self) -> None:
        page = self.page
        page.goto('/finance/expenses')
        self.keeps_its_place(lambda: page.locator('.flt button[type="submit"]').dispatch_event('click'))
        self.keeps_its_place(lambda: page.locator('.flt [name="period"]').select_option('year'))
        self.keeps_its_place(lambda: page.locator('.ct-tab').last.dispatch_event('click'))
        # The menu opens the page at its start
        if not self.is_phone:
            page.evaluate('window.scrollTo(0, 260)')
            page.locator('[data-sidebar-nav] a[href$="/finance/expenses"]').click()
            page.wait_for_load_state('load')
            self.assertEqual(0, page.evaluate('scrollY'))
        page.goto('/settings#choices')
        self.keeps_its_place(lambda: page.locator('#limits-form button[type="submit"]').dispatch_event('click'))


class PhonePageSwitchTest(PageSwitchTest):
    size = {'width': 390, 'height': 844}
    is_phone = True


class MenuTest(PageSwitchTest):
    test_pages_are_shown_complete_and_do_not_move = None
    test_searching_and_saving_keep_the_place = None

    def test_the_menu_stays_where_it_was(self) -> None:
        page = self.page
        page.goto('/dashboard')
        links = page.eval_on_selector_all('[data-sidebar-nav] a[href]', 'links => [...new Set(links.map((link) => link.getAttribute("href")))]')
        self.assertGreater(len(links), 25)
        for href in links[4::5]:
            with self.subTest(href):
                link = page.locator(f'[data-sidebar-nav] a[href="{href}"]').first
                link.evaluate('(link) => link.scrollIntoView({ block: "center" })')
                before = page.evaluate(MENU_TOP, href)
                link.click()
                page.wait_for_load_state('load')
                self.assertLess(abs(page.evaluate(MENU_TOP, href) - before), 3)

    def test_the_list_in_settings_stays_where_it_was(self) -> None:
        page = self.page
        page.goto('/settings#categories')
        for tab in ('choices', 'tools', 'income', 'profile', 'lists'):
            with self.subTest(tab):
                page.evaluate('window.scrollTo(0, 400)')
                link = page.locator(f'[data-settings-nav] [data-tab="{tab}"]')
                link.scroll_into_view_if_needed()
                before = link.bounding_box()['y']
                link.click()
                page.wait_for_timeout(100)
                self.assertLess(abs(link.bounding_box()['y'] - before), 3)
                # The section starts at the top, not somewhere in its middle
                self.assertGreater(page.locator(f'[data-tab-panel="{tab}"]').bounding_box()['y'], 50)


if __name__ == '__main__':
    harness.start_app()
    try:
        result = unittest.main(exit=False, verbosity=2).result
    finally:
        harness.stop_app()
    sys.exit(0 if result.wasSuccessful() else 1)
