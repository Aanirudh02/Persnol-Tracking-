"""Browser tests for the To-do pages: add, filter box, status in the list, postpone, view and edit, on a desktop and a phone.

Run: npm run build, then python -I tests/Browser/todo_test.py
Same throwaway SQLite setup as expense_forms_test.py. Set SHOTS=<folder> to keep screenshots.
"""

import re
import sys
import unittest
from datetime import date, timedelta
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402
import quick_record_test as quick  # noqa: E402

from playwright.sync_api import expect  # noqa: E402

TODAY = date.today()
SEED = '''
$u = App\\Models\\User::where("email", "%s")->first();
App\\Models\\TodoTask::query()->delete();
foreach ([
    ["title" => "Book the train ticket", "for_whom" => "Mother", "priority" => "high", "due_on" => today()->subDays(2), "purpose" => "Family function"],
    ["title" => "Service the scooter", "for_whom" => "Me", "priority" => "low", "due_on" => today()->addDays(5), "is_postponed" => true, "moves" => [["from" => today()->toDateString(), "to" => today()->addDays(5)->toDateString()]]],
    ["title" => "Read the long list of things to bring for the trip to the hills", "priority" => "Someday"],
    ["title" => "Return the library book", "for_whom" => "A friend", "due_on" => today()->subDays(3), "done_at" => now(), "priority" => "medium"],
] as $row) { App\\Models\\TodoTask::create([...$row, "user_id" => $u->id]); }
'''


