<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_flash_success_is_shared(): void
    {
        Route::middleware('web')->get('/_test/flash', fn () => redirect('/profile')->with('success', 'Saved'));

        $this->actingAs(User::factory()->create())
            ->followingRedirects()
            ->get('/_test/flash')
            ->assertInertia(fn ($page) => $page->where('flash.success', 'Saved')->where('flash.error', null));
    }

    public function test_flash_error_is_shared(): void
    {
        Route::middleware('web')->get('/_test/flash-error', fn () => redirect('/profile')->with('error', 'Nope'));

        $this->actingAs(User::factory()->create())
            ->followingRedirects()
            ->get('/_test/flash-error')
            ->assertInertia(fn ($page) => $page->where('flash.error', 'Nope'));
    }

    public function test_profile_page_uses_admin_layout_props(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/profile')
            ->assertInertia(fn ($page) => $page->component('Profile/Edit')->has('auth.user'));
    }
}
