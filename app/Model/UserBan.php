<?php

namespace App\Model;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Columns are listed because the release migration creates this table in a helper Larastan does not read.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $banned_by
 * @property string $reason
 * @property string|null $policy_reference
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property \Illuminate\Support\Carbon|null $lifted_at
 * @property int|null $lifted_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class UserBan extends Model
{
    protected $fillable = ['user_id', 'banned_by', 'reason', 'policy_reference', 'expires_at', 'lifted_at', 'lifted_by'];

    protected $casts = ['expires_at' => 'datetime', 'lifted_at' => 'datetime'];

    /** @param Builder<UserBan> $query
     * @return Builder<UserBan>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('lifted_at')->where(function (Builder $query): void {
            $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
        });
    }

    public function getStatusAttribute(): string
    {
        if ($this->lifted_at) {
            return 'lifted';
        }

        return $this->expires_at && !$this->expires_at->isFuture() ? 'expired' : 'active';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function bannedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'banned_by');
    }

    /** @return BelongsTo<User, $this> */
    public function liftedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lifted_by');
    }
}
