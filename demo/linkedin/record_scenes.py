"""
Records the 'clip' scenes of scenes.json from the RUNNING demo app (run_demo_app.py), with Playwright and your
installed Chrome. These are real pages of the app, on the fictional demo data; nothing on them is drawn or changed.
A small dot is shown where the mouse is, because recordings have no cursor.

    python demo/linkedin/run_demo_app.py            # in one terminal (demo database)
    python demo/linkedin/record_scenes.py           # in another; all scenes
    python demo/linkedin/record_scenes.py 04-add-expense 07-cash-register   # only these

Writes clips/<id>.mp4 (1920x1080, from Chrome's own screencast, from the moment the first page is shown). Scene 04 really saves one expense
("Team lunch") in the demo database, as the video shows.
"""

import base64
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import time
from datetime import date, timedelta
from pathlib import Path

from playwright.sync_api import Page, sync_playwright

HERE = Path(__file__).resolve().parent
BASE = 'http://127.0.0.1:8765'
EMAIL, PASSWORD = 'arjun.demo@example.com', 'expensehub-demo-only'
SIZE = {'width': 1600, 'height': 900}

CURSOR = """
window.addEventListener('DOMContentLoaded', () => {
  const dot = document.createElement('div');
  dot.style.cssText = 'position:fixed;z-index:2147483647;width:22px;height:22px;margin:-11px 0 0 -11px;border-radius:50%;'
    + 'background:rgba(79,70,229,.35);border:2px solid rgba(79,70,229,.9);pointer-events:none;left:-50px;top:-50px;'
    + 'transition:transform .12s ease';
  document.body.appendChild(dot);
  addEventListener('mousemove', e => { dot.style.left = e.clientX + 'px'; dot.style.top = e.clientY + 'px'; }, true);
  addEventListener('mousedown', () => { dot.style.transform = 'scale(.7)'; }, true);
  addEventListener('mouseup', () => { dot.style.transform = 'scale(1)'; }, true);
});
"""


class Director:
    """Slow, readable moves: glide the mouse, scroll in small steps, hold."""

    def __init__(self, page: Page, started: float):
        self.page = page
        self.started = started
        self.first_ready: float | None = None
        self.x, self.y = 800, 450

    def open(self, path: str) -> None:
        self.page.goto(BASE + path)
        self.page.wait_for_load_state('networkidle')
        if self.first_ready is None:
            # Recording starts once the first page is shown, so no loading is filmed
            self.page.mouse.move(self.x, self.y)
            self.first_ready = time.monotonic() - self.started
            self.on_ready()

    def on_ready(self) -> None:
        pass

    def hold(self, seconds: float) -> None:
        self.page.wait_for_timeout(int(seconds * 1000))

    def glide(self, x: float, y: float, seconds: float = 0.8) -> None:
        self.page.mouse.move(x, y, steps=max(8, int(seconds * 40)))
        self.x, self.y = x, y

    def glide_to(self, locator, seconds: float = 0.8) -> None:
        locator.scroll_into_view_if_needed()
        box = locator.bounding_box()
        if box:
            self.glide(box['x'] + box['width'] / 2, box['y'] + box['height'] / 2, seconds)

    def click(self, locator, seconds: float = 0.8) -> None:
        self.glide_to(locator, seconds)
        self.hold(0.25)
        locator.click()

    def scroll(self, pixels: int, seconds: float = 1.5) -> None:
        steps = max(10, int(seconds * 30))
        for _ in range(steps):
            self.page.mouse.wheel(0, pixels / steps)
            self.page.wait_for_timeout(int(seconds * 1000 / steps))

    def type(self, text: str, per_key: float = 0.11) -> None:
        self.page.keyboard.type(text, delay=int(per_key * 1000))


def register_day() -> str:
    today = date.today()
    day = today.replace(day=18) if today.day > 18 else (today.replace(day=1) - timedelta(days=1)).replace(day=18)
    return day.isoformat()


def scene_dashboard(d: Director) -> None:
    d.open('/dashboard')
    d.glide(420, 385)
    d.hold(1.5)
    d.glide(1380, 390, 1.2)
    d.hold(1.2)
    d.glide(450, 560, 1.0)
    d.glide(1060, 560, 1.2)
    d.hold(1.0)
    d.glide(590, 725, 1.0)
    d.hold(1.2)
    d.glide(1250, 715, 1.0)
    d.hold(2.5)


