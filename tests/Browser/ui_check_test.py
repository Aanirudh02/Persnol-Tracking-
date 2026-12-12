"""Full UI check (Playwright for Python): every page in the sidebar and the phone bottom nav, plus the
Add forms, at desktop (1280x800) and phone (390x844).

Run from the project folder, after `npm run build`:

    python -I tests/Browser/ui_check_test.py

Uses the same throwaway SQLite database as expense_forms_test.py (never MySQL or Supabase).
Screenshots and a results.json go to the folder in UI_SHOTS (default: a temp folder, printed).

For each page: no console errors and no 5xx; nothing overflows sideways; on phone no button sits
under the bottom nav; dropdowns open below their field. On the Add forms also: the save bar is
visible, accent colour and spacing match the expense form, Cancel leaves, Enter never saves,
Ctrl+Enter on an empty form shows messages under the fields, and Ctrl+Enter saves a filled form.
"""

import json
import os
import re
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402
from playwright.sync_api import Page, sync_playwright  # noqa: E402

SHOTS = Path(os.environ.get('UI_SHOTS') or tempfile.mkdtemp(prefix='lt-ui-'))
VIEWPORTS = {'desktop': {'width': 1280, 'height': 800}, 'phone': {'width': 390, 'height': 844}}

# Add forms: url, form selector, how to fill it so Ctrl+Enter can save, where saving lands
ADD_FORMS = [
    ('/finance/expenses/create', '#expense-form', 'expense', '/finance/expenses'),
    ('/finance/personal-expenses/create', 'form[data-expense-form]', 'personal', '/finance/personal-expenses'),
    ('/finance/income/create', 'form[data-income-form]', 'income', '/finance/income'),
    ('/food?add=1', '#food-log-form', 'food', '/food'),
    ('/vehicles/create', '#vehicle-form', 'vehicle', '/vehicles/'),
]

results: dict = {}


def note(page_key: str, viewport: str, issue: str | None = None) -> None:
    entry = results.setdefault(page_key, {'desktop': [], 'phone': [], 'checked': {'desktop': False, 'phone': False}})
    entry['checked'][viewport] = True
    if issue:
        entry[viewport].append(issue)


