"""Browser tests (Playwright for Python) for the expense forms.

Run from the project folder, after `npm run build`:

    python -I tests/Browser/expense_forms_test.py

They never touch MySQL or Supabase. A throwaway SQLite file is created in a temp folder,
migrated and seeded there (only after checking that artisan really points at it), and the
app is served from it with PHP's built-in server. Logging in uses a random user that exists
only in that file, so a server that was somehow on another database fails at login, before
anything is saved. Everything is deleted afterwards.
"""

import os
import re
import secrets
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import unittest
import urllib.request
from pathlib import Path

from playwright.sync_api import Page, expect, sync_playwright

ROOT = Path(__file__).resolve().parents[2]
EMAIL = f'browser-{secrets.token_hex(4)}@example.test'
PASSWORD = secrets.token_urlsafe(12)

state: dict = {}
ON_CLASS = re.compile(r'(^|\s)on(\s|$)')
OPEN_CLASS = re.compile(r'(^|\s)open(\s|$)')


def free_port() -> int:
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        return sock.getsockname()[1]


def artisan(env: dict, *args: str) -> str:
    result = subprocess.run(['php', 'artisan', *args], cwd=ROOT, env=env, capture_output=True, text=True, timeout=300)
    if result.returncode != 0:
        raise RuntimeError(f'artisan {" ".join(args)} failed:\n{result.stdout}\n{result.stderr}')
    return result.stdout


