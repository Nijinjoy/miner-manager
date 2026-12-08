<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class MinerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => 'S19-'.fake()->unique()->numberBetween(1, 9999),
            'ip_address' => fake()->localIpv4(),
            'pool_url' => 'stratum+tcp://pool.example.com:3333',
            'worker_name' => 'rig.'.fake()->numberBetween(1, 99),
        ];
    }
}
