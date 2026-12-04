<?php

namespace App\Filament\Resources\Attachments\Pages;

use App\Filament\Resources\Attachments\AttachmentResource;
use App\Filament\Resources\Attachments\Forms\CreateAttachmentForm;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateAttachment extends CreateRecord
{
    protected static string $resource = AttachmentResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return CreateAttachmentForm::createFromUpload($data['file'] ?? null, (int) ($data['user_id'] ?? 0));
    }
}
