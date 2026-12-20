"""Browser tests for shared personal bills and the question about my own part, on a desktop and a phone.

Run: npm run build, then python -I tests/Browser/my_money_test.py
Same throwaway SQLite setup as expense_forms_test.py. Set SHOTS=<folder> to keep screenshots.
"""

import random
import re
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import expense_forms_test as harness  # noqa: E402
import finance_hub_test as hub  # noqa: E402
from phone_pages_test import OVERFLOW  # noqa: E402

from playwright.sync_api import expect  # noqa: E402

ASK = r'App\Models\UserSetting::query()->delete(); App\Models\SpendingLimit::query()->delete(); App\Models\SavingsGoal::query()->delete(); App\Models\Saving::query()->forceDelete(); App\Models\FamilyMember::firstOrCreate(["user_id" => App\Models\User::query()->orderBy("id")->value("id"), "name" => "Grandfather"]);'


class MoneyChecks(hub.BrowserChecks):
    def setUp(self) -> None:
        super().setUp()
        harness.artisan(harness.state['env'], 'tinker', '--execute', ASK)

    def pick(self, select, text: str) -> None:
        """Pick from a searchable list by its button, as a person does."""
        self.press(select.locator('xpath=preceding-sibling::button[contains(@class,"ss-btn")]'))
        self.press(self.page.locator('.ss-pop:visible').get_by_text(text, exact=True).first)

    def shared_bill(self) -> None:
        page = self.page
        page.goto('/finance/personal-expenses/create')
        page.locator('[data-xf="amount"]').fill('208')
        page.locator('[data-xf="description"]').fill('Ananda Sweets')
        self.pick(page.locator('[data-xf="category"]'), 'Family')
        self.press(page.get_by_role('button', name=re.compile('Several people paid')))
        cards = page.locator('[data-xf="people"] .xf-pcard')
        expect(cards).to_have_count(2)
        expect(page.locator('[data-xf="done-by-wrap"]')).to_be_hidden()
        self.pick(cards.nth(0).locator('[data-p="name"]'), 'Grandfather')
        cards.nth(0).locator('[data-p="given"]').fill('500')
        cards.nth(0).locator('[data-p="change"]').fill('392')
        cards.nth(1).locator('[data-p="given"]').fill('10')

    def save(self) -> None:
        self.press(self.page.locator('[data-xf="save"]'))

    def test_the_hotel_bill(self) -> None:
        page = self.page
        self.shared_bill()
        self.save()
        expect(page.locator('.fe-msg:visible').first).to_have_text('Given less change is ₹118.00, but the bill is ₹208.00.')
        cards = page.locator('[data-xf="people"] .xf-pcard')
        cards.nth(0).locator('[data-p="change"]').fill('302')
        expect(page.locator('[data-xf="people-sum"]')).to_contain_text('My part ₹10.00')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            cards.nth(0).scroll_into_view_if_needed()
            self.shot(f'people-{width}')
        self.resize(*self.sizes[0])
        self.save()
        ask = page.locator('[data-xf="part-ask"]')
        expect(ask).to_be_visible()
        expect(ask.get_by_role('heading')).to_contain_text('You paid ₹10.00')
        self.shot('ask')
        # × goes back to the form, nothing is saved
        self.press(ask.locator('[data-part-close]'))
        expect(ask).to_be_hidden()
        self.assertIn('/create', page.url)
        self.save()
        self.press(ask.get_by_role('button', name=re.compile('^Adjustment')))
        page.wait_for_url(re.compile(r'/finance/personal-expenses(\?|$)'))
        expect(page.locator('main')).to_contain_text('Grandfather + Me')
        expect(page.locator('main')).to_contain_text('Adjustment ₹10.00')
        self.assertEqual([], page.evaluate(OVERFLOW))

        # Edit shows the people again and does not ask
        page.goto('/finance/personal-expenses?search=Ananda')
        page.goto(page.locator('a[href$="/edit"]').first.get_attribute('href'))
        expect(page.locator('[data-xf="people"] .xf-pcard').nth(0).locator('[data-p="given"]')).to_have_value('500.00')
        self.save()
        page.wait_for_url(re.compile(r'/finance/personal-expenses(\?|$)'))

    def test_the_keyboard_and_the_other_rows(self) -> None:
        page = self.page
        self.shared_bill()
        # Change received closes the people, and the other way round
        page.keyboard.press('Alt+KeyR')
        expect(page.locator('[data-row="people"]')).not_to_have_class(re.compile('open'))
        expect(page.locator('[data-xf="done-by-wrap"]')).to_be_visible()
        page.keyboard.press('Alt+KeyP')
        expect(page.locator('[data-row="change"]')).not_to_have_class(re.compile('open'))
        page.keyboard.press('Alt+KeyP')
        # One person paid all: the question is for the whole amount
        page.locator('[data-xf="amount"]').focus()
        page.keyboard.press('Control+Enter')
        ask = page.locator('[data-xf="part-ask"]')
        expect(ask.get_by_role('heading')).to_contain_text('You paid ₹208.00')
        self.press(ask.get_by_role('button', name=re.compile('^File as normal')))
        page.wait_for_url(re.compile(r'/finance/personal-expenses(\?|$)'))
        page.goto('/finance/expenses?search=Ananda')
        expect(page.locator('main')).to_contain_text('[Personal] Ananda Sweets')

    def test_the_change_is_worked_out_from_what_was_given(self) -> None:
        page = self.page
        page.goto('/finance/personal-expenses/create')
        page.locator('[data-xf="amount"]').fill('208')
        self.press(page.get_by_role('button', name=re.compile('Change received')))
        gave, change = page.locator('[data-xf="gave"]'), page.locator('[data-xf="change"]')
        gave.fill('510')
        expect(change).to_have_value('302')
        expect(page.locator('[data-xf="change-calc"]')).to_contain_text('You gave ₹510.00, cost ₹208.00, change ₹302.00')
        page.locator('[data-xf="amount"]').fill('210')
        expect(change).to_have_value('300')
        change.fill('302')
        expect(gave).to_have_value('512')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            gave.scroll_into_view_if_needed()
            self.shot(f'change-{width}')
        self.resize(*self.sizes[0])
        gave.fill('200')
        self.save()
        expect(page.locator('.fe-msg:visible').filter(has_text='This must be more than the amount')).to_have_count(1)

        # Several people: the change goes to the one who gave most, until it is typed
        page.locator('[data-xf="amount"]').fill('208')
        self.press(page.get_by_role('button', name=re.compile('Several people paid')))
        cards = page.locator('[data-xf="people"] .xf-pcard')
        cards.nth(0).locator('[data-p="given"]').fill('500')
        cards.nth(1).locator('[data-p="given"]').fill('10')
        expect(cards.nth(0).locator('[data-p="change"]')).to_have_value('302')
        expect(page.locator('[data-xf="people-sum"]')).to_contain_text('My part ₹10.00')
        cards.nth(0).locator('[data-p="change"]').fill('300')
        cards.nth(1).locator('[data-p="given"]').fill('8')
        expect(cards.nth(0).locator('[data-p="change"]')).to_have_value('300')

    def test_what_was_given_typed_as_the_cost(self) -> None:
        page = self.page
        page.goto('/finance/personal-expenses/create')
        field = lambda name: page.locator(f'[data-xf="{name}"]')  # noqa: E731
        field('amount').fill('500')
        field('description').fill('Snacks by Grandfather')
        self.pick(field('category'), 'Family')
        self.pick(field('done-by'), 'Grandfather')
        self.press(page.get_by_role('button', name=re.compile('Change received')))
        expect(field('gave-label')).to_have_text('Grandfather gave')
        field('change').fill('302')
        expect(field('gave')).to_have_value('802')
        self.press(field('was-given'))
        expect(field('gave')).to_have_value('500')
        expect(field('amount')).to_have_value('198')
        field('added').fill('10')
        expect(field('amount')).to_have_value('208')
        expect(field('change-calc')).to_contain_text('Grandfather gave ₹500.00, you added ₹10.00, cost ₹208.00, change ₹302.00. Grandfather paid ₹198.00, you paid ₹10.00.')
        # Rarely somebody else keeps the change
        expect(field('kept')).to_be_visible()
        # Only while there is change: closing the change row hides it
        page.keyboard.press('Alt+KeyR')
        expect(field('kept')).to_be_hidden()
        page.keyboard.press('Alt+KeyR')
        expect(field('kept')).to_be_visible()
        expect(field('kept-income-wrap')).to_be_hidden()
        self.pick(field('kept-by'), 'Me')
        expect(field('kept-income-wrap')).to_be_visible()
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            field('gave').scroll_into_view_if_needed()
            self.shot(f'given-{width}', True)
        self.resize(*self.sizes[0])
        self.save()
        ask = field('part-ask')
        expect(ask.get_by_role('heading')).to_contain_text('You paid ₹10.00')
        self.press(ask.get_by_role('button', name=re.compile('^Adjustment')))
        page.wait_for_url(re.compile(r'/finance/personal-expenses(\?|$)'))
        expect(page.locator('main')).to_contain_text('Adjustment ₹10.00')
        page.goto('/finance/family?tab=moves')
        expect(page.locator('table.rc')).to_contain_text('Change of Snacks by Grandfather')

    def test_a_friend_gets_change_back(self) -> None:
        page = self.page
        page.goto('/finance/expenses/create')
        page.locator('[data-xf="amount"]').fill('208')
        self.press(page.get_by_role('button', name=re.compile('^Combination')))
        card = page.locator('[data-xf="payers"] .xf-pcard').first
        expect(card.locator('[data-p="kept-wrap"]')).to_be_hidden()
        card.locator('[data-p="paid"]').fill('500')
        card.locator('[data-p="change"]').fill('302')
        page.locator('[data-xf="my-paid"]').fill('10')
        expect(card.locator('[data-p="kept-wrap"]')).to_be_visible()
        expect(page.locator('[data-xf="combo-sum"]')).to_contain_text('Paid ₹208.00')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            card.scroll_into_view_if_needed()
            self.shot(f'friend-change-{width}')
        self.resize(*self.sizes[0])

    def test_any_amounts_and_any_giver(self) -> None:
        page = self.page
        page.goto('/finance/personal-expenses/create')
        amount, gave, change = (page.locator(f'[data-xf="{name}"]') for name in ('amount', 'gave', 'change'))
        short = lambda value: f'{value / 100:.2f}'.removesuffix('.00')  # noqa: E731
        self.press(page.get_by_role('button', name=re.compile('Change received')))
        for _ in range(8):
            cost, back = random.randint(100, 900000), random.randint(1, 900000)
            with self.subTest(cost=cost, back=back):
                amount.fill(short(cost))
                gave.fill(short(cost + back))
                expect(change).to_have_value(short(back))
        self.press(page.get_by_role('button', name=re.compile('Several people paid')))
        cards = page.locator('[data-xf="people"] .xf-pcard')
        self.pick(cards.nth(0).locator('[data-p="name"]'), 'Grandfather')
        # What each gave and the bill, in paise: he gives 10 and I the rest, the other way round, both too much, then any
        cases = [(1000, 50000, 20800), (50000, 1000, 20800), (10000, 10000, 5000)]
        cases += [(a, b, random.randint(1, a + b)) for a, b in ((random.randint(1, 500000), random.randint(1, 500000)) for _ in range(8))]
        for first, second, cost in cases:
            with self.subTest(first=first, second=second, cost=cost):
                amount.fill(short(cost))
                cards.nth(0).locator('[data-p="given"]').fill(short(first))
                cards.nth(1).locator('[data-p="given"]').fill(short(second))
                expect(page.locator('[data-xf="people-sum"] .xf-ok')).to_have_count(1)
                left = first + second - cost
                most, other = (0, 1) if first >= second else (1, 0)
                to_most = min(left, max(first, second))
                for card, back in ((most, to_most), (other, left - to_most)):
                    expect(cards.nth(card).locator('[data-p="change"]')).to_have_value(short(back) if back else '')

    def test_the_choice_in_settings(self) -> None:
        page = self.page
        page.goto('/settings#choices')
        page.locator('select[name="my_part"]').select_option('off', force=True)
        self.shot('choices')
        self.assertEqual([], page.evaluate(OVERFLOW))
        self.press(page.locator('form[action$="/choices"] button[type="submit"]'))
        expect(page.get_by_text('Your choices are saved.').first).to_be_visible()
        expect(page.locator('select[name="my_part"]')).to_have_value('off')
        page.goto('/finance/personal-expenses/create')
        page.locator('[data-xf="amount"]').fill('50')
        self.pick(page.locator('[data-xf="category"]'), 'Family')
        self.save()
        page.wait_for_url(re.compile(r'/finance/personal-expenses(\?|$)'))


    def test_an_approximate_amount(self) -> None:
        page = self.page
        page.goto('/finance/approximations')
        self.press(page.get_by_role('link', name='+ Add approximate'))
        # The same form as Add expense; nothing filled in: each field says what is missing
        form = page.locator('#approximate-expense-form')
        expect(form).to_contain_text('About how much')
        self.save()
        self.assertGreaterEqual(form.locator('.fe-msg:visible').count(), 3)
        page.locator('[data-xf="amount"]').fill('200')
        page.locator('[data-xf="description"]').fill('Vegetables')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            self.shot(f'approx-normal-{width}')
        self.resize(*self.sizes[0])
        # The other kind keeps what is typed
        self.press(page.get_by_role('link', name='Personal expense', exact=True))
        expect(page.locator('[data-row="people"]')).to_have_count(1)
        expect(page.locator('[data-xf="amount"]')).to_have_value('200')
        expect(page.locator('[data-xf="description"]')).to_have_value('Vegetables')
        self.pick(page.locator('[data-xf="category"]'), 'Family')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            self.shot(f'approx-form-{width}')
        self.resize(*self.sizes[0])
        self.save()
        ask = page.locator('[data-xf="part-ask"]')
        if ask.is_visible():
            self.press(ask.locator('[data-part="none"]'))
        page.wait_for_url(re.compile(r'/finance/approximations$'))
        row = page.get_by_role('row').filter(has_text='Vegetables')
        expect(row).to_contain_text('about ₹200')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            self.shot(f'approx-table-{width}')
        self.resize(*self.sizes[0])
        page.goto('/finance/personal-expenses')
        expect(page.locator('main')).to_contain_text('Approx')
        self.assertEqual([], page.evaluate(OVERFLOW))
        self.shot('approx-list')

        # The menu, and edit filled in
        page.goto('/finance/approximations')
        self.press(row.get_by_role('button', name=re.compile('More')))
        self.shot('approx-menu')
        self.press(page.get_by_text('Edit', exact=True).locator('visible=true').first)
        expect(page.locator('[data-xf="amount"]')).to_have_value(re.compile(r'^200'))
        expect(page.locator('[data-xf="category"]')).not_to_have_value('')
        self.save()
        page.wait_for_url(re.compile(r'/finance/approximations$'))

        # Make it real
        self.press(page.get_by_role('link', name='Make it real: Vegetables'))
        amount = page.locator('[data-xf="amount"]')
        expect(amount).to_have_value(re.compile(r'^200'))
        amount.fill('208')
        self.save()
        page.wait_for_url(re.compile(r'/finance/personal-expenses(\?|$)'))
        page.goto('/finance/approximations')
        expect(page.get_by_role('region', name='Made real')).to_contain_text('₹8 more')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            self.shot(f'approx-done-{width}')


    def test_personal_food(self) -> None:
        page = self.page
        page.goto('/food?book=personal&add=1')
        form = page.locator('#food-log-form')
        expect(form.locator('[data-ff="book"]')).to_have_value('personal')
        form.locator('[data-i="name"]').first.fill('Vada pav')
        form.locator('[data-i="amount"]').first.fill('30')
        # A personal item cannot go under a normal expense, so that choice is not there
        modes = form.locator('[data-ff="mode-chips"]')
        expect(modes).not_to_contain_text('Under an expense')
        modes.focus()
        page.keyboard.press('2')
        expect(form.locator('[data-ff="part-wrap"]')).to_be_visible()
        form.locator('[data-ff="part-chips"]').focus()
        page.keyboard.press('1')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            modes.scroll_into_view_if_needed()
            self.shot(f'food-form-{width}')
        self.resize(*self.sizes[0])
        # Paid by somebody else: nothing to ask about my part
        self.pick(form.locator('[data-ff="done-by"]'), 'Grandfather')
        expect(form.locator('[data-ff="part-wrap"]')).to_be_hidden()
        # Normal brings the normal choices back
        form.locator('[data-ff="book-chips"]').focus()
        page.keyboard.press('1')
        expect(modes).to_contain_text('Under an expense')
        expect(form.locator('[data-ff="who-wrap"]')).to_be_hidden()
        page.keyboard.press('2')
        page.keyboard.press('Control+Enter')
        page.wait_for_url(re.compile(r'book=personal'))
        expect(form).to_be_hidden()
        expect(page.locator('main table')).to_contain_text('Vada pav')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            self.shot(f'food-{width}')
        self.press(page.get_by_role('navigation', name='Food & Snacks').get_by_role('link', name='Normal'))
        expect(page.locator('main table')).not_to_contain_text('Vada pav')
        page.goto('/finance/personal-expenses?search=Vada')
        expect(page.locator('main')).to_contain_text('Grandfather')


    def no_limits(self) -> None:
        harness.artisan(harness.state['env'], 'tinker', '--execute', 'App\\Models\\SpendingLimit::query()->delete();')

    def open_limits(self, book: str = 'normal'):
        """Settings, My choices, the rows of this book."""
        page = self.page
        page.goto('/settings#choices')
        form = page.locator('#limits-form')
        tab = form.locator(f'[data-limit-tab="{book}"]')
        self.press(tab)
        return form.locator(f'[data-limit-book="{book}"]')

    def save_limits(self) -> None:
        page = self.page
        self.press(page.locator('#limits-form button[type="submit"]'))
        expect(page.locator('#toast-container')).to_contain_text('Your limits are saved.')

    def add_limit(self, panel, amount: str, period: str = 'month', repeats: str = 'every', category: str = ''):
        self.press(panel.get_by_role('button', name='+ Add a limit'))
        row = panel.locator('[data-limit-row]').last
        row.locator('[data-l="category"]').select_option(category)
        row.locator('[data-l="period"]').select_option(period)
        row.locator('[data-l="repeats"]').select_option(repeats)
        row.locator('[data-l="amount"]').fill(amount)
        return row

    def test_limits_in_settings(self) -> None:
        page = self.page
        self.no_limits()
        panel = self.open_limits()
        # One empty limit is ready. Add makes one more each time, the page does not jump, and empty ones are not saved
        add = panel.get_by_role('button', name='+ Add a limit')
        expect(panel.locator('[data-limit-row]')).to_have_count(1)
        add.scroll_into_view_if_needed()
        for count in (2, 3, 4):
            before = page.evaluate('scrollY')
            self.press(add)
            expect(panel.locator('[data-limit-row]')).to_have_count(count)
            expect(add).to_be_in_viewport()
            self.assertLess(abs(page.evaluate('scrollY') - before), panel.locator('[data-limit-row]').last.bounding_box()['height'] + 5)
        self.press(panel.get_by_role('button', name='Remove').last)
        expect(panel.locator('[data-limit-row]')).to_have_count(3)
        self.save_limits()
        panel = self.open_limits()
        row = panel.locator('[data-limit-row]')
        expect(row).to_have_count(1)
        # With something chosen it is a limit, so its amount is asked for below
        expect(row.locator('[data-l="month"]')).to_be_hidden()
        row.locator('[data-l="repeats"]').select_option('one')
        expect(row.locator('[data-l="month"]')).to_be_visible()
        row.locator('[data-l="period"]').select_option('week')
        expect(row.locator('[data-l="month"]')).to_be_hidden()
        expect(row).to_contain_text('Any day of that week')
        expect(row.locator('[data-l="repeats"] option')).to_have_text(['Every week', 'Only one week'])
        row.locator('[data-l="repeats"]').select_option('every')

        # Missing in this tab while the other one is open: Save goes back to it
        self.press(page.locator('[data-limit-tab="personal"]'))
        expect(panel).to_be_hidden()
        self.press(page.locator('#limits-form button[type="submit"]'))
        expect(panel).to_be_visible()
        expect(panel.locator('.fe-msg:visible')).to_have_count(1)
        row.locator('[data-l="amount"]').fill('900')
        # The next one comes below without the page jumping
        add.scroll_into_view_if_needed()
        before = page.evaluate('scrollY')
        row = self.add_limit(panel, '5000')
        self.assertLess(abs(page.evaluate('scrollY') - before), row.bounding_box()['height'] + 5)
        one = self.add_limit(panel, '8000', repeats='one')
        one.locator('[data-l="month"]').fill('2099-01')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            panel.scroll_into_view_if_needed()
            self.shot(f'limits-settings-{width}')
        self.resize(*self.sizes[0])
        self.save_limits()

        # The same one twice is refused, and both stay as typed
        panel = self.open_limits()
        self.assertEqual(4, panel.locator('[data-limit-row]').count())
        self.add_limit(panel, '7000')
        self.press(page.locator('#limits-form button[type="submit"]'))
        expect(page.locator('#limits-form .fe-msg:visible')).to_have_text('This limit is already above.')
        self.assertEqual(5, panel.locator('[data-limit-row]').count())
        # The empty one, the one that is there twice, and the week
        for _ in range(3):
            self.press(panel.get_by_role('button', name='Remove').last)
        self.save_limits()

        page.goto('/finance/limits')
        now = page.get_by_role('region', name='Left now')
        expect(now).to_contain_text('₹5,000')
        # The last row, the week, was removed
        expect(now).to_contain_text('Every month')
        expect(now).not_to_contain_text('Every week')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            self.shot(f'limits-page-{width}')
        self.resize(*self.sizes[0])
        self.press(page.get_by_role('link', name='Set limits'))
        expect(page.locator('#limits-form')).to_be_visible()
        page.goto('/dashboard')
        expect(page.locator('[data-limits-line="normal"]')).to_contain_text('This month')
        self.assertEqual([], page.evaluate(OVERFLOW))
        self.shot('limits-dashboard')

    def test_the_register_by_payment_type(self) -> None:
        page = self.page
        page.goto('/finance/daily-balances')
        toggle = page.get_by_label('Show by payment type')
        row = page.locator('[data-type-row]').first
        expect(row).to_be_hidden()
        toggle.scroll_into_view_if_needed()
        self.press(toggle)
        expect(row).to_be_visible()
        expect(page.locator('th.reg-flow').first).to_be_hidden()
        # Every day's rows add up to its total
        wrong = page.evaluate('''() => {
            const number = (cell) => Number(cell.textContent.replace(/[^\\d.-]/g, '')) || 0;
            return [...document.querySelectorAll('#table-all-combined tbody tr:not(.reg-type)')].filter((day) => {
                let sum = 0;
                for (let row = day.nextElementSibling; row?.classList.contains('reg-type'); row = row.nextElementSibling) sum += number(row.cells[1]);
                return Math.abs(sum - number(day.cells[1])) > 0.01;
            }).length;
        }''')
        self.assertEqual(0, wrong)
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            self.shot(f'register-by-type-{width}')
        self.resize(*self.sizes[0])
        page.reload()
        expect(row).to_be_visible()
        self.press(toggle)
        expect(row).to_be_hidden()

    def test_limits_for_normal_expenses(self) -> None:
        page = self.page
        page.goto('/finance/expenses/create')
        expect(page.locator('[data-xf="limits"]')).to_be_hidden()
        self.no_limits()
        for book in ('normal', 'personal'):
            panel = self.open_limits(book)
            self.add_limit(panel, '100000')
            self.add_limit(panel, '50000', period='day')
            self.save_limits()

        page.goto('/finance/personal-expenses/create')
        page.locator('[data-xf="amount"]').fill('60000')
        expect(page.locator('[data-xf="limits"]')).to_contain_text(re.compile(r'^Over your limit: ₹[\d,.]+ today'))

        page.goto('/finance/expenses/create')
        line = page.locator('[data-xf="limits"]')
        expect(line).to_contain_text('this month')
        page.locator('[data-xf="amount"]').fill('60000')
        expect(line).to_contain_text(re.compile(r'^Over your limit: ₹[\d,.]+ today'))
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            self.shot(f'limits-form-{width}')
        self.resize(*self.sizes[0])
        page.locator('[data-xf="amount"]').fill('10')
        expect(line).to_contain_text('Left after this')
        # Another month is not in these limits
        page.locator('[data-xf="date"]').fill('2020-01-05')
        expect(line).to_be_hidden()
        page.locator('[data-xf="date"]').focus()
        page.keyboard.press('t')
        expect(line).to_be_visible()

        page.goto('/finance')
        box = page.get_by_role('region', name='My limits')
        expect(box).to_contain_text('left')
        box.scroll_into_view_if_needed()
        self.shot('limits-hub')
        self.assertEqual([], page.evaluate(OVERFLOW))


    def test_category_limits(self) -> None:
        page = self.page
        self.no_limits()
        picked = {}
        for book, amount in (('normal', '100'), ('personal', '200')):
            panel = self.open_limits(book)
            row = self.add_limit(panel, amount)
            picked[book] = row.locator('[data-l="category"]').evaluate(
                "select => { const option = [...select.options].find((item) => item.value && !item.dataset.parentId); return [option.value, option.dataset.name]; }")
            row.locator('[data-l="category"]').select_option(picked[book][0])
            self.save_limits()

        for book, path in (('normal', '/finance/expenses/create'), ('personal', '/finance/personal-expenses/create')):
            page.goto(path)
            line = page.locator('[data-xf="limits"]')
            value, name = picked[book]
            page.locator('[data-xf="amount"]').fill('90000')
            expect(line).not_to_contain_text(f'in {name} this month')
            page.locator('[data-xf="category"]').evaluate(
                "(select, value) => { select.value = value; select.dispatchEvent(new Event('change', { bubbles: true })); }", value)
            expect(line).to_contain_text(re.compile(rf'^Over your limit: .*in {re.escape(name)} this month'))
            for width, height in self.sizes:
                self.resize(width, height)
                self.assertEqual([], page.evaluate(OVERFLOW), width)
                self.shot(f'category-limits-{book}-{width}')
            self.resize(*self.sizes[0])

        page.goto('/finance')
        box = page.get_by_role('region', name='My limits')
        expect(box).to_contain_text('Normal categories')
        expect(box).to_contain_text('Personal categories')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            box.scroll_into_view_if_needed()
            self.shot(f'category-limits-hub-{width}')


    def test_savings_goals(self) -> None:
        page = self.page
        page.goto('/finance/savings')
        self.press(page.get_by_role('button', name='+ Add goal'))
        dialog = page.locator('#rec-goal')
        self.press(dialog.get_by_role('button', name='Save'))
        expect(dialog.locator('.fe-msg:visible')).to_have_count(2)
        dialog.locator('[name="name"]').fill('A new laptop for college')
        dialog.locator('[name="target_amount"]').fill('55000')
        dialog.locator('[name="target_date"]').fill('2099-12-31')
        self.shot('goal-form')
        self.press(dialog.get_by_role('button', name='Save'))
        goals = page.get_by_role('region', name='Goals')
        expect(goals).to_contain_text('a month to make it by')
        self.press(goals.get_by_role('button', name='Add money: A new laptop for college'))
        modal = page.locator('#add-saving-modal')
        expect(modal.locator('[name="goal_or_category"]')).to_have_value('A new laptop for college')
        modal.locator('[name="amount"]').fill('15000')
        modal.locator('[name="source"]').fill('Salary')
        self.press(modal.get_by_role('button', name='Save Deposit'))
        expect(goals).to_contain_text('₹40,000 left')
        for width, height in self.sizes:
            self.resize(width, height)
            self.assertEqual([], page.evaluate(OVERFLOW), width)
            self.shot(f'goals-{width}')
        self.resize(*self.sizes[0])
        self.press(goals.get_by_role('button', name=re.compile('More')))
        self.press(page.get_by_text('Edit', exact=True).locator('visible=true').first)
        expect(dialog.locator('[name="target_date"]')).to_have_value('2099-12-31')
        self.press(dialog.get_by_role('button', name='Save'))
        expect(goals).to_contain_text('₹40,000 left')
        # The same name again is refused, with a message
        self.press(page.get_by_role('button', name='+ Add goal'))
        dialog.locator('[name="name"]').fill('a new laptop FOR college')
        dialog.locator('[name="target_amount"]').fill('5')
        self.press(dialog.get_by_role('button', name='Save'))
        expect(dialog.locator('.fe-msg:visible')).to_have_text('You already have a goal with this name.')


class DesktopMoney(MoneyChecks, unittest.TestCase):
    name = 'desktop'
    sizes = [(1371, 600), (768, 1024), (1024, 768), (1920, 1080)]


class PhoneMoney(MoneyChecks, unittest.TestCase):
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
