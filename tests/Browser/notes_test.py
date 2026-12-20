"""Browser tests for Notes: My notes first, pins, sections, moving, the page of one note, on a desktop and a phone.

Run: npm run build, then python -I tests/Browser/notes_test.py
Same throwaway SQLite setup as expense_forms_test.py. Set SHOTS=<folder> to keep screenshots.
"""

import re
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402
import quick_record_test as quick  # noqa: E402

from playwright.sync_api import expect  # noqa: E402

SEED = '''
$u = App\\Models\\User::where("email", "%s")->first();
App\\Models\\Note::query()->delete();
App\\Models\\NoteSection::where("user_id", $u->id)->whereNotIn("name", ["Lessons", "Ideas"])->delete();
App\\Models\\UserSetting::where("key", "note_pins")->delete();
$ideas = App\\Models\\NoteSection::where(["user_id" => $u->id, "name" => "Ideas"])->first()->id;
foreach ([
    ["title" => "Ration shop timing", "content" => "Open from 9 to 1, closed on Monday.", "is_pinned" => true],
    ["title" => "Bus numbers", "content" => "Morning 12B, evening 7A.", "is_pinned" => true, "date" => today()->subDays(4)],
    ["title" => "Wifi at home", "content" => "The code is under the box.", "is_pinned" => true, "date" => today()->subDays(40)],
    ["title" => "Temple visit", "content" => "Went with the family in the morning. The road was empty and we were back by lunch. ".str_repeat("A long line about the day. ", 20), "tags" => "family"],
    ["title" => "App for shops", "content" => "A list and a bill in one place.", "note_section_id" => $ideas],
    ["title" => "My Day", "content" => "A calm day", "is_my_day" => true],
] as $row) { App\\Models\\Note::create(["date" => today(), ...$row, "user_id" => $u->id]); }
'''


class NoteChecks(quick.QuickChecks):
    def setUp(self) -> None:
        super().setUp()
        harness.artisan(harness.state['env'], 'tinker', '--execute', SEED.replace('%s', harness.EMAIL))

    def test_tabs_and_search(self) -> None:
        page = self.page
        page.goto('/notes')
        expect(page.locator('.ct-tab.is-on')).to_contain_text('My notes')
        self.assertEqual(4, page.locator('.note-text').count())
        self.fits('notes')
        self.press(page.locator('.note-views').get_by_role('link', name='Cards'))
        page.wait_for_url(re.compile('view=cards'))
        self.fits('notes-cards')
        page.goto('/notes?view=diary&tab=all')
        self.assertEqual(6, page.locator('.note-text').count())
        self.fits('notes-all')
        page.locator('[name="search"]').fill('BILL')
        page.locator('[name="search"]').press('Enter')
        page.wait_for_url(re.compile('search=BILL'))
        expect(page.locator('.note-text')).to_have_count(1)

    def test_the_page_of_a_note(self) -> None:
        page = self.page
        page.goto('/notes')
        self.press(page.locator('.note-text', has_text='Temple visit'))
        expect(page.locator('main h1')).to_have_text('Temple visit')
        self.fits('note-view')
        # Three are pinned already
        self.press(page.locator('main').get_by_role('button', name='Pin', exact=True))
        expect(page.locator('#toast-container')).to_contain_text('You already have 3 pinned. Unpin a note first')
        self.shot('note-pins')

        with page.expect_navigation():
            page.locator('main select').select_option(label='Ideas')
        expect(page.locator('main select option:checked')).to_have_text('Ideas')
        self.press(page.locator('main').get_by_role('link', name='Edit'))
        expect(page.locator('[name="note_section_id"] option:checked')).to_have_text('Ideas')
        self.fits('note-edit')
        page.locator('main [name="title"]').fill('Temple')
        self.press(page.locator('main form:not([action*="/dismiss"]) button[type="submit"]'))
        expect(page.locator('main h1')).to_have_text('Temple')

    def test_delete_a_section_with_its_notes(self) -> None:
        page = self.page
        page.goto('/notes')
        self.press(page.get_by_role('button', name='+ Add section'))
        page.locator('#rec-section [name="name"]').fill('Short lived')
        self.press(page.locator('#rec-section').get_by_role('button', name='Add', exact=True))
        page.wait_for_url('**/notes?tab=*')
        self.press(page.get_by_role('link', name='+ Add note'))
        page.locator('[name="title"]').fill('Gone with it')
        page.locator('[name="content"]').fill('Text')
        page.locator('form').filter(has=page.locator('[name="title"]')).locator('button[type="submit"]').first.click()
        page.wait_for_url('**/notes?tab=*')
        self.press(page.get_by_text('Rename or delete this section'))
        self.shot('note-section-delete')
        page.locator('[data-section-delete] select').select_option('delete')
        self.press(page.get_by_role('button', name='Delete section'))
        question = page.locator('#confirm-dialog')
        expect(question).to_contain_text('Its note is deleted too')
        self.press(question.get_by_role('button', name='Cancel'))
        expect(page.get_by_text('Gone with it').first).to_be_visible()
        self.press(page.get_by_role('button', name='Delete section'))
        self.press(question.get_by_role('button', name='Delete all'))
        expect(page.get_by_text('Section Short lived deleted. Its note is deleted too.')).to_be_visible()
        page.goto('/notes?tab=all')
        expect(page.locator('main')).not_to_contain_text('Gone with it')

    def test_add_a_section(self) -> None:
        page = self.page
        page.goto('/notes')
        dialog = page.locator('#rec-section')
        self.press(page.get_by_role('button', name='+ Add section'))
        expect(dialog).to_be_visible()
        dialog.locator('[name="name"]').fill('ideas')
        self.press(dialog.get_by_role('button', name='Add', exact=True))
        page.wait_for_load_state()
        # Refused: it opens again with the reason
        expect(dialog).to_be_visible()
        expect(dialog).to_contain_text('You already have a section with this name.')
        self.shot('note-section')
        dialog.locator('[name="name"]').fill('College')
        self.press(dialog.get_by_role('button', name='Add', exact=True))
        expect(page.locator('.ct-tab.is-on')).to_contain_text('College')

    def test_more_pins_in_settings(self) -> None:
        page = self.page
        page.goto('/settings#choices')
        field = page.locator('#note-pins')
        self.assertEqual('3', field.input_value())
        field.select_option('5', force=True)
        self.fits('choices')
        self.press(page.locator('form[action$="/choices"] button[type="submit"]'))
        expect(page.get_by_text('Your choices are saved.').first).to_be_visible()
        page.goto('/notes')
        page.locator('.note-text', has_text='Temple visit').click()
        self.press(page.locator('main').get_by_role('button', name='Pin', exact=True))
        expect(page.locator('main').get_by_role('button', name='Unpin', exact=True)).to_be_visible()


# The checks of the "+" menu have their own file
for name in [name for name in dir(quick.QuickChecks) if name.startswith('test_')]:
    setattr(NoteChecks, name, None)


class DesktopNotes(NoteChecks, unittest.TestCase):
    name = 'desktop'
    sizes = [(1371, 600), (1024, 768), (768, 900)]


class PhoneNotes(NoteChecks, unittest.TestCase):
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
