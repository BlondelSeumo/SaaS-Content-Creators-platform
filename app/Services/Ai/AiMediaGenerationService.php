<?php

namespace App\Services\Ai;

use App\Jobs\ProcessAiMediaGenerationJob;
use App\Model\AiMediaGeneration;
use App\Model\Attachment;
use App\Model\AttachmentTranscoding;
use App\Model\User;
use App\Providers\AttachmentServiceProvider;
use App\Services\Ai\Exceptions\AiMediaProviderException;
use App\Services\CreatorAccessService;
use App\Services\Media\AttachmentTranscodingService;
use App\Services\Queue\QueueRuntimeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class AiMediaGenerationService
{
    public function __construct(
        protected AiMediaConfiguration $configuration,
        protected AiManager $ai,
        protected AiMediaFileImporter $files,
        protected AttachmentTranscodingService $transcoding,
        protected QueueRuntimeService $runtime,
    ) {
    }

    public function create(User $user, array $input): AiMediaGeneration
    {
        abort_unless($this->configuration->isEligible($user), 403, app(CreatorAccessService::class)->restrictionMessage($user));
        $data = Validator::make($input, [
            'request_key' => ['required', 'string', 'max:64', 'regex:/\A[a-zA-Z0-9_-]{16,64}\z/'],
            'type' => ['required', Rule::in(['image', 'video'])],
            'area' => ['required', Rule::in(AiMediaConfiguration::AREAS)],
            'prompt' => ['required', 'string', 'max:2000'],
            'aspect_ratio' => ['required', Rule::in(AiMediaConfiguration::FORMATS)],
            'duration' => ['nullable', 'required_if:type,video', 'integer', Rule::in(AiMediaConfiguration::DURATIONS)],
            'reference_id' => ['nullable', 'string', 'regex:/\A(?:[a-f0-9]{32}|[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})\z/i'],
        ])->validate();
        $data['prompt'] = trim($data['prompt']);
        if ($data['prompt'] === '') $this->invalid(__('Enter a prompt.'));
        $inputHash = hash('sha256', json_encode([
            $data['type'], $data['area'], $data['prompt'], $data['aspect_ratio'],
            $data['type'] === 'video' ? (int) $data['duration'] : null, $data['reference_id'] ?? null,
        ], JSON_THROW_ON_ERROR));

        $generation = DB::transaction(function () use ($user, $data, $inputHash): AiMediaGeneration {
            $owner = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($previous = AiMediaGeneration::query()->where('user_id', $owner->id)->where('request_key', $data['request_key'])->first()) {
                if (($previous->options['input_hash'] ?? '') !== $inputHash) {
                    $this->invalid(__('This request was already used for different generation options.'));
                }
                return $previous;
            }
            abort_unless($this->configuration->canCreate($owner, $data['area']), 403, __('Media generation is unavailable.'));
            if (!$this->configuration->typeEnabled($data['type'])
                || !$this->configuration->modelSupported($data['type'], $this->configuration->model($data['type']))
                || !getSetting('ai.xai_api_key')) {
                $this->invalid(__('This generation option is currently unavailable.'));
            }
            if (AiMediaGeneration::query()->where('user_id', $owner->id)->whereIn('status', AiMediaGeneration::ACTIVE_STATUSES)->count() >= $this->configuration->maxActive()) {
                $this->invalid(__('Wait for your current generation to finish.'));
            }
            if ($this->remaining($owner)[$data['type']] < 1) $this->invalid(__('Your daily generation allowance has been used.'));
            if ($data['type'] === 'video' && !in_array((int) $data['duration'], $this->configuration->durations($data['area']), true)) {
                $this->invalid(__('Video is too long.'));
            }
            $reference = !empty($data['reference_id']) ? $this->files->reference((int) $owner->id, $data['reference_id']) : null;

            return AiMediaGeneration::query()->create([
                'user_id' => $owner->id, 'request_key' => $data['request_key'], 'type' => $data['type'],
                'area' => $data['area'], 'provider' => 'xai', 'model' => $this->configuration->model($data['type']),
                'prompt' => $data['prompt'], 'reference_id' => $reference?->id,
                'reference_fingerprint' => $reference ? $this->files->referenceFingerprint($reference) : null,
                'options' => [
                    'aspect_ratio' => $data['aspect_ratio'], 'duration' => $data['type'] === 'video' ? (int) $data['duration'] : null,
                    'has_reference' => $reference !== null, 'input_hash' => $inputHash,
                    'output_id' => str_replace('-', '', (string) Str::uuid()),
                    'credential_fingerprint' => $this->credentialFingerprint(),
                ],
                'status' => AiMediaGeneration::STATUS_QUEUED, 'quota_reserved' => true, 'next_check_at' => now(),
            ]);
        }, 3);
        if ($generation->wasRecentlyCreated) $this->dispatch($generation);

        return $generation;
    }

    public function remaining(User $user): array
    {
        $used = AiMediaGeneration::query()->where('user_id', $user->id)->where('quota_reserved', true)
            ->where('created_at', '>=', now()->startOfDay())->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type');

        return [
            'image' => max(0, $this->configuration->dailyLimit('image') - (int) ($used['image'] ?? 0)),
            'video' => max(0, $this->configuration->dailyLimit('video') - (int) ($used['video'] ?? 0)),
        ];
    }

    public function shouldRun(): bool
    {
        return Schema::hasTable('ai_media_generations')
            && AiMediaGeneration::query()->whereIn('status', AiMediaGeneration::ACTIVE_STATUSES)->exists();
    }

    public function processDue(int $limit = 5, int $seconds = 40): int
    {
        $deadline = microtime(true) + max(1, min(50, $seconds));
        $ids = $this->due()->limit(max(1, min(20, $limit)))->pluck('id');
        $count = 0;
        foreach ($ids as $id) {
            if (microtime(true) >= $deadline) break;
            $this->process((int) $id);
            $count++;
        }

        return $count;
    }

    /**
     * Without a queue worker, the creator's own dialog requests (create, open, status check, retry) move
     * their due work forward, the same way Inline uploads encode inside the upload request. A step runs
     * only when due and under the row lease, so extra requests or tabs never repeat a provider call.
     * Cron, when set up, keeps advancing work after the dialog closes.
     */
    public function advanceFor(User $owner, ?int $generationId = null): void
    {
        if ($this->runtime->usesWorker()) return;
        $ids = $this->due()->where('user_id', $owner->id)
            ->when($generationId !== null, fn ($query) => $query->whereKey($generationId))
            ->limit(3)->pluck('id');
        foreach ($ids as $id) {
            try {
                $this->process((int) $id);
            } catch (Throwable $exception) {
                // The creator still gets the saved status; the lease lets a later check or cron recover the step.
                report($exception);
            }
        }
    }

    /** @return Builder<AiMediaGeneration> */
    private function due(): Builder
    {
        return AiMediaGeneration::query()->whereIn('status', AiMediaGeneration::ACTIVE_STATUSES)
            ->where(fn ($query) => $query->whereNull('next_check_at')->orWhere('next_check_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('lease_until')->orWhere('lease_until', '<=', now()))
            ->orderBy('id');
    }

    public function process(int $id): void
    {
        $generation = DB::transaction(function () use ($id): ?AiMediaGeneration {
            $row = AiMediaGeneration::query()->whereKey($id)->lockForUpdate()->first();
            if (!$row || $row->isTerminal() || $row->lease_until?->isFuture() || $row->next_check_at?->isFuture()) return null;
            if ($row->status === AiMediaGeneration::STATUS_SUBMITTING) {
                // A lost response must never cause another potentially billable submission.
                $row->update(['status' => AiMediaGeneration::STATUS_UNCERTAIN, 'error_code' => 'submission_uncertain',
                    'completed_at' => now(), 'lease_token' => null, 'lease_until' => null]);
                return null;
            }
            $claim = [
                'lease_token' => Str::random(40), 'lease_until' => now()->addMinutes(20),
                'status' => $row->status === AiMediaGeneration::STATUS_QUEUED ? AiMediaGeneration::STATUS_SUBMITTING : $row->status,
                'started_at' => $row->started_at ?? now(), 'attempts' => $row->attempts + 1,
            ];
            if ($row->status === AiMediaGeneration::STATUS_IMPORTING && !$row->attachment_id && empty($row->options['output_imported'])) {
                // Uncommitted file paths belong to one lease. Cleanup from an expired
                // importer must never delete files published by its replacement.
                $claim['options'] = array_merge($row->options, ['output_id' => str_replace('-', '', (string) Str::uuid())]);
            }
            $row->update($claim);
            return $row;
        }, 3);
        if (!$generation) return;

        if ($generation->status === AiMediaGeneration::STATUS_SUBMITTING) {
            $this->submit($generation);
        } elseif ($generation->status === AiMediaGeneration::STATUS_GENERATING) {
            $this->poll($generation);
        } elseif ($generation->status === AiMediaGeneration::STATUS_IMPORTING) {
            $this->import($generation);
        } elseif ($generation->status === AiMediaGeneration::STATUS_PROCESSING) {
            $this->finishProcessing($generation);
        }
        $fresh = $generation->fresh();
        if ($fresh && !$fresh->isTerminal()) $this->dispatch($fresh, true);
    }

    private function submit(AiMediaGeneration $generation): void
    {
        $owner = User::query()->find($generation->user_id);
        if (!$this->configuration->canCreate($owner, $generation->area) || !$this->configuration->typeEnabled($generation->type)) {
            $this->complete($generation, AiMediaGeneration::STATUS_CANCELLED, 'generation_disabled', true);
            return;
        }
        if (!$this->credentialsMatch($generation)) {
            $this->complete($generation, AiMediaGeneration::STATUS_FAILED, 'credentials_changed', true);
            return;
        }
        try {
            $reference = $this->files->referenceData($generation);
        } catch (Throwable) {
            $this->complete($generation, AiMediaGeneration::STATUS_FAILED, 'reference_unavailable', true);
            return;
        }
        try {
            $requestId = $this->ai->mediaProvider($generation->provider)->submitMedia(
                $generation->type,
                $generation->model,
                $generation->prompt,
                $generation->options,
                $reference,
            );
            $this->updateLeased($generation, ['provider_request_id' => $requestId, 'status' => AiMediaGeneration::STATUS_GENERATING,
                'next_check_at' => now()->addSeconds(15), 'lease_token' => null, 'lease_until' => null, 'error_code' => null]);
        } catch (AiMediaProviderException $exception) {
            $this->complete(
                $generation,
                $exception->submissionRejected ? AiMediaGeneration::STATUS_FAILED : AiMediaGeneration::STATUS_UNCERTAIN,
                $exception->submissionRejected ? 'provider_rejected' : 'submission_uncertain',
                $exception->submissionRejected
            );
        } catch (Throwable) {
            $this->complete($generation, AiMediaGeneration::STATUS_UNCERTAIN, 'submission_uncertain');
        }
    }

    private function poll(AiMediaGeneration $generation): void
    {
        if (!$this->credentialsMatch($generation)) {
            $this->complete($generation, AiMediaGeneration::STATUS_FAILED, 'credentials_changed');
            return;
        }
        if (!$generation->provider_request_id || $generation->started_at?->lt(now()->subDay())) {
            $this->complete($generation, AiMediaGeneration::STATUS_FAILED, 'provider_expired');
            return;
        }
        try {
            $result = $this->ai->mediaProvider($generation->provider)->pollMedia($generation->type, $generation->provider_request_id);
        } catch (AiMediaProviderException $exception) {
            // Only outages, rate limits and malformed responses are worth checking again.
            if ($exception->errorCode === 'provider_access_denied') {
                // Revoked key or exhausted credit: retryable once the administrator fixes the account.
                $this->complete($generation, AiMediaGeneration::STATUS_FAILED, 'credentials_changed');
            } elseif ($exception->errorCode === 'provider_not_found') {
                $this->complete($generation, AiMediaGeneration::STATUS_FAILED, 'provider_expired');
            } elseif (in_array($exception->errorCode, ['provider_rejected', 'invalid_provider_request'], true)) {
                $this->complete($generation, AiMediaGeneration::STATUS_FAILED, 'provider_failed');
            } else {
                $this->reschedule($generation, 'provider_unavailable');
            }
            return;
        } catch (Throwable) {
            $this->reschedule($generation, 'provider_unavailable');
            return;
        }
        if ($result->status === 'pending') {
            $this->reschedule($generation);
        } elseif ($result->status === 'ready' && $result->url) {
            $values = ['result_url' => $result->url, 'status' => AiMediaGeneration::STATUS_IMPORTING];
            if (!$generation->attachment_id && empty($generation->options['output_imported'])) {
                $values['options'] = array_merge($generation->options, ['output_id' => str_replace('-', '', (string) Str::uuid())]);
            }
            if ($this->updateLeased($generation, $values)) {
                $this->import($generation->fresh());
            }
        } else {
            $this->complete($generation, AiMediaGeneration::STATUS_FAILED, $result->status === 'expired' ? 'provider_expired' : 'provider_failed');
        }
    }

    private function import(AiMediaGeneration $generation): void
    {
        if (!empty($generation->options['output_imported']) && !$generation->attachment_id) {
            $this->complete($generation, AiMediaGeneration::STATUS_FAILED, 'output_deleted');
            return;
        }
        try {
            $asset = $this->files->import($generation);
            if ($this->updateLeased($generation, ['attachment_id' => $asset->id, 'status' => AiMediaGeneration::STATUS_PROCESSING])) {
                $this->finishProcessing($generation->fresh());
            }
        } catch (Throwable) {
            $this->complete($generation, AiMediaGeneration::STATUS_FAILED, 'import_failed');
        }
    }

    private function finishProcessing(AiMediaGeneration $generation): void
    {
        $asset = $generation->attachment_id ? Attachment::query()->with('transcoding')->find($generation->attachment_id) : null;
        if (!$asset || (int) $asset->user_id !== (int) $generation->user_id) {
            $this->complete($generation, AiMediaGeneration::STATUS_FAILED, 'output_deleted');
        } elseif ($asset->transcoding && $asset->transcoding->status !== AttachmentTranscoding::STATUS_COMPLETED) {
            if (in_array($asset->transcoding->status, [AttachmentTranscoding::STATUS_FAILED, AttachmentTranscoding::STATUS_CANCELLED], true)) {
                $this->complete($generation, AiMediaGeneration::STATUS_FAILED, 'processing_failed');
            } else {
                $this->reschedule($generation);
            }
        } elseif ($generation->type === 'video' && $this->configuration->maxVideoSeconds($generation->area) > 0
            && (($asset->length && $asset->length > $this->configuration->maxVideoSeconds($generation->area))
                || (!$asset->length && AttachmentServiceProvider::requiresVerifiedVideoDuration($asset)))) {
            $this->complete($generation, AiMediaGeneration::STATUS_FAILED, 'invalid_output');
        } else {
            $this->complete($generation, AiMediaGeneration::STATUS_READY);
        }
    }

    public function cancel(AiMediaGeneration $generation): AiMediaGeneration
    {
        return DB::transaction(function () use ($generation): AiMediaGeneration {
            $row = AiMediaGeneration::query()->whereKey($generation->id)->lockForUpdate()->firstOrFail();
            if (in_array($row->status, [AiMediaGeneration::STATUS_QUEUED, AiMediaGeneration::STATUS_GENERATING, AiMediaGeneration::STATUS_UNCERTAIN], true)) {
                $row->update(['quota_reserved' => $row->status === AiMediaGeneration::STATUS_QUEUED ? false : $row->quota_reserved,
                    'status' => AiMediaGeneration::STATUS_CANCELLED, 'completed_at' => now(), 'lease_token' => null, 'lease_until' => null]);
            } elseif (!in_array($row->status, [AiMediaGeneration::STATUS_CANCELLED, AiMediaGeneration::STATUS_FAILED], true)) {
                $this->invalid(__('This generation has already started importing and cannot be cancelled.'));
            }
            return $row;
        }, 3);
    }

    public function retry(AiMediaGeneration $generation): AiMediaGeneration
    {
        $generation = DB::transaction(function () use ($generation): AiMediaGeneration {
            // Share create()'s lock order so recovery cannot bypass the per-user cap.
            User::query()->whereKey($generation->user_id)->lockForUpdate()->firstOrFail();
            $row = AiMediaGeneration::query()->whereKey($generation->id)->lockForUpdate()->firstOrFail();
            if (!$this->canRetry($row)) $this->invalid(__('This generation cannot be retried.'));
            if (AiMediaGeneration::query()->where('user_id', $row->user_id)->whereIn('status', AiMediaGeneration::ACTIVE_STATUSES)
                ->count() >= $this->configuration->maxActive()) {
                $this->invalid(__('Wait for your current generation to finish.'));
            }
            $row->update(['status' => $row->attachment_id ? AiMediaGeneration::STATUS_PROCESSING : AiMediaGeneration::STATUS_GENERATING,
                'error_code' => null, 'completed_at' => null,
                'lease_token' => $row->attachment_id ? Str::random(40) : null,
                'lease_until' => $row->attachment_id ? now()->addMinutes(20) : null, 'next_check_at' => now()]);
            return $row;
        }, 3);
        if ($generation->attachment_id) {
            $asset = $generation->attachment()->with('transcoding')->first();
            if ($asset?->transcoding?->status === AttachmentTranscoding::STATUS_FAILED) {
                try {
                    $this->transcoding->retry($asset);
                } catch (Throwable) {
                    $this->complete($generation, AiMediaGeneration::STATUS_FAILED, 'processing_failed');
                }
            }
            // The local retry may dispatch a synchronous encoder; expose it to the
            // reconciler only after that dispatch has finished, without holding SQL locks.
            $this->updateLeased($generation, ['lease_token' => null, 'lease_until' => null]);
            $generation->refresh();
        }
        if (!$generation->isTerminal()) $this->dispatch($generation);
        return $generation;
    }

    public function canRetry(AiMediaGeneration $generation): bool
    {
        if ($generation->status !== AiMediaGeneration::STATUS_FAILED
            || !in_array($generation->error_code, ['import_failed', 'processing_failed', 'credentials_changed'], true)) return false;
        if (!empty($generation->options['output_imported']) && !$generation->attachment_id) return false;
        if ($generation->attachment_id) {
            $asset = $generation->attachment;
            if (!$asset || (int) $asset->user_id !== (int) $generation->user_id) return false;
            return $generation->error_code !== 'processing_failed'
                || ($asset->transcoding?->driver === AttachmentTranscoding::DRIVER_FFMPEG
                    && $asset->transcoding->status !== AttachmentTranscoding::STATUS_CANCELLED);
        }
        return $generation->error_code !== 'processing_failed' && $generation->provider_request_id
            && $this->credentialsMatch($generation) && $generation->started_at?->gt(now()->subDay());
    }

    private function reschedule(AiMediaGeneration $generation, ?string $error = null): void
    {
        $this->updateLeased($generation, ['next_check_at' => now()->addSeconds(30), 'lease_token' => null, 'lease_until' => null, 'error_code' => $error]);
    }

    private function complete(AiMediaGeneration $generation, string $status, ?string $error = null, bool $release = false): void
    {
        $values = ['status' => $status, 'error_code' => $error, 'completed_at' => now(), 'lease_token' => null, 'lease_until' => null];
        if ($release) $values['quota_reserved'] = false;
        $this->updateLeased($generation, $values);
    }

    private function updateLeased(AiMediaGeneration $generation, array $values): bool
    {
        // Use model casts for encrypted result URLs; bulk updates bypass casts.
        return DB::transaction(function () use ($generation, $values): bool {
            $row = AiMediaGeneration::query()->whereKey($generation->id)->lockForUpdate()->first();
            if (!$row || !$generation->lease_token || $row->lease_token !== $generation->lease_token || $row->isTerminal()) return false;
            $row->fill($values)->save();
            return true;
        }, 3);
    }

    private function credentialFingerprint(): string
    {
        return hash('sha256', (string) getSetting('ai.xai_base_url').'\0'.(string) getSetting('ai.xai_api_key'));
    }

    private function credentialsMatch(AiMediaGeneration $generation): bool
    {
        return getSetting('ai.xai_api_key') && hash_equals((string) ($generation->options['credential_fingerprint'] ?? ''), $this->credentialFingerprint());
    }

    private function dispatch(AiMediaGeneration $generation, bool $followingStep = false): void
    {
        // Without a worker, steps run from the creator's dialog requests (advanceFor) and cron;
        // a sync job here would only repeat that step inside the same request.
        if ($this->runtime->mode() === QueueRuntimeService::MODE_SYNC
            || ($followingStep && !$this->runtime->usesWorker())) return;
        try {
            ProcessAiMediaGenerationJob::dispatch((int) $generation->id)->onConnection($this->runtime->connection())
                ->onQueue($this->runtime->queueName())->delay($generation->next_check_at ?? now())->afterCommit();
        } catch (Throwable) {
            // The persisted request remains recoverable by cron after dispatch failure.
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['generation' => $message]);
    }
}