def scene_finance_hub(d: Director) -> None:
    page = d.page
    d.open('/finance')
    for x in (420, 750, 1080, 1400):
        d.glide(x, 330, 0.8)
        d.hold(0.7)
    d.click(page.locator('main').get_by_text('Normal expenses', exact=True).first, 0.8)
    page.wait_for_load_state('networkidle')
    d.glide(430, 330, 0.8)
    d.hold(2.2)
    d.click(page.locator('main').get_by_text('Personal expenses', exact=True).first, 0.8)
    page.wait_for_load_state('networkidle')
    d.glide(430, 330, 0.8)
    d.hold(2.4)
    d.click(page.locator('main').get_by_text('All', exact=True).first, 0.8)
    page.wait_for_load_state('networkidle')
    d.glide(420, 377, 0.8)
    d.hold(1.2)
    d.scroll(260, 1.5)
    for y in (290, 350, 410, 470, 530):
        d.glide(560, y, 0.5)
        d.hold(0.5)
    d.hold(1.5)


def scene_add_expense(d: Director) -> None:
    page = d.page
    d.open('/finance/expenses/create')
    d.hold(1.0)
    d.click(page.locator('[data-xf="amount"]'))
    d.type('240', 0.18)
    d.hold(0.6)
    d.click(page.locator('[data-xf="description"]'), 0.7)
    d.type('Team lunch', 0.09)
    d.hold(0.5)
    page.keyboard.press('Enter')
    d.hold(0.5)
    category = page.locator('form[data-expense-form] .ss-btn[aria-label="Category"]')
    d.glide_to(category, 0.6)
    page.keyboard.press('Enter')
    d.hold(0.7)
    d.type('Food', 0.16)
    d.hold(0.8)
    page.keyboard.press('Enter')
    d.hold(0.8)
    d.glide_to(page.locator('[data-xf="pay-chips"]').first, 0.8)
    d.hold(1.2)
    d.glide(760, 553, 0.8)
    d.hold(1.0)
    d.glide(570, 638, 0.8)
    d.hold(0.8)
    page.keyboard.press('Control+Enter')
    page.wait_for_load_state('networkidle')
    d.glide(800, 300, 0.8)
    d.hold(4.0)


def scene_expense_list(d: Director) -> None:
    page = d.page
    d.open('/finance/expenses')
    d.hold(1.0)
    d.scroll(520, 1.5)
    d.glide(500, 330, 0.8)
    d.hold(1.0)
    d.glide(950, 300, 0.8)
    d.hold(1.0)
    d.scroll(-400, 1.2)
    d.glide(900, 305, 0.8)
    d.hold(0.8)
    tab = page.locator('a', has_text=re.compile(r'^\s*Utilities')).first
    d.click(tab, 1.0)
    page.wait_for_load_state('networkidle')
    d.hold(0.5)
    d.scroll(420, 1.5)
    d.glide(960, 420, 0.8)
    d.hold(1.2)
    actions = page.locator('table.xr tbody tr').first.get_by_role('button', name='Actions')
    d.click(actions, 1.0)
    d.hold(0.6)
    d.glide(d.x - 60, d.y - 120, 1.2)
    d.hold(3.5)
    page.keyboard.press('Escape')
    d.hold(0.5)


def scene_income(d: Director) -> None:
    d.open('/finance/income')
    d.hold(1.2)
    d.glide(600, 300, 0.8)
    d.hold(1.0)
    d.scroll(450, 2.0)
    d.glide(700, 450, 0.8)
    d.hold(1.0)
    d.glide(1200, 450, 0.8)
    d.hold(4.0)


