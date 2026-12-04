<?php

namespace App\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $request_key
 * @property string $type
 * @property string $area
 * @property string $provider
 * @property string $model
 * @property string $prompt
 * @property array $options
 * @property string|null $reference_id
 * @property string|null $reference_fingerprint
 * @property string|null $provider_request_id
 * @property string|null $result_url
 * @property string|null $attachment_id
 * @property string $status
 * @property bool $quota_reserved
 * @property string|null $lease_token
 * @property \Carbon\CarbonInterface|null $lease_until
 * @property \Carbon\CarbonInterface|null $next_check_at
 * @property \Carbon\CarbonInterface|null $started_at
 * @property \Carbon\CarbonInterface|null $completed_at
 * @property int $attempts
 * @property string|null $error_code
 * @property \Carbon\CarbonInterface|null $created_at
 * @property \Carbon\CarbonInterface|null $updated_at
 */
class AiMediaGeneration extends Model
{
    public const STATUS_QUEUED = 'queued';
    public const STATUS_SUBMITTING = 'submitting';
    public const STATUS_GENERATING = 'generating';
    public const STATUS_IMPORTING = 'importing';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_READY = 'ready';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_UNCERTAIN = 'uncertain';
    public const ACTIVE_STATUSES = [
        self::STATUS_QUEUED,
        self::STATUS_SUBMITTING,
        self::STATUS_GENERATING,
        self::STATUS_IMPORTING,
        self::STATUS_PROCESSING,
    ];
    public const TERMINAL_STATUSES = [
        self::STATUS_READY,
        self::STATUS_FAILED,
        self::STATUS_CANCELLED,
        self::STATUS_UNCERTAIN,
    ];

    protected $fillable = [
        'user_id', 'request_key', 'type', 'area', 'provider', 'model', 'prompt',
        'options', 'reference_id', 'reference_fingerprint', 'provider_request_id',
        'result_url', 'attachment_id', 'status', 'quota_reserved', 'lease_token',
        'lease_until', 'next_check_at', 'started_at', 'completed_at', 'attempts',
        'error_code',
    ];

    protected $hidden = [
        'prompt', 'options', 'result_url', 'provider_request_id', 'lease_token',
        'reference_fingerprint',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'prompt' => 'encrypted',
        'options' => 'array',
        'result_url' => 'encrypted',
        'quota_reserved' => 'boolean',
        'lease_until' => 'datetime',
        'next_check_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'attempts' => 'integer',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Attachment, $this> */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Attachment::class);
    }

    /** @return BelongsTo<Attachment, $this> */
    public function reference(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'reference_id');
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }
}
