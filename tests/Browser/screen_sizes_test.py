"""Laptop and desktop check: every sidebar page and Add form fits at 100% zoom from 1024 to 2560 px wide, and the
base font follows the width. Browser zoom is the same as another page width, so 75% to 125% is covered too.

Run: npm run build, then python -I tests/Browser/screen_sizes_test.py
Screenshots: add --shots <folder> (and --before for the old 17px base font).
"""

import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402
from phone_pages_test import OVERFLOW  # noqa: E402

SIZES = [(1024, 768), (1280, 720), (1366, 768), (1371, 600), (1440, 900), (1536, 864), (1920, 1080), (2560, 1440)]
# Just below and above each step, and 1371 px at 75%, 90%, 110% and 125% zoom
EDGES = [(1023, 768), (1439, 800), (1919, 1000), (1828, 800), (1523, 667), (1246, 545), (1097, 480)]
FORMS = [
    '/finance/expenses/create', '/finance/personal-expenses/create', '/finance/income/create', '/finance/recurring/normal/add',
    '/finance/credits?type=credit&add=1', '/finance/bulk-entry', '/food?add=1', '/finance/friends/1', '/finance/recurring/items/1',
    '/reports', '/reports/make?period=all', '/reports/pdf?period=all&put[]=income&put[]=expenses&put[]=personal&put[]=limits&show[]=charts&show[]=tallies&show[]=list', '/calendar', '/finance/limits', '/notes', '/notes/create', '/todos', '/todos/create', '/activities/create', '/scooter/create', '/finance/family?tab=moves', '/finance/family?tab=who', '/finance/family/members/2', '/settings/permissions',
]
SHOTS = {
    'dashboard': '/dashboard', 'expenses': '/finance/expenses', 'add-expense': '/finance/expenses/create', 'recurring': '/finance/recurring',
    'coming-up': '/finance/coming-up', 'history': '/finance/recurring/items/1', 'friends': '/finance/friends', 'credits': '/finance/credits?type=credit',
    'income': '/finance/income', 'register': '/finance/daily-balances', 'settings': '/settings', 'hub': '/finance', 'limits': '/finance/limits', 'add-recurring': '/finance/recurring/normal/add',
}


class ScreenSizesTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        harness.artisan(harness.state['env'], 'tinker', '--execute', 'require "tests/Browser/phone_pages_seed.php";')
        cls.playwright = harness.sync_playwright().start()
        cls.browser = harness.launch_browser(cls.playwright)
        cls.context = cls.browser.new_context(viewport={'width': 1366, 'height': 768}, base_url=harness.state['base'])
        cls.page = cls.context.new_page()
        cls.errors = []
        cls.page.on('pageerror', lambda error: cls.errors.append(str(error)))
        cls.page.goto('/login')
        cls.page.fill('input[name="login"]', harness.EMAIL)
        cls.page.fill('input[name="password"]', harness.PASSWORD)
        cls.page.locator('form').filter(has=cls.page.locator('input[name="password"]')).locator('button[type="submit"]').click()
        cls.page.wait_for_url('**/dashboard')
        cls.links = cls.page.eval_on_selector_all('aside a[href]', 'links => [...new Set(links.map((link) => link.getAttribute("href")))]')

    @classmethod
    def tearDownClass(cls) -> None:
        cls.context.close()
        cls.browser.close()
        cls.playwright.stop()

    def test_the_base_font_follows_the_width(self) -> None:
        self.page.goto('/finance/recurring')
        for width, font in ((360, 17), (1023, 17), (1024, 14), (1439, 14), (1440, 15), (1919, 15), (1920, 16), (2560, 16)):
            self.page.set_viewport_size({'width': width, 'height': 800})
            self.assertEqual(f'{font}px', self.page.evaluate('getComputedStyle(document.documentElement).fontSize'), width)
        self.page.emulate_media(media='print')
        self.assertEqual('17px', self.page.evaluate('getComputedStyle(document.documentElement).fontSize'))
        self.page.emulate_media(media='screen')

    def test_every_page_fits(self) -> None:
        self.assertGreater(len(self.links), 25)
        for path in [*self.links, *FORMS]:
            response = self.page.goto(path)
            self.assertLess(response.status, 400, path)
            for width, height in SIZES + EDGES:
                with self.subTest(path, width=width):
                    self.page.set_viewport_size({'width': width, 'height': height})
                    wide = self.page.evaluate(OVERFLOW)
                    for _ in range(50):
                        if not wide:
                            break
                        # Charts follow the new width a moment later; a page that stays too wide still fails
                        self.page.wait_for_timeout(200)
                        wide = self.page.evaluate(OVERFLOW)
                    self.assertEqual([], wide)
        self.assertEqual([], self.errors)

    def test_menus_and_lists_open_beside_their_button(self) -> None:
        for width, height in SIZES:
            with self.subTest(width=width):
                self.page.set_viewport_size({'width': width, 'height': height})
                self.page.goto('/finance/recurring')
                button = self.page.locator('.rc [data-ra-btn]').first
                button.scroll_into_view_if_needed()
                button.click()
                menu = self.page.locator('.ra-menu:visible').bounding_box()
                at = button.bounding_box()
                self.assertLess(abs(menu['x'] + menu['width'] - at['x'] - at['width']), 2)
                self.assertLessEqual(menu['y'] + menu['height'], height)
                self.page.keyboard.press('Escape')

                self.page.goto('/finance/expenses/create')
                field = self.page.locator('[data-xf="category"]').locator('xpath=preceding-sibling::button[1]')
                field.click()
                popup = self.page.locator('.ss-pop').bounding_box()
                at = field.bounding_box()
                self.assertLess(abs(popup['x'] - at['x']), 2)
                self.assertGreaterEqual(popup['y'], at['y'] + at['height'] - 1)
                self.page.keyboard.press('Escape')

    def test_the_expense_form_keeps_its_lines(self) -> None:
        for path in ('/finance/expenses/create', '/finance/personal-expenses/create'):
            self.page.goto(path)
            for width, height in SIZES[1:]:
                with self.subTest(path, width=width):
                    self.page.set_viewport_size({'width': width, 'height': height})
                    tops = self.page.eval_on_selector_all('[data-xf="pay-chips"] > *', 'chips => [...new Set(chips.filter((chip) => chip.offsetParent).map((chip) => chip.offsetTop))]')
                    self.assertEqual(1, len(tops), 'payment chips on one line')
                    cut = self.page.eval_on_selector_all('.xf-row-h b', 'titles => titles.filter((title) => title.scrollWidth > title.clientWidth).map((title) => title.textContent)')
                    self.assertEqual([], cut)


def take_shots(folder: Path, before: bool) -> None:
    ScreenSizesTest.setUpClass()
    page = ScreenSizesTest.page
    folder.mkdir(parents=True, exist_ok=True)
    for name, path in SHOTS.items():
        page.goto(path)
        if before:
            page.add_style_tag(content='html{font-size:17px !important} :root{--text-xs:.8125rem !important;--text-sm:.9375rem !important} .app-content{max-width:80rem !important}')
        for width, height in SIZES:
            page.set_viewport_size({'width': width, 'height': height})
            page.wait_for_timeout(80)
            page.screenshot(path=str(folder / f'{name}-{width}{"-before" if before else ""}.png'))
    ScreenSizesTest.tearDownClass()


if __name__ == '__main__':
    shots = Path(sys.argv[sys.argv.index('--shots') + 1]) if '--shots' in sys.argv else None
    harness.start_app()
    try:
        if shots:
            take_shots(shots, '--before' in sys.argv)
            passed = True
        else:
            passed = unittest.main(argv=sys.argv[:1], exit=False, verbosity=2).result.wasSuccessful()
    finally:
        harness.stop_app()
    sys.exit(0 if passed else 1)
