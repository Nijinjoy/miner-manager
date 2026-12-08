<?php

namespace App\Policies;

use App\Models\Miner;
use App\Models\User;

class MinerPolicy
{
    public function update(User $user, Miner $miner): bool
    {
        // Strict comparison on ints: a user may only touch their own miners.
        return $miner->user_id === $user->id;
    }
}