class UiCheck:
    viewport = 'desktop'

    @classmethod
    def setUpClass(cls) -> None:
        cls.playwright = sync_playwright().start()
        cls.browser = harness.launch_browser(cls.playwright)
        cls.context = cls.browser.new_context(viewport=VIEWPORTS[cls.viewport], base_url=harness.state['base'], is_mobile=cls.viewport == 'phone', has_touch=cls.viewport == 'phone')
        page = cls.context.new_page()
        page.goto('/login')
        page.fill('input[name="login"]', harness.EMAIL)
        page.fill('input[name="password"]', harness.PASSWORD)
        page.locator('form').filter(has=page.locator('input[name="password"]')).locator('button[type="submit"]').click()
        page.wait_for_load_state()
        if '/login' in page.url:
            raise RuntimeError('Login failed: the server is not using the throwaway database.')
        page.close()

    @classmethod
    def tearDownClass(cls) -> None:
        cls.context.close()
        cls.browser.close()
        cls.playwright.stop()

    # ---------- helpers ----------
    def open(self, path: str) -> tuple[Page, list[str]]:
        page = self.context.new_page()
        page.set_default_timeout(8000)
        errors: list[str] = []
        page.on('console', lambda msg: errors.append(f'console: {msg.text[:160]}') if msg.type == 'error' else None)
        page.on('pageerror', lambda exc: errors.append(f'js error: {str(exc)[:160]}'))
        page.on('response', lambda res: errors.append(f'HTTP {res.status} {res.url[:120]}') if res.status >= 500 else None)
        response = page.goto(path)
        page.wait_for_load_state('networkidle')
        if response and response.status >= 400:
            errors.append(f'page answered HTTP {response.status}')
        return page, errors

    def nav_paths(self) -> list[str]:
        page, _ = self.open('/dashboard')
        selector = '[data-sidebar-nav] a[href]' if self.viewport == 'desktop' else 'body > nav.fixed a[href], nav.fixed.bottom-0 a[href]'
        hrefs = page.eval_on_selector_all(selector, 'links => links.map((a) => a.getAttribute("href"))')
        page.close()
        paths = []
        for href in hrefs:
            path = re.sub(r'^https?://[^/]+', '', href or '')
            if path.startswith('/') and path not in paths and 'logout' not in path:
                paths.append(path)
        return paths

    def common_checks(self, page: Page, key: str, errors: list[str]) -> None:
        for error in dict.fromkeys(errors):
            note(key, self.viewport, error)

        overflow = page.evaluate('() => document.documentElement.scrollWidth - window.innerWidth')
        if overflow > 1:
            wide = page.evaluate("""() => [...document.querySelectorAll('body *')]
                .filter((el) => { const r = el.getBoundingClientRect(); return r.width && r.right > window.innerWidth + 1 && getComputedStyle(el).position !== 'fixed'; })
                .filter((el) => !el.closest('.overflow-x-auto, .overflow-auto, .overflow-x-scroll'))
                .slice(0, 3).map((el) => el.tagName.toLowerCase() + (el.className && typeof el.className === 'string' ? '.' + el.className.trim().split(/\\s+/).slice(0, 3).join('.') : ''))""")
            note(key, self.viewport, f'overflows sideways by {overflow}px ({", ".join(wide)})')

        if self.viewport == 'phone':
            covered = page.evaluate("""async () => {
                const nav = document.querySelector('nav.fixed.bottom-0');
                if (!nav) return [];
                window.scrollTo(0, document.documentElement.scrollHeight);
                await new Promise((r) => setTimeout(r, 150));
                const navTop = nav.getBoundingClientRect().top;
                return [...document.querySelectorAll('main button, main a[href], main input:not([type=hidden]), main select, main textarea, .xf-save button, .xf-save a')]
                    .filter((el) => { const r = el.getBoundingClientRect(); const s = getComputedStyle(el);
                        return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && !el.closest('.hidden, [hidden], .fixed:not(.xf-save)')
                            && r.bottom > navTop + 1 && r.top < window.innerHeight; })
                    .filter((el) => { const r = el.getBoundingClientRect(); const hit = document.elementFromPoint(r.left + r.width / 2, Math.min(r.top + r.height / 2, window.innerHeight - 1)); return hit && nav.contains(hit); })
                    .slice(0, 3).map((el) => (el.innerText || el.getAttribute('aria-label') || el.name || el.tagName).trim().slice(0, 30));
            }""")
            if covered:
                note(key, self.viewport, f'under the bottom nav: {covered}')
            page.evaluate('() => window.scrollTo(0, 0)')

        # Dropdowns open below their field
        buttons = page.locator('main .ss-btn:visible, form .ss-btn:visible')
        if buttons.count():
            button = buttons.first
            button.scroll_into_view_if_needed()
            button.click()
            page.wait_for_timeout(150)
            pop = page.locator('.ss-pop')
            if pop.count():
                spot = page.evaluate("""() => { const b = document.querySelector('.ss-btn[aria-expanded="true"]') || document.activeElement; const p = document.querySelector('.ss-pop');
                    return { btn: b.getBoundingClientRect().bottom, pop: p.getBoundingClientRect().top }; }""")
                if spot['pop'] < spot['btn'] - 2:
                    note(key, self.viewport, f'dropdown opens above its field ({spot})')
            page.keyboard.press('Escape')

        note(key, self.viewport)

    def shot(self, page: Page, key: str) -> None:
        name = re.sub(r'[^a-z0-9]+', '-', key.lower()).strip('-') or 'home'
        page.screenshot(path=str(SHOTS / f'{self.viewport}-{name}.png'), full_page=True)

    # ---------- the checks ----------
    def test_every_nav_page(self) -> None:
        for path in self.nav_paths():
            with self.subTest(path=path):
                page, errors = self.open(path)
                self.common_checks(page, path, errors)
                self.shot(page, path)
                page.close()

    def test_add_forms(self) -> None:
        reference = self.xf_style('/finance/expenses/create', '#expense-form')
        for url, form, kind, lands in ADD_FORMS:
            with self.subTest(url=url):
                page, errors = self.open(url)
                key = url
                self.common_checks(page, key, errors)
                self.shot(page, key)

                save = page.locator(f'{form} .xf-save')
                if not save.count() or not save.first.is_visible():
                    note(key, self.viewport, 'save bar not visible')
                else:
                    box = save.first.bounding_box()
                    if box['y'] + box['height'] > VIEWPORTS[self.viewport]['height'] + 1:
                        note(key, self.viewport, 'save bar is below the screen')

                style = page.evaluate(STYLE_JS, form)
                for prop, value in reference.items():
                    if style.get(prop) != value:
                        note(key, self.viewport, f'{prop} is {style.get(prop)!r}, expense form has {value!r}')
                page.close()

                self.keyboard_walk(url, form, kind, lands)
                self.cancel_leaves(url, form)

    def xf_style(self, url: str, form: str) -> dict:
        page, _ = self.open(url)
        style = page.evaluate(STYLE_JS, form)
        page.close()
        return style

    def keyboard_walk(self, url: str, form: str, kind: str, lands: str) -> None:
        page, _ = self.open(url)
        first = page.locator(f'{form} input:visible:not([type=hidden]):not([type=checkbox]), {form} textarea:visible').first
        first.focus()
        for _ in range(4):
            page.keyboard.press('Enter')
            page.wait_for_timeout(80)
        if url.split('?')[0] not in page.url:
            note(url, self.viewport, f'Enter saved or left the page ({page.url})')
            page.close()
            return

        page.goto(url)
        page.wait_for_load_state('networkidle')
        page.locator(f'{form} input:visible:not([type=hidden]):not([type=checkbox])').first.focus()
        page.keyboard.press('Control+Enter')
        page.wait_for_timeout(250)
        messages = page.evaluate("""(form) => [...document.querySelectorAll(form + ' .fe-msg')].filter((m) => m.offsetParent).map((m) => {
            const field = m.previousElementSibling; const box = m.getBoundingClientRect(); const above = field ? field.getBoundingClientRect() : null;
            return { text: m.textContent, under: !above || (box.top >= above.bottom - 2 && box.top - above.bottom < 40) }; })""", form)
        if url.split('?')[0] not in page.url:
            note(url, self.viewport, 'Ctrl+Enter on an empty form was sent')
        elif not messages:
            note(url, self.viewport, 'Ctrl+Enter on an empty form showed no field message')
        elif not all(m['under'] for m in messages):
            note(url, self.viewport, f'a message is not under its field: {messages}')

        FILL[kind](page, form)
        page.keyboard.press('Control+Enter')
        try:
            page.wait_for_url(lambda u: lands in u and 'create' not in u and 'add=1' not in u, timeout=6000)
        except Exception:
            note(url, self.viewport, f'Ctrl+Enter did not save a filled form (still at {page.url})')
        page.close()

    def cancel_leaves(self, url: str, form: str) -> None:
        page, _ = self.open(url)
        cancel = page.locator(f'{form} .xf-save a, {form} .xf-save button').filter(has_text=re.compile(r'^\s*Cancel\s*$'))
        if not cancel.count():
            note(url, self.viewport, 'no Cancel in the save bar')
        else:
            cancel.first.click()
            page.wait_for_timeout(400)
            still = url.split('?')[0] in page.url and page.locator(form).is_visible()
            if still:
                note(url, self.viewport, 'Cancel did not leave the form')
        page.close()


