<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Miner extends Model
{
    use HasFactory;

    // user_id is NOT fillable: ownership comes from the authenticated user,
    // never from the request body.
    protected $fillable = ['name', 'ip_address', 'pool_url', 'worker_name'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function poolChanges(): HasMany
    {
        return $this->hasMany(PoolChangeLog::class);
    }
}