def start_app() -> None:
    if (ROOT / 'bootstrap/cache/config.php').exists():
        sys.exit('Config is cached (bootstrap/cache/config.php): it would ignore the throwaway database. Run php artisan config:clear first.')
    if not (ROOT / 'public/build/manifest.json').exists():
        sys.exit('Run npm run build first.')

    tmp = Path(tempfile.mkdtemp(prefix='lt-browser-'))
    database = tmp / 'browser.sqlite'
    database.touch()
    env = {
        **os.environ,
        'APP_ENV': 'local',
        'DB_CONNECTION': 'sqlite',
        'DB_DATABASE': str(database),
        'DB_URL': '',
        'DB_HOST': '',
        'SESSION_DRIVER': 'file',
        'CACHE_STORE': 'array',
        'QUEUE_CONNECTION': 'sync',
        'MAIL_MAILER': 'array',
        'ADMIN_NAME': 'Browser Test',
        'ADMIN_EMAIL': EMAIL,
        'ADMIN_PASSWORD': PASSWORD,
        'ADMIN_PHONE': '0000000000',
    }

    # Refuse to migrate anything that is not the throwaway file
    seen = artisan(env, 'tinker', '--execute', 'echo DB::connection()->getDriverName()."|".DB::connection()->getDatabaseName();').strip().splitlines()[-1]
    if seen != f'sqlite|{database}':
        sys.exit(f'Refusing to run: artisan points at {seen!r}, not the throwaway SQLite file.')

    artisan(env, 'migrate:fresh', '--seed', '--force', '--database=sqlite')
    artisan(env, 'tinker', '--execute',
            '$u = App\\Models\\User::where("email", "' + EMAIL + '")->first();'
            'App\\Models\\ExpenseCategory::firstOrCreate(["name" => "Snacks", "user_id" => null]);'
            '$st = App\\Models\\ExpenseCategory::firstOrCreate(["name" => "Stationery", "user_id" => $u->id]);'
            'App\\Models\\ExpenseCategory::firstOrCreate(["name" => "Pens", "user_id" => $u->id, "parent_id" => $st->id]);'
            'App\\Models\\ExpenseCategory::firstOrCreate(["name" => "Bills", "user_id" => $u->id]);'
            'App\\Models\\PersonalExpenseCategory::firstOrCreate(["name" => "Gifts", "user_id" => $u->id]);'
            # The question about my own part of a personal expense has its own test (my_money_test.py)
            'App\\Models\\UserSetting::setFor($u->id, "my_part", "off");')

    port = free_port()
    server = subprocess.Popen(
        ['php', '-S', f'127.0.0.1:{port}', str(ROOT / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
        cwd=ROOT / 'public', env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
    )
    base = f'http://127.0.0.1:{port}'
    for _ in range(100):
        try:
            urllib.request.urlopen(f'{base}/login', timeout=2)
            break
        except Exception:
            time.sleep(0.2)
    else:
        server.kill()
        sys.exit('The app did not start.')

    state.update(tmp=tmp, server=server, base=base, env=env)


def stop_app() -> None:
    if state.get('server'):
        state['server'].kill()
        state['server'].wait()
    if state.get('tmp'):
        shutil.rmtree(state['tmp'], ignore_errors=True)


def launch_browser(playwright):
    """Your installed Chrome, else a Chromium Playwright already downloaded; nothing is downloaded here."""
    try:
        return playwright.chromium.launch(channel='chrome')
    except Exception:
        pass
    store = Path(os.environ.get('LOCALAPPDATA', '')) / 'ms-playwright'
    for exe in sorted(store.glob('chromium-*/chrome-win*/chrome.exe'), reverse=True):
        return playwright.chromium.launch(executable_path=str(exe))
    return playwright.chromium.launch()


class ExpenseFormsBrowserTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        cls.playwright = sync_playwright().start()
        cls.browser = launch_browser(cls.playwright)
        cls.context = cls.browser.new_context(viewport={'width': 1280, 'height': 800}, base_url=state['base'])
        page = cls.context.new_page()
        page.goto('/login')
        page.fill('input[name="login"]', EMAIL)
        page.fill('input[name="password"]', PASSWORD)
        page.locator('form').filter(has=page.locator('input[name="password"]')).locator('button[type="submit"]').click()
        page.wait_for_load_state()
        if '/login' in page.url:
            raise RuntimeError('Login failed: the server is not using the throwaway database. Nothing was saved.')
        page.close()

    @classmethod
    def tearDownClass(cls) -> None:
        cls.context.close()
        cls.browser.close()
        cls.playwright.stop()

    def setUp(self) -> None:
        self.page: Page = self.context.new_page()
        self.page.set_default_timeout(8000)

    def tearDown(self) -> None:
        self.page.close()

    def category_button(self, page: Page):
        return page.locator('form[data-expense-form] .ss-btn[aria-label="Category"]')

    def category_value(self, page: Page):
        return self.category_button(page).locator('.ss-value')

    def open_add_expense(self) -> Page:
        self.page.goto('/finance/expenses/create')
        expect(self.page.locator('[data-xf="amount"]')).to_be_focused()
        return self.page

    def pop_box(self) -> dict:
        return self.page.evaluate("""() => {
            const pop = document.querySelector('.ss-pop').getBoundingClientRect();
            const btn = document.querySelector('form[data-expense-form] .ss-btn[aria-label="Category"]').getBoundingClientRect();
            return { popTop: pop.top, popBottom: pop.bottom, btnBottom: btn.bottom, viewport: window.innerHeight };
        }""")

    def assert_list_below_field(self) -> None:
        box = self.pop_box()
        self.assertGreaterEqual(box['popTop'], box['btnBottom'], f'list must open below the field: {box}')
        self.assertLessEqual(box['popBottom'], box['viewport'] + 1, f'list must fit on screen: {box}')

    def test_add_expense_starts_with_choose_a_category(self) -> None:
        page = self.open_add_expense()
        expect(self.category_value(page)).to_have_text('Choose a category')

    def test_enter_opens_the_category_list_and_enter_picks(self) -> None:
        page = self.open_add_expense()
        self.category_button(page).focus()
        page.keyboard.press('Enter')
        expect(page.locator('.ss-pop')).to_be_visible()
        expect(self.category_value(page)).to_have_text('Choose a category')
        page.keyboard.type('Snac')
        page.keyboard.press('Enter')
        expect(page.locator('.ss-pop')).to_have_count(0)
        expect(self.category_value(page)).to_have_text('Snacks')

    def test_category_list_always_opens_below_and_stays_below_while_typing(self) -> None:
        page = self.open_add_expense()
        page.set_viewport_size({'width': 1280, 'height': 620})
        for gap_below in (40, 400):
            page.keyboard.press('Escape')
            page.evaluate("""(gap) => {
                const btn = document.querySelector('form[data-expense-form] .ss-btn[aria-label="Category"]');
                window.scrollBy(0, btn.getBoundingClientRect().bottom - (window.innerHeight - gap));
            }""", gap_below)
            self.category_button(page).focus()
            page.keyboard.press('Enter')
            expect(page.locator('.ss-pop')).to_be_visible()
            self.assert_list_below_field()
            page.keyboard.type('s')
            self.assert_list_below_field()
            page.keyboard.press('Backspace')
            self.assert_list_below_field()

    def test_enter_goes_from_gst_to_description_to_category_and_back(self) -> None:
        for path in ('/finance/expenses/create', '/finance/personal-expenses/create'):
            with self.subTest(path):
                page = self.page
                page.goto(path)
                page.locator('[data-xf="amount"]').fill('100')
                page.keyboard.press('Alt+x')
                page.keyboard.type('18')
                page.keyboard.press('Enter')
                expect(page.locator('[data-xf="description"]')).to_be_focused()
                page.keyboard.press('Shift+Enter')
                expect(page.locator('[data-xf="gst"]')).to_be_focused()
                page.keyboard.press('Enter')
                page.keyboard.press('Enter')
                expect(self.category_button(page)).to_be_focused()

    def test_category_list_is_a_tree_that_can_be_closed(self) -> None:
        page = self.open_add_expense()
        self.category_button(page).click()
        pens = page.locator('.ss-opt', has_text='Pens')
        expect(pens).to_have_count(1)
        page.get_by_role('button', name='Close Stationery').click()
        expect(pens).to_have_count(0)
        expect(page.locator('.ss-pop')).to_have_count(1)

        # Closed ones are remembered, and typing still finds what is inside
        page.reload()
        self.category_button(page).click()
        expect(pens).to_have_count(0)
        page.keyboard.type('pens')
        expect(pens).to_have_count(1)
        page.locator('.ss-search').fill('')
        page.get_by_role('button', name='Open Stationery').click()
        expect(pens).to_have_count(1)
        page.get_by_role('button', name='Close all').click()
        expect(page.locator('.ss-opt.ss-sub')).to_have_count(0)
        page.get_by_role('button', name='Open all').click()
        expect(pens).to_have_count(1)

    def test_alt_x_turns_gst_on_and_off_and_alt_g_is_not_used(self) -> None:
        page = self.open_add_expense()
        chip = page.locator('[data-xf="gst-chip"]')
        page.keyboard.type('44')
        page.keyboard.press('Alt+g')
        expect(chip).not_to_have_class(ON_CLASS)
        page.keyboard.press('Alt+x')
        expect(chip).to_have_class(ON_CLASS)
        expect(page.locator('[data-xf="gst"]')).to_be_focused()
        page.keyboard.press('Alt+x')
        expect(page.locator('[data-xf="gst-row"]')).to_be_hidden()

    def pick_category(self, page: Page, name: str) -> None:
        self.category_button(page).focus()
        page.keyboard.press('Enter')
        page.keyboard.type(name)
        page.keyboard.press('Enter')

    def bottom_of(self, page: Page, selector: str) -> float:
        box = page.locator(selector).bounding_box()
        return box['y'] + box['height']

    def test_date_time_and_more_share_one_row(self) -> None:
        page = self.open_add_expense()
        bottoms = [self.bottom_of(page, sel) for sel in ('[data-xf="date"]', '[data-xf="time"]', '[data-row="more"]')]
        self.assertLess(max(bottoms) - min(bottoms), 2, f'date, time and More must end on one line: {bottoms}')
        amount, description = page.locator('[data-xf="amount"]').bounding_box(), page.locator('[data-xf="description"]').bounding_box()
        self.assertAlmostEqual(amount['y'], description['y'], delta=1, msg='Amount and Description line up')

    def test_phone_date_and_time_share_a_row_and_save_bar_sits_above_the_bottom_nav(self) -> None:
        page = self.page
        page.set_viewport_size({'width': 390, 'height': 844})
        page.goto('/finance/expenses/create')
        self.assertLess(abs(self.bottom_of(page, '[data-xf="date"]') - self.bottom_of(page, '[data-xf="time"]')), 2)
        save = page.locator('.xf-save').bounding_box()
        nav = page.locator('nav.fixed.bottom-0').bounding_box()
        self.assertLessEqual(save['y'] + save['height'], nav['y'] + 1, f'save bar {save} must sit above the bottom nav {nav}')

    def test_sub_strip_hidden_without_category_and_only_add_when_no_subcategories(self) -> None:
        page = self.open_add_expense()
        expect(page.locator('[data-xf="sub-wrap"]')).to_be_hidden()
        self.pick_category(page, 'Bills')
        expect(page.locator('[data-xf="sub-wrap"]')).to_be_visible()
        expect(page.locator('[data-xf="sub-chips"] .xf-kc')).to_have_count(1)
        expect(page.locator('[data-xf="sub-chips"] .xf-kc')).to_contain_text('Add subcategory')

    def test_clicking_none_picks_it_and_moves_on_without_flicker(self) -> None:
        page = self.open_add_expense()
        self.pick_category(page, 'Stationery')
        none = page.locator('[data-xf="sub-chips"] .xf-kc').first
        expect(none).to_contain_text('None')
        none.click()
        expect(page.locator('[data-xf="pay-chips"]')).to_be_focused()
        expect(page.locator('[data-xf="sub-chips"] .xf-kc kbd').first).to_be_hidden()
        expect(page.locator('[data-xf="pay-chips"] .xf-kc kbd').first).to_be_hidden()

    def test_alt_badges_show_only_while_alt_is_held(self) -> None:
        page = self.open_add_expense()
        badge = page.locator('[data-row="change"] kbd.xf-alt')
        expect(badge).to_be_hidden()
        page.keyboard.down('Alt')
        expect(badge).to_be_visible()
        page.keyboard.up('Alt')
        expect(badge).to_be_hidden()
        expect(page.locator('[data-xf="amount"]')).to_be_focused()

    def test_alt_r_opens_change_received(self) -> None:
        page = self.open_add_expense()
        page.keyboard.press('Alt+r')
        expect(page.locator('[data-row="change"]')).to_have_class(OPEN_CLASS)

    def test_add_expense_cancel_goes_back_to_expenses(self) -> None:
        page = self.open_add_expense()
        page.locator('a[data-xf="cancel"]').click()
        page.wait_for_url('**/finance/expenses')

    def test_personal_expense_add_and_edit_are_pages(self) -> None:
        page = self.page
        page.goto('/finance/personal-expenses')
        page.get_by_role('link', name='Add Personal Expense').click()
        page.wait_for_url('**/finance/personal-expenses/create')
        expect(page.locator('#personal-expense-modal')).to_have_count(0)
        expect(page.locator('[data-xf="amount"]')).to_be_focused()
        page.keyboard.type('321')
        page.fill('[data-xf="description"]', 'Browser gift')
        self.category_button(page).focus()
        page.keyboard.press('Enter')
        page.keyboard.type('Gifts')
        page.keyboard.press('Enter')
        page.keyboard.press('Control+Enter')
        page.wait_for_url('**/finance/personal-expenses')
        expect(page.get_by_text('Browser gift').first).to_be_visible()

        actions = page.locator('.xr-act [data-ra-btn]').first
        # A row menu closes when the page scrolls, so scroll to the button first and let that settle
        actions.scroll_into_view_if_needed()
        page.wait_for_timeout(200)
        actions.click()
        page.locator('.ra-menu:visible').get_by_role('menuitem', name='Edit').click()
        page.wait_for_url('**/edit')
        expect(page.locator('[data-xf="amount"]')).to_have_value('321.00')
        expect(page.locator('[data-xf="description"]')).to_have_value('Browser gift')
        page.locator('a[data-xf="cancel"]').click()
        page.wait_for_url('**/finance/personal-expenses/*')
        expect(page.get_by_role('link', name='Edit', exact=True)).to_be_visible()

    def test_bulk_add_has_cancel(self) -> None:
        self.page.goto('/finance/bulk-entry')
        expect(self.page.locator('a[data-bk="cancel"]')).to_have_text('Cancel')

    def test_bulk_add_blank_rows_follow_the_chosen_type_and_stay_five(self) -> None:
        page = self.page
        page.goto('/finance/bulk-entry')
        blank_types = """(type) => [...document.querySelectorAll('tbody[data-row]:not(.hidden)')]
            .filter((row) => !row.querySelector('[data-field=amount]').value && !row.querySelector('[data-field=description]').value)
            .map((row) => row.querySelector('[data-field=type]').value)"""
        first = 'tbody[data-row]:not(.hidden) >> nth=0'
        page.locator(f'{first} >> [data-field="description"]').fill('Browser tea kept as expense')
        page.locator('[data-new-type="personal"]').click()
        types = page.evaluate(blank_types)
        self.assertGreaterEqual(len(types), 5)
        self.assertEqual({'personal'}, set(types))
        self.assertEqual('expense', page.evaluate("document.querySelector('tbody[data-row]').querySelector('[data-field=type]').value"))

        page.locator('[data-view="income"]').click()
        types = page.evaluate(blank_types)
        self.assertEqual(5, len(types))
        self.assertEqual({'income'}, set(types))

        page.locator('[data-view="expense"]').click()
        types = page.evaluate(blank_types)
        self.assertEqual(5, len(types))
        self.assertEqual({'expense'}, set(types))

    def test_income_enter_moves_on_and_never_saves(self) -> None:
        page = self.page
        page.goto('/finance/income/create')
        expect(page.locator('[data-if="amount"]')).to_be_focused()
        page.keyboard.type('750')
        page.keyboard.press('Enter')
        expect(page.locator('[data-if="description"]')).to_be_focused()
        page.keyboard.type('Browser pocket money')
        page.keyboard.press('Enter')
        page.keyboard.press('Enter')
        page.keyboard.press('Enter')
        page.keyboard.press('Enter')
        self.assertIn('/finance/income/create', page.url, 'Enter must never save the income')

    def test_income_chips_rows_and_ctrl_enter_save(self) -> None:
        page = self.page
        page.goto('/finance/income/create')
        page.keyboard.type('640')
        page.locator('[data-if="pay-chips"]').focus()
        page.keyboard.press('2')
        second = page.locator('[data-if="pay-chips"] .xf-kc').nth(1)
        expect(second).to_have_class(re.compile(r'\bon\b'))
        expect(page.locator('[data-if="payment-method"]')).to_have_value(second.inner_text().split('\n')[-1].strip())
        page.locator('[data-if="tally-chips"]').focus()
        page.keyboard.press('2')
        expect(page.locator('[data-if="tally-mode"]')).to_have_value('tally_future')
        page.keyboard.press('Alt+k')
        expect(page.locator('[data-row="keep"]')).to_have_class(OPEN_CLASS)
        expect(page.locator('[data-if="keep-separate"]')).to_have_value('1')
        page.locator('[data-if="description"]').fill('Browser income chips')
        page.keyboard.press('Control+Enter')
        page.wait_for_url('**/finance/income')
        expect(page.get_by_text('Browser income chips').first).to_be_visible()

    def test_food_form_is_keyboard_first_with_chips_and_save_and_add_another(self) -> None:
        page = self.page
        page.goto('/food?add=1')
        form = page.locator('#food-log-form')
        expect(form).to_be_visible()
        expect(form).to_have_class(re.compile(r'(^|\s)xf(\s|$)'))
        name = form.locator('[data-i="name"]').first
        expect(name).to_be_focused()
        self.assertEqual(46, round(name.bounding_box()['height']), 'fields are 46px like the expense form')
        expect(form.locator('[data-ff="time"]')).to_have_value(re.compile(r'^\d{2}:\d{2}$'))

        name.fill('Browser dosa')
        name.press('Enter')
        expect(form.locator('[data-i="category"]').first.locator('xpath=preceding-sibling::button[1]')).to_be_focused()
        amount = form.locator('[data-i="amount"]').first
        amount.fill('60')
        amount.press('Enter')
        self.assertIn('add=1', page.url, 'Enter never saves')
        expect(page.get_by_text('No food entries yet.')).to_be_visible()

        page.keyboard.press('Alt+n')
        expect(form.locator('.xf-food-line:not(.xf-line-hd)')).to_have_count(2)
        form.locator('[data-i="name"]').nth(1).fill('Browser coffee')
        form.locator('[data-i="amount"]').nth(1).fill('25')
        expect(form.locator('[data-ff="totals"]')).to_contain_text('₹85.00')

        chips = form.locator('[data-ff="mode-chips"]')
        chips.focus()
        page.keyboard.press('3')
        expect(form.locator('[data-ff="link-wrap"]')).to_be_visible()
        expect(form.locator('[data-ff="mode"]')).to_have_value('sub_item')
        page.keyboard.press('1')
        expect(form.locator('[data-ff="link-wrap"]')).to_be_hidden()
        expect(form.locator('[data-ff="pay-wrap"]')).to_be_hidden()

        page.keyboard.press('Control+Shift+Enter')
        page.wait_for_url(re.compile(r'/food\?add=1$'))
        expect(page.get_by_text('Browser dosa').first).to_be_visible()
        expect(page.locator('#food-log-form')).to_be_visible()
        expect(page.locator('#food-log-form [data-i="name"]').first).to_have_value('')

        page.locator('#food-log-form [data-ff="cancel"]').click()
        expect(page.locator('#food-log-form')).to_be_hidden()
        page.locator('[data-food-open]').click()
        expect(page.locator('#food-log-form')).to_be_visible()

    def test_vehicles_list_page_and_keyboard_first_add_and_edit(self) -> None:
        page = self.page
        page.goto('/vehicles')
        page.locator('[data-vehicle-add]').click()
        page.wait_for_url('**/vehicles/create')
        form = page.locator('#vehicle-form')
        name = form.locator('[name="name"]')
        expect(name).to_be_focused()
        self.assertEqual(46, round(name.bounding_box()['height']))
        name.fill('Browser Swift')
        name.press('Enter')
        expect(form.locator('[data-pick-for="vehicle_type"]')).to_be_focused()
        page.keyboard.press('3')
        expect(form.locator('[name="vehicle_type"]')).to_have_value('car')
        page.keyboard.press('Enter')
        expect(form.locator('[name="make"]')).to_be_focused()
        form.locator('[name="make"]').fill('Maruti')
        form.locator('[name="make"]').press('Enter')
        self.assertIn('/vehicles/create', page.url, 'Enter never saves')
        form.locator('[data-switch="is_default"] .xf-row-h').click()
        expect(form.locator('[name="is_default"]')).to_have_value('1')
        page.keyboard.press('Control+Enter')
        page.wait_for_url(re.compile(r'/vehicles/\d+$'))
        expect(page.get_by_role('heading', name=re.compile('Browser Swift'))).to_be_visible()
        expect(page.locator('[data-vehicle-section="fuel"]')).to_be_visible()
        expect(page.locator('[data-vehicle-section="cycles"]')).to_be_visible()
        expect(page.locator('[data-vehicle-section="mileage"]')).to_be_visible()

        page.locator('[data-vehicle-edit]').click()
        page.wait_for_url(re.compile(r'/vehicles/\d+/edit$'))
        page.locator('#vehicle-form [data-xf-cancel]').click()
        page.wait_for_url(re.compile(r'/vehicles/\d+$'))
        page.goto('/vehicles')
        expect(page.locator('[data-vehicle-row]').filter(has_text='Browser Swift')).to_contain_text('Default')


if __name__ == '__main__':
    start_app()
    try:
        unittest.main(verbosity=2)
    finally:
        stop_app()
