<?php

namespace App\Http\Controllers;

use App\Model\AiMediaGeneration;
use App\Model\Attachment;
use App\Model\User;
use App\Services\Ai\AiMediaConfiguration;
use App\Services\Ai\AiMediaGenerationService;
use App\Services\Media\AttachmentEligibility;
use App\Services\Media\AttachmentTranscodingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AiMediaGenerationController extends Controller
{
    public function __construct(
        protected AiMediaConfiguration $configuration,
        protected AiMediaGenerationService $generations,
        protected AttachmentTranscodingService $transcoding,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $owner = $this->owner($request);
        $area = $this->area($request);
        $this->generations->advanceFor($owner);
        $rows = AiMediaGeneration::query()->where('user_id', $owner->id)->with('attachment.transcoding')->latest('id')->limit(20)->get();

        return $this->response(array_merge($this->configuration->clientConfig($owner, $area), [
            'remaining' => $this->generations->remaining($owner),
            'generations' => $rows->map(fn ($row) => $this->payload($row))->values(),
        ]));
    }

    public function store(Request $request): JsonResponse
    {
        $owner = $this->owner($request);
        $row = $this->generations->create($owner, $request->all());
        $this->generations->advanceFor($owner, $row->id);

        return $this->response(['generation' => $this->payload($row->refresh()), 'remaining' => $this->generations->remaining($owner)], 202);
    }

    public function show(Request $request, string $generation): JsonResponse
    {
        $owner = $this->owner($request);
        $this->generations->advanceFor($owner, (int) $generation);

        return $this->response([
            'generation' => $this->payload($this->owned($owner, $generation)),
            'remaining' => $this->generations->remaining($owner),
        ]);
    }

    public function cancel(Request $request, string $generation): JsonResponse
    {
        $owner = $this->owner($request);
        $row = $this->generations->cancel($this->owned($owner, $generation));

        return $this->response(['generation' => $this->payload($row), 'remaining' => $this->generations->remaining($owner)]);
    }

    public function retry(Request $request, string $generation): JsonResponse
    {
        $owner = $this->owner($request);
        $row = $this->generations->retry($this->owned($owner, $generation));
        $this->generations->advanceFor($owner, $row->id);

        return $this->response(['generation' => $this->payload($row->refresh()), 'remaining' => $this->generations->remaining($owner)], 202);
    }

    public function references(Request $request, AttachmentEligibility $eligibility): JsonResponse
    {
        $owner = $this->owner($request);
        abort_unless($this->configuration->canCreate($owner, $this->area($request)), 403);
        $protected = $eligibility->protectedFilenames();
        $rows = Attachment::query()->where('user_id', $owner->id)->whereNotNull('vaulted_at')
            ->whereNull('vault_archived_at')->where('is_file_attachment', false)
            ->whereIn('type', ['jpg', 'jpeg', 'png', 'webp'])->with('transcoding')->latest('vaulted_at')->limit(40)->get();

        return $this->response(['attachments' => $rows
            ->filter(fn ($asset) => !$eligibility->isProtected($asset, $protected)
                && (!$asset->transcoding || $asset->transcoding->status === \App\Model\AttachmentTranscoding::STATUS_COMPLETED))
            ->take(20)->map(fn ($asset) => $this->transcoding->payload($asset))->values()]);
    }

    private function payload(AiMediaGeneration $generation): array
    {
        $asset = $generation->attachment;
        $status = $generation->status;
        $error = $generation->error_code;
        if ($status === AiMediaGeneration::STATUS_READY && !$asset) {
            $status = AiMediaGeneration::STATUS_FAILED;
            $error = 'output_deleted';
        }

        return [
            'id' => $generation->id, 'type' => $generation->type, 'area' => $generation->area, 'status' => $status,
            'aspect_ratio' => $generation->options['aspect_ratio'] ?? null,
            'prompt' => Str::limit($generation->prompt, 120), 'created_at' => $generation->created_at?->toIso8601String(),
            'message' => $this->message($status, $error),
            'attachment' => $status === AiMediaGeneration::STATUS_READY && $asset ? $this->transcoding->payload($asset) : null,
            'can_cancel' => in_array($status, [AiMediaGeneration::STATUS_QUEUED, AiMediaGeneration::STATUS_GENERATING, AiMediaGeneration::STATUS_UNCERTAIN], true),
            'can_retry' => $this->generations->canRetry($generation),
            'show_url' => route('ai.media.show', ['generation' => $generation->id]),
            'cancel_url' => route('ai.media.cancel', ['generation' => $generation->id]),
            'retry_url' => route('ai.media.retry', ['generation' => $generation->id]),
        ];
    }

    private function message(string $status, ?string $error): string
    {
        if ($error === 'output_deleted') return __('This generated file is no longer available.');
        if ($error === 'reference_unavailable') return __('The reference image is no longer available.');
        if ($error === 'submission_uncertain') return __('The provider response was interrupted. This request will not be submitted again automatically.');
        if ($error === 'credentials_changed') return __('Generation needs attention from the site administrator.');
        if ($error === 'provider_rejected' || $error === 'provider_failed') return __('The provider could not generate this media.');
        if ($error === 'provider_expired') return __('The provider result has expired.');

        return match ($status) {
            AiMediaGeneration::STATUS_QUEUED => __('Queued for generation.'),
            AiMediaGeneration::STATUS_SUBMITTING => __('Starting generation.'),
            AiMediaGeneration::STATUS_GENERATING => __('Generating your media.'),
            AiMediaGeneration::STATUS_IMPORTING, AiMediaGeneration::STATUS_PROCESSING => __('Preparing your media.'),
            AiMediaGeneration::STATUS_READY => __('Ready to use.'),
            AiMediaGeneration::STATUS_CANCELLED => __('Generation cancelled. An accepted provider request may still be charged.'),
            default => __('Media could not be prepared. Try retrieving the existing result again if available.'),
        };
    }

    private function owner(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && !$user->isBanned(), 403);

        return $user;
    }

    private function owned(User $owner, string $id): AiMediaGeneration
    {
        return AiMediaGeneration::query()->where('user_id', $owner->id)->whereKey($id)->with('attachment.transcoding')->firstOrFail();
    }

    private function area(Request $request): string
    {
        return $request->validate(['area' => ['sometimes', Rule::in(AiMediaConfiguration::AREAS)]])['area'] ?? 'post';
    }

    private function response(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
