<?php

namespace App\Services\Settings;

use App\Model\ReleaseForm;
use App\Providers\GenericHelperServiceProvider;
use Illuminate\Support\Facades\Storage;

class ReleaseFormPresenter
{
    public function present(ReleaseForm $releaseForm): array
    {
        $files = is_array($releaseForm->files) ? array_values(array_filter($releaseForm->files, 'is_string')) : [];

        return [
            'id' => $releaseForm->id,
            'title' => $releaseForm->title ?: __('Release form'),
            'notes' => $releaseForm->notes,
            'rejectionReason' => $releaseForm->status === ReleaseForm::REJECTED_STATUS ? $releaseForm->rejection_reason : null,
            'statusClass' => match ($releaseForm->status) {
                ReleaseForm::APPROVED_STATUS => 'success',
                ReleaseForm::REJECTED_STATUS => 'danger',
                ReleaseForm::PENDING_STATUS => 'info',
                default => 'secondary',
            },
            'statusLabel' => match ($releaseForm->status) {
                ReleaseForm::APPROVED_STATUS => __('Approved'),
                ReleaseForm::REJECTED_STATUS => __('Rejected'),
                ReleaseForm::PENDING_STATUS => __('Pending'),
                default => ucfirst(__((string) $releaseForm->status)),
            },
            'submittedDate' => GenericHelperServiceProvider::userDate($releaseForm->created_at)?->format('M j, Y'),
            'filesLabel' => trans_choice(':count file|:count files', count($files), ['count' => count($files)]),
            'files' => array_map(
                fn (string $file, int $index) => ['url' => Storage::url($file), 'label' => __('File :number', ['number' => $index + 1])],
                $files,
                array_keys($files)
            ),
            'deleteUrl' => route('my.settings.release-forms.delete', ['releaseForm' => $releaseForm->id]),
        ];
    }
}
