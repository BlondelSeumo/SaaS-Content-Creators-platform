<?php

namespace App\Services;

use App\Model\Attachment;
use App\Model\Reel;
use App\Model\Sound;
use App\Model\User;
use App\Services\Media\AttachmentPlacementService;
use App\Services\Moderation\PublicationReviewService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReelEditingService
{
    public function forOwner(int $id, User $owner, bool $lock = false, array $selectedIds = []): Reel
    {
        abort_unless(getSetting('reels.reels_enabled'), 404);
        $query = Reel::query()->where('user_id', $owner->id);
        $reel = ($lock ? $query->lockForUpdate() : $query)->findOrFail($id);
        abort_unless(app(CreatorAccessService::class)->canEditReel($owner, $reel), 403);

        if ($lock) {
            $ids = $reel->placements()->orderBy('position')->orderBy('id')->pluck('attachment_id');
            $lockIds = $ids->merge(array_filter($selectedIds))->unique();
            $assets = Attachment::query()->whereIn('id', $lockIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            // Match placement synchronization: parent, ordered assets, then current placements.
            $ids = $reel->placements()->orderBy('position')->orderBy('id')->lockForUpdate()->pluck('attachment_id');
            $reel->setRelation('attachments', $ids->map(fn ($id) => $assets->get($id))->filter()->values());
        } else {
            $reel->load('attachments.transcoding');
        }

        return $reel;
    }

    public function token(Reel $reel): string
    {
        return hash('sha256', json_encode([
            'owner' => (int) $reel->user_id,
            'caption' => $this->caption($reel->caption),
            'is_public' => (bool) $reel->is_public,
            'sound_id' => $reel->sound_id,
            'overlay' => $reel->overlay,
            'media' => $reel->attachments->map(fn (Attachment $asset) => [
                $asset->id, $asset->filename, $asset->type, $asset->driver,
            ])->values()->all(),
        ], JSON_THROW_ON_ERROR));
    }

    public function update(int $id, User $owner, array $data): Reel
    {
        return DB::transaction(function () use ($id, $owner, $data) {
            $reel = $this->forOwner($id, $owner, true, [$data['video_attachment_id'], $data['cover_attachment_id']]);
            abort_unless(
                hash_equals($this->token($reel), $data['edit_token']),
                409,
                __('This reel has changed since you opened it. Reload before saving.')
            );

            if ($data['is_public'] && !$reel->is_public && !getSetting('reels.allow_public_reels')) {
                throw ValidationException::withMessages(['is_public' => __('Public reels are disabled.')]);
            }
            $caption = $this->caption($data['caption']);
            $captionChanged = $caption !== $this->caption($reel->caption);
            $cover = $reel->attachments->first(fn ($asset) => $asset->attachmentType === 'image');
            $video = $reel->attachments->first(fn ($asset) => $asset->attachmentType === 'video');
            $videoId = $data['video_attachment_id'];
            $videoChanged = $videoId !== $video?->id;
            $coverId = $data['cover_attachment_id'] ?: null;
            $coverChanged = $coverId !== $cover?->id;
            $soundId = empty($data['sound_id']) ? null : (int) $data['sound_id'];
            $soundChanged = $soundId !== ($reel->sound_id === null ? null : (int) $reel->sound_id);

            if ($soundChanged && $soundId !== null) {
                if (!getSetting('reels.allow_sounds')) {
                    throw ValidationException::withMessages(['sound_id' => __('Sounds are disabled.')]);
                }
                if (!Sound::query()->available()->whereKey($soundId)->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['sound_id' => __('Invalid sound.')]);
                }
            }

            if ($videoChanged || $coverChanged) {
                // Without publishing access an owner can still fix the text, sound and visibility, but not put new media live.
                $access = app(CreatorAccessService::class);
                abort_unless($access->canPublish($owner), 403, $access->restrictionMessage($owner));
                $replacementVideo = Attachment::query()->find($videoId);
                if (!$replacementVideo || $replacementVideo->attachmentType !== 'video') {
                    throw ValidationException::withMessages(['video_attachment_id' => __('A reel requires one video and an optional image cover.')]);
                }
                $replacement = $coverId ? Attachment::query()->find($coverId) : null;
                if ($coverId && (!$replacement || $replacement->attachmentType !== 'image')) {
                    throw ValidationException::withMessages(['cover_attachment_id' => __('Cover must be an image.')]);
                }
                // Replace placements in their saved order without deleting either shared asset.
                $ids = $reel->attachments->map(fn ($asset) => $asset->id === $cover?->id ? $coverId : $videoId)->filter()->all();
                if (!$video) $ids[] = $videoId;
                if (!$cover && $coverId) $ids[] = $coverId;
                app(AttachmentPlacementService::class)->sync($reel, $ids, (int) $owner->id);
            }
            if ($captionChanged) $reel->caption = $caption;
            if ($soundChanged) $reel->sound_id = $soundId;
            $reel->is_public = (bool) $data['is_public'];
            if ($reel->isDirty() || $videoChanged || $coverChanged) $reel->save();

            if ($captionChanged || $videoChanged || $coverChanged || $soundChanged) {
                app(PublicationReviewService::class)->submit($reel);
            }

            return $reel->refresh();
        }, 3);
    }

    private function caption(?string $caption): ?string
    {
        // Compare captions the way requests deliver them: trimmed, with LF line breaks.
        $caption = trim(str_replace(["\r\n", "\r"], "\n", (string) $caption));

        return $caption === '' ? null : $caption;
    }
}
