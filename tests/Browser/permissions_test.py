"""Browser tests for Permissions: the table by role and person, hidden buttons, and another person's records.

Run: npm run build, then python -I tests/Browser/permissions_test.py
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

PEOPLE = r'''
App\Models\Role::whereNotIn("name", ["Admin", "User", "Viewer"])->delete();
Illuminate\Support\Facades\DB::table("permission_user")->delete(); Illuminate\Support\Facades\DB::table("user_access")->delete();
foreach ([["Mother Lakshmi", "mother@test.local", "User"], ["Vimal Viewer", "viewer@test.local", "Viewer"]] as [$name, $email, $role]) {
    $user = App\Models\User::updateOrCreate(["email" => $email], ["name" => $name, "password" => "secret-pass-1", "is_active" => true, "can_reach_everyone" => false]);
    $user->forceFill(["can_reach_everyone" => false])->save();
    $user->roles()->sync([App\Models\Role::where("name", $role)->sole()->id]);
    App\Models\Note::where("user_id", $user->id)->forceDelete();
    App\Models\Note::create(["user_id" => $user->id, "title" => "Note of ".$name, "content" => "Ration shop on Monday", "date" => today()]);
    App\Models\Note::create(["user_id" => $user->id, "title" => "My Day", "content" => "A quiet day", "date" => today(), "is_my_day" => true]);
}
'''


class PermissionChecks(hub.BrowserChecks):
    def setUp(self) -> None:
        super().setUp()
        harness.artisan(harness.state['env'], 'tinker', '--execute', PEOPLE)

    def box(self, label: str):
        return self.page.get_by_role('checkbox', name=label, exact=True)

    def tick(self, label: str) -> None:
        box = self.box(label)
        box.scroll_into_view_if_needed()
        self.page.wait_for_timeout(50)
        self.press(box)

    def save(self) -> None:
        self.press(self.page.get_by_role('button', name='Save permissions'))
        expect(self.page.locator('#toast-container')).to_contain_text('Permissions are saved.')

    def log_in(self, email: str):
        """A second browser, for someone else."""
        width, height = self.sizes[0]
        context = self.browser.new_context(viewport={'width': width, 'height': height}, is_mobile=self.phone, has_touch=self.phone, base_url=harness.state['base'])
        self.addCleanup(context.close)
        page = context.new_page()
        page.set_default_timeout(8000)
        page.on('pageerror', lambda error: self.errors.append(str(error)))
        page.goto('/login')
        page.fill('input[name="login"]', email)
        page.fill('input[name="password"]', 'secret-pass-1')
        page.locator('form').filter(has=page.locator('input[name="password"]')).locator('button[type="submit"]').click()
        page.wait_for_url(re.compile(r'/(?!login)'))
        return page

    def test_1_roles(self) -> None:
        page = self.page
        page.goto('/settings/permissions')
        save = page.get_by_role('button', name='Save permissions')
        expect(save).to_be_disabled()
        expect(page.get_by_role('heading', name='Family member')).to_be_visible()
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            self.shot(f'role-{width}')
        self.resize(*self.sizes[0])

        # Edit needs View; View away takes the others along; All does the line
        self.tick('Notes, Own records: View')
        expect(self.box('Notes, Own records: Edit')).not_to_be_checked()
        self.tick('Notes, Own records: Edit')
        expect(self.box('Notes, Own records: View')).to_be_checked()
        expect(self.box('Notes, Own records: Delete')).not_to_be_checked()
        self.tick('Income, Own records: All')
        expect(self.box('Income, Own records: Create')).not_to_be_checked()
        expect(save).to_be_enabled()
        self.press(page.get_by_role('button', name='Cancel changes'))
        expect(self.box('Income, Own records: Create')).to_be_checked()
        expect(save).to_be_disabled()

        # Admin is locked
        self.press(page.get_by_role('button', name='Admin', exact=True))
        expect(self.box('Income, Own records: View')).to_be_disabled()

        # A new role, copied from Viewer
        self.press(page.get_by_role('button', name='+ Add role'))
        dialog = page.locator('#pm-dialog')
        self.press(dialog.get_by_role('button', name='Add role'))
        expect(dialog.get_by_role('alert')).to_have_text('Enter the role name.')
        dialog.get_by_label('Role name').fill('viewer')
        self.press(dialog.get_by_role('button', name='Add role'))
        expect(dialog.get_by_role('alert')).to_have_text('There is already a role with this name.')
        dialog.get_by_label('Role name').fill('Grandparent helper')
        dialog.get_by_label('Copy the ticks from').select_option(label='Viewer')
        self.shot('add-role')
        self.press(dialog.get_by_role('button', name='Add role'))
        expect(self.box('Notes, Own records: View')).to_be_checked()
        expect(self.box('Notes, Own records: Edit')).not_to_be_checked()
        self.save()
        self.press(page.get_by_role('button', name='Grandparent helper', exact=True))
        self.press(page.get_by_role('button', name='Delete', exact=True))
        self.press(dialog.get_by_role('button', name='Delete role'))
        self.save()
        expect(page.get_by_role('button', name='Grandparent helper', exact=True)).to_have_count(0)

    def test_2_a_person_and_the_records_of_another(self) -> None:
        page = self.page
        page.goto('/settings/permissions')
        self.press(page.get_by_role('button', name='By person'))
        self.press(page.get_by_role('button', name='Vimal Viewer', exact=True))
        self.tick("Notes, Other people's records: Create")
        self.press(page.locator('.pm-reach').get_by_text('Mother Lakshmi'))
        expect(page.get_by_text('2 boxes are different from the role')).to_be_visible()
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            self.shot(f'person-{width}')
        self.resize(*self.sizes[0])
        self.save()

        viewer = self.log_in('viewer@test.local')
        viewer.goto('/notes?tab=normal')
        expect(viewer.locator('main')).to_contain_text('Note of Vimal Viewer')
        # Own notes: look only, so nothing that changes them is shown
        for selector in ('main form[method="POST" i]:not([action*="/dismiss"])', 'main form:has(input[value="DELETE"])'):
            for form in viewer.locator(selector).all():
                expect(form).to_be_hidden()
        for text in ('Expenses', 'Food'):
            self.assertGreater(viewer.locator('a').filter(has_text=text).count(), 0)

        expect(viewer.get_by_role('button', name='Sign Out')).to_be_visible()
        expect(viewer.locator('main a[href*="/notes/create"]').first).to_be_hidden()

        # A day's page can still be read when its form is hidden
        viewer.goto('/notes?tab=day')
        expect(viewer.locator('main textarea')).to_be_hidden()
        expect(viewer.get_by_text('A quiet day', exact=True).locator('visible=true').first).to_be_visible()

        bar = viewer.get_by_role('region', name='Whose records')
        bar.locator('select').select_option(label='Mother Lakshmi')
        expect(bar).to_contain_text("You are working with Mother Lakshmi's records")
        self.assertEqual(viewer.locator('meta[name="records-of"]').get_attribute('content'), viewer.locator('main form input[name="_person"]').first.get_attribute('value'))
        viewer.goto('/notes?tab=normal')
        expect(viewer.locator('main')).to_contain_text('Note of Mother Lakshmi')
        expect(viewer.locator('main')).not_to_contain_text('Note of Vimal Viewer')
        self.assertEqual([], viewer.evaluate(OVERFLOW))
        expect(viewer.get_by_role('button', name='Sign Out')).to_be_visible()
        self.assertIsNone(viewer.locator('aside a[href$="/finance/income"]').get_attribute('data-no-access'))
        if hub.os.environ.get('SHOTS'):
            viewer.screenshot(path=str(Path(hub.os.environ['SHOTS']) / f'{self.name}-other.png'))
        # A page without the tick is still the own one
        viewer.goto('/finance/expenses')
        expect(viewer.get_by_role('region', name='Whose records')).to_have_count(0)
        expect(viewer.locator('main a[href$="/finance/expenses/create"]').first).to_be_hidden()
        if hub.os.environ.get('SHOTS'):
            viewer.screenshot(path=str(Path(hub.os.environ['SHOTS']) / f'{self.name}-viewer.png'))
        viewer.goto('/finance/expenses/create')
        expect(viewer.locator('main')).to_contain_text('You cannot open this')
        viewer.goto('/notes?tab=normal')
        self.press_on(viewer, viewer.get_by_role('link', name='Back to mine'))
        expect(viewer.get_by_role('link', name='Back to mine')).to_have_count(0)
        viewer.goto('/notes?tab=normal')
        expect(viewer.locator('main')).to_contain_text('Note of Vimal Viewer')

    def press_on(self, page, target) -> None:
        target.scroll_into_view_if_needed()
        target.tap() if self.phone else target.click()

    def test_3_the_admin_works_for_someone(self) -> None:
        page = self.page
        page.goto('/finance/income/create')
        page.get_by_role('region', name='Whose records').locator('select').select_option(label='Mother Lakshmi')
        expect(page.get_by_role('region', name='Whose records')).to_contain_text('is saved for Mother Lakshmi')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            self.shot(f'admin-other-{width}')
        self.resize(*self.sizes[0])
        # Every kind of page opens with her records
        for path in ('/dashboard', '/finance', '/finance/expenses', '/finance/personal-expenses', '/finance/daily-balances', '/finance/family', '/finance/friends', '/food', '/calendar', '/analytics', '/vehicles'):
            self.assertEqual(200, page.goto(path).status, path)
            expect(page.get_by_role('region', name='Whose records')).to_contain_text('Back to mine')
        # Settings are always the own ones
        page.goto('/settings')
        expect(page.get_by_role('region', name='Whose records')).to_have_count(0)
        page.goto('/finance/expenses')
        self.press(page.get_by_role('link', name='Back to mine'))
        expect(page.get_by_role('region', name='Whose records')).not_to_contain_text('You are working with')


class DesktopPermissions(PermissionChecks, unittest.TestCase):
    name = 'desktop'
    sizes = [(1371, 600), (768, 1024), (1024, 768), (1920, 1080)]


class PhonePermissions(PermissionChecks, unittest.TestCase):
    name = 'phone'
    sizes = [(390, 844), (320, 640), (360, 740)]
    phone = True


if __name__ == '__main__':
    harness.start_app()
    try:
        passed = unittest.main(argv=sys.argv[:1], exit=False, verbosity=2).result.wasSuccessful()
    finally:
        harness.stop_app()
    sys.exit(0 if passed else 1)
