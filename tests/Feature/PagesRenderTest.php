<?php

namespace Tests\Feature;

use App\Models\Miner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagesRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_pages_render(): void
    {
        $this->get('/login')->assertOk()->assertSee('Log in');
        $this->get('/register')->assertOk()->assertSee('Create account');
    }

    public function test_miners_page_shows_only_my_miners(): void
    {
        $me = User::factory()->create();
        Miner::factory()->for($me)->create(['name' => 'Mine-1']);
        Miner::factory()->create(['name' => 'Someone-Elses']);

        $this->actingAs($me)->get('/miners')->assertOk()->assertSee('Mine-1')->assertDontSee('Someone-Elses');
    }

    public function test_profile_and_2fa_setup_pages_render(): void
    {
        $me = User::factory()->create();
        $this->actingAs($me)->get('/profile')->assertOk();
        $this->actingAs($me)->get('/two-factor')->assertOk()->assertSee('<svg', false);
    }
}