def scene_cash_register(d: Director) -> None:
    page = d.page
    d.open(f'/finance/daily-balances?date={register_day()}')
    d.hold(0.8)
    d.glide(420, 300, 0.8)
    d.hold(1.2)
    for x in (1120, 1240, 1345, 1470):
        d.glide(x, 290, 0.6)
        d.hold(0.7)
    d.glide(480, 490, 0.8)
    d.hold(1.0)
    d.glide(920, 490, 0.8)
    d.hold(1.0)
    d.scroll(520, 1.8)
    d.glide(590, 400, 0.8)
    d.hold(1.0)
    d.glide(1240, 400, 0.8)
    d.hold(1.2)
    d.scroll(650, 1.8)
    d.glide(520, 540, 0.8)
    d.glide(1350, 590, 1.4)
    d.hold(2.0)
    d.scroll(-1170, 1.5)
    d.hold(0.5)
    d.click(page.locator('button', has_text='Set / Adjust Balances').first, 1.0)
    d.hold(1.0)
    modal = page.locator('#adjustment-modal')
    for field in modal.locator('input[type=number]').all()[:6]:
        d.glide_to(field, 0.5)
        d.hold(0.4)
    d.hold(1.5)
    d.click(modal.locator('button', has_text='Cancel').first, 0.8)
    d.hold(1.0)


def scene_personal(d: Director) -> None:
    d.open('/finance/personal-expenses')
    d.hold(1.2)
    d.glide(500, 290, 0.8)
    d.hold(0.8)
    d.scroll(480, 1.6)
    d.glide(760, 200, 0.8)
    d.hold(1.0)
    d.scroll(380, 1.6)
    for y in (300, 360, 420, 480):
        d.glide(1150, y, 0.6)
        d.hold(0.7)
    d.hold(3.0)


def scene_family(d: Director) -> None:
    page = d.page
    d.open('/finance/family')
    d.hold(1.0)
    for x in (820, 1000, 1170, 1290, 1410):
        d.glide(x, 280, 0.7)
        d.hold(0.6)
    d.glide(1410, 400, 0.8)
    d.hold(1.2)
    member = page.locator('main a', has_text=re.compile(r'^\s*Amma\s*$')).first
    if member.count():
        d.click(member, 0.9)
    else:
        d.open('/finance/family/members/1')
    page.wait_for_load_state('networkidle')
    d.hold(1.5)
    d.scroll(400, 2.0)
    d.glide(900, 500, 0.8)
    d.hold(4.0)


def scene_recurring(d: Director) -> None:
    page = d.page

    def pick(value: str) -> None:
        period = page.locator('[data-filter-box] select[name=period]')
        d.glide_to(period, 0.7)
        d.hold(0.3)
        period.select_option(value)
        page.wait_for_load_state('networkidle')
        d.glide(330, 250, 0.7)
        d.hold(1.2)

    def tab(index: int) -> None:
        d.click(page.locator('nav.scroll-tabs a').nth(index), 0.7)
        page.wait_for_load_state('networkidle')
        d.hold(0.6)

    d.open('/finance/recurring')
    d.hold(0.8)
    d.scroll(380, 1.2)
    for name in ('TV recharge', 'OTT recharge'):
        row = page.locator('td.rc-name a', has_text=name).first
        d.glide_to(row, 0.7)
        d.hold(0.9)
    d.scroll(-380, 1.0)
    pick('last_month')
    tab(1)
    pick('month')
    tab(2)
    pick('year')
    tab(0)
    found = page.locator('a.rc-hist', has_text='Electricity').first
    d.glide_to(found, 1.0)
    d.hold(1.2)
    d.click(found, 0.6)
    page.wait_for_load_state('networkidle')
    d.glide(400, 245, 0.8)
    d.hold(0.8)
    d.glide(1150, 420, 1.0)
    d.hold(1.0)
    d.scroll(420, 1.6)
    d.glide(760, 520, 0.8)
    d.hold(2.5)


def scene_coming_up(d: Director) -> None:
    d.open('/finance/coming-up')
    d.hold(1.0)
    d.glide(590, 250, 0.8)
    d.hold(0.8)
    for y in (366, 423, 480, 537):
        d.glide(560, y, 0.6)
        d.hold(0.6)
        d.glide(1280, y, 0.6)
        d.hold(0.5)
    d.hold(2.0)


def scene_friends(d: Director) -> None:
    page = d.page

    def open_row(name: str) -> None:
        row = page.locator('[data-ledger-toggle]', has_text=name).first
        d.click(row, 0.9)
        d.hold(0.6)
        body = page.locator('[data-ledger-row]', has_text=name).first.locator('[data-ledger-body]')
        d.glide_to(body, 0.9)
        d.scroll(300, 1.2)
        d.glide(900, 520, 0.8)
        d.hold(1.6)

    d.open('/finance/credits')
    d.hold(0.8)
    d.glide(450, 332, 0.8)
    d.glide(1440, 332, 1.0)
    d.hold(0.6)
    open_row('Karthik')
    d.page.goto(BASE + '/finance/credits?type=debt')
    page.wait_for_load_state('networkidle')
    d.hold(0.6)
    open_row('Rahul')
    d.hold(1.2)


