<?php

namespace Tests\Feature;

use App\Models\Note;
use App\Models\NoteSection;
use App\Models\Role;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\CloudinaryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * My notes first, the limit of pins, moving, photos and the page of one note. Sections and My Day are in QuickRecordTest.
 */
class NoteTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-19 10:00:00');
        $this->user = $this->person('User');
        $this->actingAs($this->user);
    }

    private function person(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->sync([Role::where('name', $role)->sole()->id]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function note(array $values = []): Note
    {
        return Note::create(['user_id' => $this->user->id, 'title' => 'Wifi code', 'content' => 'abc', 'date' => '2026-12-01', ...$values]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function fields(array $values = []): array
    {
        return ['title' => 'Wifi code', 'content' => 'abc', 'date' => '2026-12-01', 'note_section_id' => '', ...$values];
    }

    private function ideas(): NoteSection
    {
        return NoteSection::where(['user_id' => $this->user->id, 'name' => 'Ideas'])->sole();
    }

    public function test_my_notes_opens_first_and_new_notes_go_there(): void
    {
        $this->note(['title' => 'In ideas', 'note_section_id' => $this->ideas()->id]);
        $this->note(['title' => 'My Day', 'content' => 'A calm day', 'is_my_day' => true]);
        $this->post(route('notes.store'), $this->fields(['title' => 'Plain one']))->assertRedirect(route('notes.index', ['tab' => 'normal']));

        $this->get(route('notes.index'))->assertOk()->assertSeeInOrder(['My notes', 'My Day', 'Lessons', 'Ideas', 'All', 'Add section'])
            ->assertSee('Plain one')->assertDontSee('In ideas')->assertDontSee('A calm day');
        $this->get(route('notes.index', ['tab' => 'all']))->assertSee('Plain one')->assertSee('In ideas')->assertSee('A calm day');
        $this->get(route('notes.create'))->assertOk()->assertSee('<option value="" selected>My notes</option>', false);
    }

    public function test_search_looks_in_title_and_text_of_every_section(): void
    {
        $this->note(['title' => 'Shop APP', 'note_section_id' => $this->ideas()->id]);
        $this->note(['title' => 'Second', 'content' => 'An app for lists']);
        $this->note(['title' => 'Third']);

        $this->get(route('notes.index', ['search' => 'app']))->assertSee('Shop APP')->assertSee('Second')->assertDontSee('Third');
    }

    public function test_only_three_notes_are_pinned_until_settings_allow_more(): void
    {
        $pinned = collect(range(1, 3))->map(fn (int $number): Note => $this->note(['title' => "Pin {$number}", 'is_pinned' => true]));
        $note = $this->note();

        $this->post(route('notes.pin', $note))->assertSessionHas('error', 'You already have 3 pinned. Unpin a note first, or allow more in Settings.');
        $this->assertFalse($note->refresh()->is_pinned);
        // Saved, only without the pin
        $this->post(route('notes.store'), $this->fields(['title' => 'New one', 'is_pinned' => '1']))
            ->assertSessionHas('success', 'Saved, but not pinned. You already have 3 pinned. Unpin a note first, or allow more in Settings.');
        $this->assertFalse(Note::where('title', 'New one')->sole()->is_pinned);
        $this->put(route('notes.update', $note), $this->fields(['title' => 'Changed', 'is_pinned' => '1']));
        $this->assertSame(['Changed', false], [$note->refresh()->title, $note->is_pinned]);
        // One that is pinned already stays so when it is edited
        $this->put(route('notes.update', $pinned[0]), $this->fields(['title' => 'Pin 1', 'is_pinned' => '1']))->assertSessionHas('success', 'Note saved.');
        $this->assertTrue($pinned[0]->refresh()->is_pinned);

        $this->post(route('notes.pin', $pinned[0]));
        $this->post(route('notes.pin', $note))->assertSessionMissing('error');
        $this->assertTrue($note->refresh()->is_pinned);

        $this->post(route('settings.choices'), ['my_part' => 'ask', 'note_pins' => 4])->assertSessionHasNoErrors();
        $this->post(route('notes.pin', $pinned[0]))->assertSessionMissing('error');
        $this->assertTrue($pinned[0]->refresh()->is_pinned);
    }

    public function test_pins_of_other_people_do_not_count_and_the_setting_is_one_to_ten(): void
    {
        $other = $this->person('User');
        foreach (range(1, 3) as $number) {
            $this->note(['user_id' => $other->id, 'is_pinned' => true]);
        }
        $note = $this->note();
        $this->post(route('notes.pin', $note))->assertSessionMissing('error');
        $this->assertTrue($note->refresh()->is_pinned);

        foreach ([0, 11, 'many', ''] as $number) {
            $this->post(route('settings.choices'), ['my_part' => 'ask', 'note_pins' => $number])->assertSessionHasErrors('note_pins');
        }
        $this->post(route('settings.choices'), ['my_part' => 'ask', 'note_pins' => 10])->assertSessionHasNoErrors();
        $this->assertSame(10, UserSetting::getFor($this->user->id, UserSetting::NOTE_PINS));
        $this->get(route('settings.index'))->assertOk()->assertSee('<option value="10" selected>10</option>', false);
    }

    public function test_a_note_has_its_own_page_and_moves_from_there(): void
    {
        $note = $this->note(['content' => "First\nSecond"]);
        $this->get(route('notes.index'))->assertSee(route('notes.show', $note));
        $this->get(route('notes.show', $note))->assertOk()->assertSee("First\nSecond")->assertSee('Tue, 01 Dec 2026')->assertSee(route('notes.move', $note));

        $this->post(route('notes.move', $note), ['note_section_id' => $this->ideas()->id])->assertSessionHas('success', 'Moved to Ideas.');
        $this->assertSame($this->ideas()->id, $note->refresh()->note_section_id);
        $this->post(route('notes.move', $note), ['note_section_id' => ''])->assertSessionHas('success', 'Moved to My notes.');
        $this->assertNull($note->refresh()->note_section_id);
        $theirs = NoteSection::where('user_id', $this->person('User')->id)->first();
        $this->post(route('notes.move', $note), ['note_section_id' => $theirs->id])->assertSessionHasErrors('note_section_id');
    }

    public function test_a_page_of_my_day_cannot_be_moved(): void
    {
        $day = $this->note(['title' => 'My Day', 'is_my_day' => true]);
        $this->get(route('notes.show', $day))->assertOk()->assertDontSee(route('notes.move', $day));
        $this->post(route('notes.move', $day), ['note_section_id' => $this->ideas()->id])->assertForbidden();
        $this->put(route('notes.update', $day), $this->fields(['note_section_id' => $this->ideas()->id]))->assertForbidden();
        $this->assertNull($day->refresh()->note_section_id);
    }

    public function test_notes_of_another_person_are_closed(): void
    {
        $note = $this->note();
        $this->actingAs($this->person('User'));
        $this->get(route('notes.show', $note))->assertForbidden();
        $this->post(route('notes.move', $note), ['note_section_id' => ''])->assertForbidden();

        $this->actingAs($this->person('Viewer'))->post(route('notes.move', $note), ['note_section_id' => ''])->assertForbidden();
    }

    public function test_several_photos_and_the_old_one_stays(): void
    {
        $this->mock(CloudinaryService::class)->shouldReceive('upload')->times(3)->andReturn('notes/a.jpg', 'notes/b.jpg', 'notes/c.jpg');
        $photo = fn (string $name): UploadedFile => UploadedFile::fake()->image($name);

        $this->post(route('notes.store'), $this->fields(['title' => 'With photos', 'images' => [$photo('1.jpg'), $photo('2.jpg')]]))->assertSessionHasNoErrors();
        $note = Note::where('title', 'With photos')->sole();
        $this->assertCount(2, $note->imageUrls());

        $old = $this->note(['image_path' => 'notes/old.jpg']);
        $this->put(route('notes.update', $old), $this->fields(['images' => [$photo('3.jpg')]]))->assertSessionHasNoErrors();
        $old = Note::find($old->id);
        $this->assertCount(2, $old->imageUrls());
        $this->assertStringContainsString('old.jpg', $old->imageUrls()[0]);
        $this->get(route('notes.show', $old))->assertOk()->assertSee('old.jpg', false)->assertSee('c.jpg', false);
        $this->put(route('notes.update', $old), $this->fields(['remove_attachment_ids' => [$old->attachments->sole()->id]]));
        $this->assertCount(1, Note::find($old->id)->imageUrls());

        $this->post(route('notes.store'), $this->fields(['images' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]]))->assertSessionHasErrors('images.0');

        $note->delete();
        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_the_notes_of_a_deleted_section_go_where_i_say(): void
    {
        $lessons = NoteSection::where(['user_id' => $this->user->id, 'name' => 'Lessons'])->sole();
        $note = $this->note(['note_section_id' => $this->ideas()->id]);
        $other = $this->note();

        $this->get(route('notes.index', ['tab' => $this->ideas()->id]))->assertOk()->assertSeeInOrder(['Move its notes to My notes', 'Move its notes to Lessons', 'Delete its 1 note too']);
        $theirs = NoteSection::create(['user_id' => $this->person('User')->id, 'name' => 'Theirs']);
        $this->delete(route('note-sections.destroy', $this->ideas()), ['notes' => $theirs->id])->assertSessionHasErrors('notes');
        $this->delete(route('note-sections.destroy', $this->ideas()), ['notes' => $lessons->id])->assertRedirect(route('notes.index', ['tab' => $lessons->id]));
        $this->assertSame($lessons->id, $note->fresh()->note_section_id);

        // Nothing picked: My notes
        $this->delete(route('note-sections.destroy', $lessons))->assertSessionHasNoErrors();
        $this->assertNull($note->fresh()->note_section_id);

        $section = NoteSection::create(['user_id' => $this->user->id, 'name' => 'Old']);
        $note->update(['note_section_id' => $section->id]);
        $this->delete(route('note-sections.destroy', $section), ['notes' => 'delete'])->assertSessionHas('success', 'Section Old deleted. Its note is deleted too.');
        $this->assertModelMissing($note);
        $this->assertModelExists($other);
    }
}
