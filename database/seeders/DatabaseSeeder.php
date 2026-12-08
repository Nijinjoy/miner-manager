<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo data so the UI isn't empty on first run.
 * Log in with demo@example.com / demo-password-123. For local use only.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'demo@example.com'],
            ['name' => 'Demo User', 'password' => 'demo-password-123'],
        );

        if ($user->miners()->exists()) {
            return;
        }

        $user->miners()->createMany([
            ['name' => 'Antminer S19 #1', 'ip_address' => '192.168.1.50', 'pool_url' => 'stratum+ssl://btc.example-pool.com:443', 'worker_name' => 'demo.rig1'],
            ['name' => 'Antminer S19 #2', 'ip_address' => '192.168.1.51', 'pool_url' => 'stratum+tcp://btc.example-pool.com:3333', 'worker_name' => 'demo.rig2'],
            ['name' => 'Whatsminer M30S', 'ip_address' => '192.168.1.60', 'pool_url' => 'stratum+tcp://eu.other-pool.org:25', 'worker_name' => 'demo.rig3'],
        ]);
    }
}