def scene_petrol(d: Director) -> None:
    page = d.page
    d.open('/petrol')
    d.hold(0.8)
    d.glide(430, 260, 0.8)
    d.glide(1400, 260, 1.2)
    d.hold(0.6)
    d.click(page.locator('a', has_text='Activa 6G').first, 0.9)
    page.wait_for_load_state('networkidle')
    d.glide(990, 560, 0.9)
    d.hold(1.0)
    period = page.locator('[data-filter-box] select[name=period]')
    d.glide_to(period, 0.9)
    d.hold(0.4)
    period.select_option('last_month')
    page.wait_for_load_state('networkidle')
    d.glide_to(page.locator('[data-filter-box] select[name=period]'), 0.3)
    d.hold(0.8)
    d.glide(430, 260, 0.8)
    d.glide(1400, 260, 1.0)
    d.hold(0.8)
    period = page.locator('[data-filter-box] select[name=period]')
    d.glide_to(period, 0.8)
    period.select_option('month')
    page.wait_for_load_state('networkidle')
    d.glide(430, 260, 0.8)
    d.hold(2.5)


def scene_analytics(d: Director) -> None:
    d.open('/analytics')
    d.hold(1.0)
    d.glide(600, 400, 0.8)
    d.scroll(470, 1.8)
    d.glide(600, 380, 0.8)
    d.hold(1.0)
    d.glide(1250, 380, 0.9)
    d.hold(3.0)


def scene_calendar(d: Director) -> None:
    page = d.page
    d.open('/calendar')
    d.hold(1.0)
    d.glide(470, 300, 0.8)
    d.glide(1000, 490, 1.0)
    d.hold(0.6)
    day = page.locator('[data-date="' + register_day() + '"]').first
    if day.count():
        d.click(day, 0.8)
    else:
        d.page.mouse.click(d.x, d.y)
    d.hold(1.0)
    d.glide(1400, 360, 0.9)
    d.hold(3.0)


def scene_reports(d: Director) -> None:
    page = d.page
    d.open('/reports')
    d.hold(1.0)
    for x in (420, 750, 1080):
        d.glide(x, 365, 0.7)
        d.hold(0.6)
    d.glide(400, 500, 0.8)
    d.hold(1.0)
    d.glide(1380, 148, 0.9)
    d.hold(0.8)
    d.click(page.locator('a', has_text='Make a PDF').first, 0.8)
    page.wait_for_load_state('networkidle')
    d.hold(1.2)
    submit = page.locator('form[data-report-form] button[type=submit]').first
    if submit.count():
        d.click(submit, 0.9)
        page.wait_for_load_state('networkidle')
    d.hold(1.0)
    d.scroll(500, 2.0)
    d.hold(2.0)

def scene_notes_todo(d: Director) -> None:
    d.open('/notes')
    d.hold(0.6)
    d.glide(500, 330, 0.8)
    d.glide(500, 520, 0.9)
    d.hold(1.4)
    d.page.goto(BASE + '/todos')
    d.page.wait_for_load_state('networkidle')
    d.hold(0.4)
    for y in (430, 470, 510, 560):
        d.glide(560, y, 0.5)
        d.hold(0.3)
    d.glide(1300, 430, 0.8)
    d.hold(1.5)



SCENES = {
    '02-dashboard': scene_dashboard,
    '03-finance-hub': scene_finance_hub,
    '04-add-expense': scene_add_expense,
    '05-expense-list': scene_expense_list,
    '06-income': scene_income,
    '07-cash-register': scene_cash_register,
    '08-personal-household': scene_personal,
    '09-family-money': scene_family,
    '10-recurring': scene_recurring,
    '11-coming-up': scene_coming_up,
    '12-friends': scene_friends,
    '13-petrol': scene_petrol,
    '14-analytics': scene_analytics,
    '15-calendar': scene_calendar,
    '15b-notes-todo': scene_notes_todo,
    '16-reports': scene_reports,
}


