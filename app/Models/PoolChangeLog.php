<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only audit record. Rows can be created but never updated or deleted
 * through Eloquent. (For real tamper-resistance, also ship these rows to an
 * external log store; see README.)
 */
class PoolChangeLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'miner_id', 'user_id', 'old_pool_url', 'new_pool_url', 'ip_address', 'user_agent',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function miner(): BelongsTo
    {
        return $this->belongsTo(Miner::class);
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries are immutable.'));
        static::deleting(fn () => throw new LogicException('Audit log entries are immutable.'));
    }
}
