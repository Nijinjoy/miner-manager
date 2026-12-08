<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorLoginTest extends TestCase
{
    use RefreshDatabase;

    private function userWith2fa(): array
    {
        $g = new Google2FA;
        $secret = $g->generateSecretKey(32);
        $user = User::factory()->create(['password' => 'correct-horse-battery']);
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();

        return [$user, $secret, $g];
    }

    public function test_password_alone_does_not_log_in_when_2fa_is_enabled(): void
    {
        [$user] = $this->userWith2fa();

        $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-battery'])
            ->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();
    }

    public function test_valid_code_logs_in_and_code_cannot_be_replayed(): void
    {
        [$user, $secret, $g] = $this->userWith2fa();
        $code = $g->getCurrentOtp($secret);

        $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-battery']);
        $this->post('/two-factor-challenge', ['code' => $code])->assertRedirect(route('miners.index'));
        $this->assertAuthenticatedAs($user);

        // Same code again in a new login attempt must fail.
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-battery']);
        $this->post('/two-factor-challenge', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_wrong_code_is_rejected(): void
    {
        [$user] = $this->userWith2fa();

        $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-battery']);
        $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_secret_is_encrypted_at_rest(): void
    {
        [$user, $secret] = $this->userWith2fa();

        $raw = \DB::table('users')->where('id', $user->id)->value('two_factor_secret');
        $this->assertNotSame($secret, $raw);
    }
}