def shot_access(page: Page, folder: Path) -> list[tuple[Path, float]]:
    """Still screenshots, no clicks saved: Users & roles, then the Permissions table for two roles."""
    page.goto(BASE + '/settings#users')
    page.wait_for_load_state('networkidle')
    page.wait_for_timeout(600)
    page.screenshot(path=folder / 'a.png')
    page.goto(BASE + '/settings/permissions')
    page.wait_for_load_state('networkidle')
    picks = page.locator('[data-pm-picks]')
    picks.get_by_role('button', name='Family member').click()
    page.wait_for_timeout(500)
    page.screenshot(path=folder / 'b.png')
    picks.get_by_role('button', name='Viewer').click()
    page.wait_for_timeout(500)
    page.screenshot(path=folder / 'c.png')
    return [(folder / 'a.png', 7.0), (folder / 'b.png', 7.0), (folder / 'c.png', 6.5)]


def render_card(page: Page, folder: Path, name: str, values: dict) -> Path:
    """One of cards/*.html at 1920x1080, with its {{PLACEHOLDERS}} filled in."""
    html = (HERE / 'cards' / f'{name}.html').read_text(encoding='utf-8')
    for key, value in values.items():
        html = html.replace('{{' + key + '}}', value)
    page.set_viewport_size({'width': 1920, 'height': 1080})
    page.set_content(html)
    page.wait_for_timeout(500)
    target = folder / f'{name}.png'
    page.screenshot(path=target)
    return target


def video_length() -> str:
    total = sum(scene['seconds'] for scene in json.loads((HERE / 'scenes.json').read_text(encoding='utf-8'))['scenes'])
    return f'{total // 60:02}:{total % 60:02}'


def shot_intro(page: Page, folder: Path) -> list[tuple[Path, float]]:
    page.goto(BASE + '/dashboard')
    page.wait_for_load_state('networkidle')
    page.wait_for_timeout(600)
    dashboard = folder / 'dashboard.png'
    page.screenshot(path=dashboard)
    picture = 'data:image/png;base64,' + base64.b64encode(dashboard.read_bytes()).decode()
    return [(render_card(page, folder, 'intro', {'DASHBOARD': picture, 'LENGTH': video_length()}), 9.0)]


def shot_closing(page: Page, folder: Path) -> list[tuple[Path, float]]:
    return [(render_card(page, folder, 'closing', {}), 8.0)]


STILLS = {
    '01-intro': shot_intro,
    '16b-access': shot_access,
    '17-closing': shot_closing,
}


def write_stills(shots: list[tuple[Path, float]], target: Path) -> None:
    """Each screenshot held for its time, with a short cross-fade between them."""
    fade = 0.5
    inputs, chain, last, offset = [], [], '0:v', 0.0
    for index, (path, seconds) in enumerate(shots):
        inputs += ['-loop', '1', '-t', f'{seconds + fade:.2f}', '-i', str(path)]
    for index in range(1, len(shots)):
        offset += shots[index - 1][1]
        label = f'x{index}'
        chain.append(f'[{last}][{index}:v]xfade=transition=fade:duration={fade}:offset={offset:.2f}[{label}]')
        last = label
    chain.append(f'[{last}]scale=1920:1080:flags=lanczos,fps=30,format=yuv420p[out]')
    result = subprocess.run([ffmpeg_binary(), '-hide_banner', '-loglevel', 'error', '-y', *inputs, '-filter_complex', ';'.join(chain),
                             '-map', '[out]', '-c:v', 'libx264', '-preset', 'medium', '-crf', '14', str(target)], capture_output=True, text=True)
    if result.returncode != 0:
        sys.exit(f'ffmpeg failed:\n{result.stderr[-2000:]}')


