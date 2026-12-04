<?php

namespace App\Filament\Resources\Attachments\Concerns;

use App\Model\Attachment;
use App\Model\Post;
use App\Model\Reel;
use App\Model\Story;
use App\Model\UserMessage;
use App\Filament\Resources\Attachments\Forms\CreateAttachmentForm;
use App\Services\Media\AttachmentPlacementService;
use App\Services\Moderation\PublicationReviewService;
use App\Providers\AttachmentServiceProvider;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use function Filament\Support\generate_loading_indicator_html;

trait ManagesAttachmentPlacements
{
    /** Videos uploaded on this page that are still converting. Each is attached once it is ready. */
    #[Locked]
    public array $convertingAttachmentIds = [];

    /**
     * @return Post|Reel|Story|UserMessage
     */
    protected function attachmentParent(): Post|Reel|Story|UserMessage
    {
        $parent = $this->getRecord();

        if (!$parent instanceof Post && !$parent instanceof Reel && !$parent instanceof Story && !$parent instanceof UserMessage) {
            throw new \LogicException('Attachment placement management requires a supported content record.');
        }

        return $parent;
    }

    protected function manageMediaAction(): Action
    {
        return Action::make('manage_media')
            ->label(__('Manage media'))
            ->icon('heroicon-o-paper-clip')
            ->authorize(fn (): bool => Gate::allows('update', $this->getRecord()))
            ->fillForm(fn (): array => ['attachment_ids' => $this->currentAttachmentIds()])
            ->schema([
                Select::make('attachment_ids')
                    ->label(__('Media from the owner’s Vault'))
                    ->multiple()
                    ->searchable()
                    ->helperText(__('Changing this selection affects only this content. Files remain in the Vault.'))
                    ->options(fn (): array => $this->selectableMedia()->latest('attachments.created_at')->limit(50)
                        ->get()->mapWithKeys(fn (Attachment $attachment): array => [$attachment->id => $this->mediaLabel($attachment)])->all())
                    ->getSearchResultsUsing(fn (string $search): array => $this->selectableMedia()
                        ->where(fn (Builder $query) => $query->where('filename', 'like', '%'.$search.'%')->orWhere('id', $search))
                        ->limit(50)->get()->mapWithKeys(fn (Attachment $attachment): array => [$attachment->id => $this->mediaLabel($attachment)])->all())
                    ->getOptionLabelsUsing(fn (array $values): array => $this->selectableMedia()->whereIn('id', $values)
                        ->get()->mapWithKeys(fn (Attachment $attachment): array => [$attachment->id => $this->mediaLabel($attachment)])->all()),
            ])
            ->action(function (array $data): void {
                $this->saveSelectedMedia($data['attachment_ids'] ?? []);
            });
    }

    protected function addAttachmentAction(): Action
    {
        return Action::make('add_attachment')
            ->label(__('Add attachment'))
            ->icon('heroicon-o-arrow-up-tray')
            ->authorize(fn (): bool => Gate::allows('update', $this->getRecord()))
            ->schema([
                FileUpload::make('file')
                    ->label(__('Attachment'))
                    ->storeFiles(false)
                    ->required()
                    ->maxSize(AttachmentServiceProvider::getUploadMaxFilesize())
                    ->acceptedFileTypes(CreateAttachmentForm::mediaMimeTypes())
                    // The cover over the upload: while Submit runs, and while this dialog's video converts.
                    ->extraAttributes(['data-encoding-label' => __('Encoding')])
                    ->extraFieldWrapperAttributes(fn (): array => [
                        'class' => $this->dialogUploadId() ? 'admin-upload-encoding' : '',
                        'wire:loading.class' => 'admin-upload-busy',
                        'wire:target' => 'callMountedAction',
                    ]),
            ])
            ->modalSubmitAction(fn (Action $action): Action => $action->disabled(fn (): bool => $this->dialogUploadId() !== null))
            ->action(function (array $data, Action $action): void {
                Gate::authorize('update', $this->getRecord());
                $file = $data['file'] ?? null;
                if (!$file) {
                    return;
                }
                if ($this->dialogUploadId() || $this->attachUpload(CreateAttachmentForm::createFromUpload($file, $this->mediaOwnerId()))) {
                    // The dialog stays open on its "Encoding" cover until the video is attached.
                    $action->halt();
                }
            });
    }

    /** The video the open "Add attachment" dialog uploaded and is waiting on, if any. */
    protected function dialogUploadId(): ?string
    {
        $dialog = last($this->mountedActions ?? []) ?: [];

        return ($dialog['name'] ?? null) === 'add_attachment' ? ($dialog['data']['encoding_id'] ?? null) : null;
    }