STYLE_JS = """(form) => {
    const f = document.querySelector(form); if (!f) return {};
    const pri = f.querySelector('.xf-save .xf-btn.pri, .xf-save .pri');
    const sec = f.querySelector('.xf-sec');
    const field = f.querySelector('.xf-sec input:not([type=hidden]):not([type=checkbox])');
    return {
        accent: pri ? getComputedStyle(pri).backgroundColor : null,
        'section padding': sec ? getComputedStyle(sec).padding : null,
        'field height': field ? Math.round(field.getBoundingClientRect().height) + 'px' : null,
    };
}"""


def pick_first(page: Page, form: str, selector: str) -> None:
    page.evaluate("""([form, selector]) => { const s = document.querySelector(form + ' ' + selector); if (!s) return;
        s.value = [...s.options].find((o) => o.value)?.value || ''; s.dispatchEvent(new Event('change', { bubbles: true })); }""", [form, selector])


def fill_expense(page: Page, form: str) -> None:
    page.locator(f'{form} [data-xf="amount"]').fill('12')
    page.locator(f'{form} [data-xf="description"]').fill('UI check tea')
    pick_first(page, form, '[data-xf="category"]')
    page.locator(f'{form} [data-xf="description"]').focus()


def fill_income(page: Page, form: str) -> None:
    page.locator(f'{form} [data-if="amount"]').fill('50')
    pick_first(page, form, 'select[name="source"]')
    page.locator(f'{form} [data-if="amount"]').focus()


def fill_food(page: Page, form: str) -> None:
    page.locator(f'{form} [name="items[0][item_name]"]').fill('UI check dosa')
    page.locator(f'{form} [name="items[0][amount]"]').fill('40')
    page.locator(f'{form} [name="items[0][item_name]"]').focus()


def fill_vehicle(page: Page, form: str) -> None:
    page.locator(f'{form} [name="name"]').fill('UI check bike')
    page.locator(f'{form} [name="name"]').focus()


FILL = {'expense': fill_expense, 'personal': fill_expense, 'income': fill_income, 'food': fill_food, 'vehicle': fill_vehicle}


class DesktopUiCheck(UiCheck, unittest.TestCase):
    viewport = 'desktop'


class PhoneUiCheck(UiCheck, unittest.TestCase):
    viewport = 'phone'


if __name__ == '__main__':
    harness.start_app()
    try:
        program = unittest.main(exit=False, verbosity=1)
    finally:
        harness.stop_app()
    (SHOTS / 'results.json').write_text(json.dumps(results, indent=1), encoding='utf-8')
    print(f'\nScreenshots and results.json: {SHOTS}')
    bad = {k: v for k, v in results.items() if v['desktop'] or v['phone']}
    for key, value in results.items():
        print(f"{key:45} desktop {'OK' if not value['desktop'] else 'ISSUES'}  phone {'OK' if not value['phone'] else 'ISSUES'}")
        for viewport in ('desktop', 'phone'):
            for issue in value[viewport]:
                print(f'    [{viewport}] {issue}')
    sys.exit(1 if bad or not program.result.wasSuccessful() else 0)