class TodoChecks(quick.QuickChecks):
    def setUp(self) -> None:
        super().setUp()
        harness.artisan(harness.state['env'], 'tinker', '--execute', SEED.replace('%s', harness.EMAIL))

    def titles(self) -> list[str]:
        return self.page.locator('table.rc tbody .rc-name a').all_inner_texts()

    def test_add_with_other_priority_and_back(self) -> None:
        page = self.page
        page.goto('/dashboard')
        self.plus('To-do')
        title = page.locator('main [name="title"]')
        expect(title).to_be_focused()
        self.press(page.locator('main form:not([action*="/dismiss"]) button[type="submit"]'))
        expect(page.locator('main .fe-msg:visible')).to_have_count(1)
        title.fill('Pay college fees')
        page.locator('[name="priority"]').select_option('Other')
        page.locator('[name$="[value]"]').fill('Urgent')
        page.locator('[name$="[save]"]').check()
        page.locator('[name="for_whom"]').fill('Father')
        self.fits('todo-form')
        self.press(page.locator('main form:not([action*="/dismiss"]) button[type="submit"]'))
        page.wait_for_url(re.compile(r'/dashboard$'))

        page.goto('/todos')
        row = self.row('Pay college fees')
        expect(row).to_contain_text('Urgent')
        expect(row).to_contain_text('Today')
        page.goto('/todos/create')
        expect(page.locator('[name="priority"] option')).to_have_text(['High', 'Medium', 'Low', 'Urgent', 'Other'])

    def test_the_filter_box(self) -> None:
        page = self.page
        page.goto('/todos')
        self.assertEqual(4, len(self.titles()))
        self.fits('todo')
        # A period searches at once and fills its own dates
        page.locator('[name="period"]').select_option('late')
        page.wait_for_url(re.compile(r'/todos\?period=late$'))
        self.assertEqual(['Book the train ticket'], self.titles())
        page.locator('[name="period"]').select_option('today')
        page.wait_for_url(re.compile(r'period=today$'))
        expect(page.locator('[name="from_date"]')).to_have_value(TODAY.isoformat())
        # Typed dates are Custom and wait for Search
        page.locator('[name="from_date"]').fill((TODAY + timedelta(days=1)).isoformat())
        expect(page.locator('[name="period"]')).to_have_value('custom')
        page.locator('[name="to_date"]').fill((TODAY + timedelta(days=9)).isoformat())
        self.press(page.get_by_role('button', name='Search', exact=True))
        page.wait_for_url(re.compile('from_date='))
        self.assertEqual(['Service the scooter'], self.titles())
        expect(page.locator('[name="period"]')).to_have_value('custom')
        self.press(page.locator('.flt').get_by_role('link', name='Reset'))
        page.wait_for_url(re.compile(r'/todos$'))

        # The tab stays while searching
        self.press(page.locator('.ct-tab', has_text='Done').last)
        page.wait_for_url(re.compile(r'tab=done$'))
        page.locator('[name="search"]').fill('library')
        page.locator('[name="search"]').press('Enter')
        page.wait_for_url(re.compile('search=library'))
        self.assertIn('tab=done', page.url)
        self.assertEqual(['Return the library book'], self.titles())

    def test_status_in_the_list(self) -> None:
        page = self.page
        page.goto('/todos')
        status = self.row('Book the train ticket').locator('select')
        status.scroll_into_view_if_needed()
        status.select_option('postponed')
        dialog = page.locator('#rec-later')
        expect(dialog).to_be_visible()
        expect(dialog).to_contain_text('Book the train ticket')
        self.shot('todo-postpone')
        # Cancel changes nothing
        self.press(dialog.get_by_role('button', name='Cancel'))
        expect(status).to_have_value('open')
        status.select_option('postponed')
        day = TODAY + timedelta(days=3)
        dialog.locator('[name="due_on"]').fill(day.isoformat())
        self.press(dialog.get_by_role('button', name='Postpone', exact=True))
        page.wait_for_load_state()
        row = self.row('Book the train ticket')
        expect(row.locator('select')).to_have_value('postponed')
        expect(row).to_contain_text('Postponed 1 time')
        expect(row).to_contain_text(day.strftime('%d %b %Y'))
        # Again, from its menu
        self.menu('Book the train ticket', 'Postpone')
        expect(dialog.locator('[name="due_on"]')).to_have_value((day + timedelta(days=1)).isoformat())
        self.press(dialog.get_by_role('button', name='Postpone', exact=True))
        page.wait_for_load_state()
        expect(self.row('Book the train ticket')).to_contain_text('Postponed 2 times')

        self.row('Book the train ticket').locator('select').select_option('done')
        page.wait_for_load_state()
        expect(self.row('Book the train ticket').locator('select')).to_have_value('done')

    def test_a_status_changed_before_the_script_is_ready_is_saved(self) -> None:
        page = self.page
        held, is_released = [], False

        def hold(route) -> None:
            route.continue_() if is_released else held.append(route)

        page.route('**/build/assets/*.js', hold)
        page.goto('/todos', wait_until='commit')
        page.locator('select[data-todo-status="open"]').first.wait_for()
        page.evaluate('''() => {
            const select = document.querySelector('select[data-todo-status="open"]');
            select.value = 'done';
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }''')
        with page.expect_response(re.compile(r'/status$')):
            # Only now the script may come
            is_released = True
            for route in held:
                route.continue_()
        page.unroute('**/build/assets/*.js')

    def test_view_and_edit(self) -> None:
        page = self.page
        page.goto('/todos')
        self.press(page.get_by_role('link', name='Service the scooter'))
        expect(page.locator('main h1')).to_have_text('Service the scooter')
        expect(page.locator('.facts-part', has_text='Postponed')).to_contain_text(' to ')
        self.fits('todo-view')
        self.press(page.locator('main').get_by_role('link', name='Edit'))
        page.locator('[name="description"]').fill('Ask about the brake too.')
        self.press(page.locator('main form:not([action*="/dismiss"]) button[type="submit"]'))
        expect(page.locator('main')).to_contain_text('Ask about the brake too.')
        page.locator('main select').select_option('done')
        expect(page.locator('main')).to_contain_text('Done on')


# The checks of the "+" menu have their own file
for name in [name for name in dir(quick.QuickChecks) if name.startswith('test_')]:
    setattr(TodoChecks, name, None)


class DesktopTodo(TodoChecks, unittest.TestCase):
    name = 'desktop'
    sizes = [(1371, 600), (1024, 768), (768, 900)]


class PhoneTodo(TodoChecks, unittest.TestCase):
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