class Screencast:
    """Chrome's own screencast (JPEG frames with their times), turned into a constant 30 fps MP4 by ffmpeg."""

    def __init__(self, page: Page, folder: Path):
        self.folder = folder
        self.frames: list[tuple[float, Path]] = []
        self.cdp = page.context.new_cdp_session(page)
        self.cdp.on('Page.screencastFrame', self.frame)

    def start(self) -> None:
        self.cdp.send('Page.startScreencast', {'format': 'jpeg', 'quality': 92, 'maxWidth': 1920, 'maxHeight': 1080, 'everyNthFrame': 1})

    def frame(self, event: dict) -> None:
        path = self.folder / f'f{len(self.frames):05}.jpg'
        path.write_bytes(base64.b64decode(event['data']))
        self.frames.append((event['metadata']['timestamp'], path))
        self.cdp.send('Page.screencastFrameAck', {'sessionId': event['sessionId']})

    def stop(self) -> float:
        self.cdp.send('Page.stopScreencast')
        self.stopped_at = time.time()
        return self.stopped_at

    def write(self, target: Path, seconds: float) -> None:
        lines = ['ffconcat version 1.0']
        for (stamp, path), following in zip(self.frames, self.frames[1:] + [(self.stopped_at, None)]):
            lines += [f"file '{path.name}'", f'duration {max(following[0] - stamp, 0.001):.4f}']
        lines.append(f"file '{self.frames[-1][1].name}'")
        (self.folder / 'frames.txt').write_text('\n'.join(lines) + '\n', encoding='utf-8')
        result = subprocess.run([ffmpeg_binary(), '-hide_banner', '-loglevel', 'error', '-y', '-f', 'concat', '-safe', '0', '-i', 'frames.txt',
                                 '-vf', 'scale=1920:1080:flags=lanczos,fps=30', '-t', f'{seconds:.2f}',
                                 '-c:v', 'libx264', '-preset', 'medium', '-crf', '14', '-pix_fmt', 'yuv420p', str(target)],
                                cwd=self.folder, capture_output=True, text=True)
        if result.returncode != 0:
            sys.exit(f'ffmpeg failed:\n{result.stderr[-2000:]}')


def ffmpeg_binary() -> str:
    found = os.environ.get('FFMPEG') or shutil.which('ffmpeg')
    if not found:
        import imageio_ffmpeg
        found = imageio_ffmpeg.get_ffmpeg_exe()
    return found


def main() -> None:
    scenes = {scene['id']: scene for scene in json.loads((HERE / 'scenes.json').read_text(encoding='utf-8'))['scenes']}
    wanted = sys.argv[1:] or [*SCENES, *STILLS]
    clips = HERE / 'clips'
    clips.mkdir(parents=True, exist_ok=True)

    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(channel='chrome')
        login = browser.new_context(viewport=SIZE)
        page = login.new_page()
        page.goto(BASE + '/login')
        page.fill('input[name=login]', EMAIL)
        page.fill('input[name=password]', PASSWORD)
        page.click('button[type=submit]')
        page.wait_for_load_state('networkidle')
        state = login.storage_state()
        login.close()

        for scene_id in wanted:
            print(f'Recording {scene_id}', flush=True)
            if scene_id in STILLS:
                context = browser.new_context(viewport=SIZE, device_scale_factor=1.2, storage_state=state)
                folder = Path(tempfile.mkdtemp(prefix=f'lt-{scene_id}-'))
                write_stills(STILLS[scene_id](context.new_page(), folder), clips / f'{scene_id}.mp4')
                context.close()
                shutil.rmtree(folder, ignore_errors=True)
                continue
            context = browser.new_context(viewport=SIZE, device_scale_factor=1.2, storage_state=state)
            context.add_init_script(CURSOR)
            page = context.new_page()
            frames = Path(tempfile.mkdtemp(prefix=f'lt-{scene_id}-'))
            cast = Screencast(page, frames)
            started = time.monotonic()
            director = Director(page, started)
            director.on_ready = cast.start
            SCENES[scene_id](director)
            seconds = scenes[scene_id]['seconds']
            shown = time.monotonic() - started - director.first_ready
            if shown < seconds + 0.5:
                director.hold(seconds + 0.5 - shown)
            cast.stop()
            context.close()
            cast.write(clips / f'{scene_id}.mp4', seconds + 0.5)
            shutil.rmtree(frames, ignore_errors=True)
            (clips / f'{scene_id}.webm').unlink(missing_ok=True)
            (clips / f'{scene_id}.start').unlink(missing_ok=True)
            print(f'  {shown:.1f} s of action for a {seconds} s scene, {len(cast.frames)} frames', flush=True)
        browser.close()


if __name__ == '__main__':
    main()
