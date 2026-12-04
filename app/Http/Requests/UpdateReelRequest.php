<?php

namespace App\Http\Requests;

use App\Model\Reel;
use App\Rules\AllowedHyperlinks;
use App\Services\CreatorAccessService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateReelRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(getSetting('reels.reels_enabled'), 404);
        $reel = Reel::query()->where('user_id', $this->user()->id)->findOrFail($this->route('reel_id'));

        return app(CreatorAccessService::class)->canEditReel($this->user(), $reel);
    }

    public function rules(): array
    {
        $rules = [
            'caption' => ['present', 'nullable', 'string', 'max:2200', new AllowedHyperlinks()],
            'is_public' => ['required', 'boolean'],
            'video_attachment_id' => ['required', 'string', 'max:36', 'exists:attachments,id'],
            'cover_attachment_id' => ['present', 'nullable', 'string', 'max:36', 'exists:attachments,id'],
            'sound_id' => ['present', 'nullable', 'integer', 'exists:sounds,id'],
            'edit_token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
        ];
        foreach (['id', 'user_id', 'attachments', 'overlay', 'status',
            'views', 'comments', 'reactions', 'bookmarks', 'views_count', 'comments_count',
            'reactions_count', 'bookmarks_count', 'created_at', 'updated_at'] as $field) {
            $rules[$field] = ['prohibited'];
        }

        return $rules;
    }
}
