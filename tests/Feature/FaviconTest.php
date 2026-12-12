<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FaviconTest extends TestCase
{
    use RefreshDatabase;

    private function admin(?array $preferences): User
    {
        $user = User::factory()->create(['preferences' => $preferences]);
        $user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Admin'])->id);

        return $user;
    }

    public function test_pages_use_the_lt_icon_when_no_app_logo_is_set(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('favicon.svg', false);

        $this->actingAs($this->admin(null))->get(route('dashboard'))->assertOk()->assertSee('favicon.svg', false);
    }

    public function test_an_uploaded_app_logo_replaces_the_lt_icon(): void
    {
        $user = $this->admin(['app_logo' => 'https://res.cloudinary.com/demo/image/upload/logos/mine.png']);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('logos/mine.png', false)
            ->assertDontSee('favicon.svg', false);
    }
}