    /**
     * A background conversion outlives the request, and content accepts only finished videos.
     * Answers whether the upload is still converting.
     */
    protected function attachUpload(Attachment $attachment): bool
    {
        if ($attachment->transcoding?->isPending()) {
            $id = (string) $attachment->getKey();
            $this->convertingAttachmentIds[] = $id;
            if (count($this->convertingAttachmentIds) === 1) {
                // Checks back until no upload is converting, the page is left, or a request fails.
                $this->js('const timer = setInterval(() => $wire.$el.isConnected ? $wire.attachConvertedUploads().then((waiting) => waiting || clearInterval(timer), () => clearInterval(timer)) : clearInterval(timer), 5000)');
            }
            $dialog = array_key_last($this->mountedActions ?? []);
            if ($dialog !== null && $this->mountedActions[$dialog]['name'] === 'add_attachment') {
                $this->mountedActions[$dialog]['data']['encoding_id'] = $id;
            }

            return true;
        }

        $this->saveSelectedMedia(
            [$attachment->getKey(), ...$this->currentAttachmentIds()],
            __('The upload is saved in the owner’s Vault.'),
        );

        return false;
    }

    /** Stays under the page title while an uploaded video converts, for when its dialog was closed. */
    public function getSubheading(): string|Htmlable|null
    {
        if ($this->convertingAttachmentIds === []) {
            return null;
        }

        return new HtmlString(
            generate_loading_indicator_html()->toHtml().' '.e(__('Video is being processed. Keep this page open until it is added.')),
        );
    }

    /** Called by the page while an uploaded video converts. Answers whether one is still converting. */
    public function attachConvertedUploads(): bool
    {
        [$converting, $settled] = Attachment::query()->with('transcoding')->whereKey($this->convertingAttachmentIds)->get()
            ->partition(fn (Attachment $video): bool => (bool) $video->transcoding?->isPending());
        $this->convertingAttachmentIds = $converting->modelKeys();

        foreach ($settled as $video) {
            if ($this->dialogUploadId() === (string) $video->getKey()) {
                $this->unmountAction();
            }
            $attached = $this->saveSelectedMedia(
                [$video->getKey(), ...$this->currentAttachmentIds()],
                __('The upload is saved in the owner’s Vault.'),
            );
            if ($attached) {
                Notification::make()->success()->title(__('Video attached.'))->send();
            }
        }

        return $this->convertingAttachmentIds !== [];
    }

    protected function detachMediaAction(): Action
    {
        return Action::make('detach_media')
            ->label(__('Detach'))
            ->icon('heroicon-o-link-slash')
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription(__('Remove this media from this content only. The Vault file and other uses are retained.'))
            ->authorize(fn (): bool => Gate::allows('update', $this->getRecord()))
            ->action(function (Attachment $record): void {
                $this->saveSelectedMedia(array_values(array_filter(
                    $this->currentAttachmentIds(),
                    fn (string $id): bool => $id !== (string) $record->id,
                )));
            });
    }

    /** The placement rules answer on a key no dialog field shows, so the reason goes in a notification. */
    protected function saveSelectedMedia(array $ids, ?string $note = null): bool
    {
        try {
            $this->syncSelectedMedia($ids);
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->persistent()
                ->title($exception->getMessage())
                ->body($note)
                ->send();

            return false;
        }

        return true;
    }

    protected function syncSelectedMedia(array $ids): void
    {
        Gate::authorize('update', $this->getRecord());
        DB::transaction(function () use ($ids): void {
            $parent = $this->attachmentParent();
            app(AttachmentPlacementService::class)->sync($parent, $ids, $this->mediaOwnerId());

            if ($parent instanceof Post || $parent instanceof Reel || $parent instanceof Story) {
                app(PublicationReviewService::class)->submit($parent);
            }
        });
        $this->getRecord()->unsetRelation('attachments');
        $this->resetTable();
    }

    protected function currentAttachmentIds(): array
    {
        return $this->attachmentParent()->attachments()->pluck('attachments.id')->map(fn ($id): string => (string) $id)->all();
    }

    protected function mediaOwnerId(): int
    {
        $parent = $this->attachmentParent();

        return (int) ($parent instanceof UserMessage ? $parent->sender_id : $parent->user_id);
    }

    /** @return Builder<Attachment> */
    protected function selectableMedia(): Builder
    {
        return Attachment::query()->where('user_id', $this->mediaOwnerId())
            ->whereNotNull('vaulted_at')->whereNull('sound_id')
            ->where(fn (Builder $query) => $query->whereNull('vault_archived_at')->orWhereIn('id', $this->currentAttachmentIds()));
    }

    protected function mediaLabel(Attachment $attachment): string
    {
        return strtoupper((string) $attachment->type).' · '.(string) ($attachment->original_name ?: basename((string) $attachment->filename));
    }
}
