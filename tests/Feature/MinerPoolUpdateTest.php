<?php

namespace Tests\Feature;

use App\Models\Miner;
use App\Models\PoolChangeLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MinerPoolUpdateTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_POOL = 'stratum+ssl://new-pool.example.com:4444';

    public function test_user_cannot_change_another_users_miner(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create(['pool_url' => 'stratum+tcp://legit.example.com:3333']);

        $this->actingAs($attacker)
            ->patch(route('miners.pool.update', $miner), ['pool_url' => 'stratum+tcp://attacker.example.com:3333'])
            ->assertForbidden();

        $this->assertSame('stratum+tcp://legit.example.com:3333', $miner->fresh()->pool_url);
        $this->assertDatabaseCount('pool_change_logs', 0);
    }

    public function test_owner_can_change_pool_and_it_is_audited(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create(['pool_url' => 'stratum+tcp://old.example.com:3333']);

        $this->actingAs($owner)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->patch(route('miners.pool.update', $miner), ['pool_url' => self::NEW_POOL])
            ->assertRedirect(route('miners.index'));

        $this->assertSame(self::NEW_POOL, $miner->fresh()->pool_url);
        $this->assertDatabaseHas('pool_change_logs', [
            'miner_id' => $miner->id,
            'user_id' => $owner->id,
            'old_pool_url' => 'stratum+tcp://old.example.com:3333',
            'new_pool_url' => self::NEW_POOL,
            'ip_address' => '203.0.113.7',
        ]);
    }

    public function test_only_pool_url_can_be_changed_through_this_endpoint(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create(['worker_name' => 'rig.1']);

        $this->actingAs($owner)->patch(route('miners.pool.update', $miner), [
            'pool_url' => self::NEW_POOL,
            'worker_name' => 'hacked',
            'user_id' => $other->id,
        ]);

        $miner->refresh();
        $this->assertSame('rig.1', $miner->worker_name);
        $this->assertSame($owner->id, $miner->user_id);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $miner = Miner::factory()->create();

        $this->patch(route('miners.pool.update', $miner), ['pool_url' => self::NEW_POOL])
            ->assertRedirect(route('login'));
    }

    public function test_missing_miner_returns_404(): void
    {
        $this->actingAs(User::factory()->create())
            ->patch('/miners/999999/pool', ['pool_url' => self::NEW_POOL])
            ->assertNotFound();
    }

    #[DataProvider('invalidPoolUrls')]
    public function test_invalid_pool_urls_are_rejected(string $url): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create();
        $before = $miner->pool_url;

        $this->actingAs($owner)
            ->patch(route('miners.pool.update', $miner), ['pool_url' => $url])
            ->assertSessionHasErrors('pool_url', null, 'pool');

        $this->assertSame($before, $miner->fresh()->pool_url);
    }

    public static function invalidPoolUrls(): array
    {
        return [
            'http scheme' => ['http://pool.example.com:3333'],
            'no port' => ['stratum+tcp://pool.example.com'],
            'no scheme' => ['pool.example.com:3333'],
            'credentials in url' => ['stratum+tcp://user:pass@pool.example.com:3333'],
            'javascript' => ['javascript:alert(1)'],
            'whitespace' => ["stratum+tcp://pool.example.com:3333\nX-Injected: 1"],
            'port out of range' => ['stratum+tcp://pool.example.com:70000'],
            'query string' => ['stratum+tcp://pool.example.com:3333?x=1'],
        ];
    }

    public function test_valid_pool_urls_are_accepted(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create();

        foreach (['stratum+tcp://pool.example.com:3333', 'stratum+ssl://10.0.0.5:443', 'STRATUM+TCP://eu.pool.example.org:25'] as $url) {
            $this->actingAs($owner)
                ->patch(route('miners.pool.update', $miner), ['pool_url' => $url])
                ->assertSessionHasNoErrors();

            $this->assertSame($url, $miner->fresh()->pool_url);
        }
    }

    public function test_pool_update_endpoint_is_rate_limited(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create();

        for ($i = 1; $i <= 10; $i++) {
            $this->actingAs($owner)
                ->patch(route('miners.pool.update', $miner), ['pool_url' => "stratum+tcp://pool{$i}.example.com:3333"])
                ->assertRedirect();
        }

        $this->actingAs($owner)
            ->patch(route('miners.pool.update', $miner), ['pool_url' => self::NEW_POOL])
            ->assertStatus(429);
    }

    public function test_audit_log_rows_cannot_be_edited(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create();
        $this->actingAs($owner)->patch(route('miners.pool.update', $miner), ['pool_url' => self::NEW_POOL]);

        $this->expectException(\LogicException::class);
        PoolChangeLog::first()->update(['new_pool_url' => 'stratum+tcp://covered-up.example.com:1']);
    }

    public function test_store_assigns_miner_to_logged_in_user_even_if_user_id_is_posted(): void
    {
        $me = User::factory()->create();
        $victim = User::factory()->create();

        $this->actingAs($me)->post(route('miners.store'), [
            'name' => 'Rig A',
            'ip_address' => '192.168.1.50',
            'pool_url' => 'stratum+tcp://pool.example.com:3333',
            'worker_name' => 'rig.a',
            'user_id' => $victim->id,
        ])->assertRedirect(route('miners.index'));

        $this->assertDatabaseHas('miners', ['name' => 'Rig A', 'user_id' => $me->id]);
        $this->assertSame(0, $victim->miners()->count());
    }
}
