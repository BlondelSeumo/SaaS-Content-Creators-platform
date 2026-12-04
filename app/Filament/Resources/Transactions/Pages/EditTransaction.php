<?php

namespace App\Filament\Resources\Transactions\Pages;

use App\Filament\Resources\Transactions\TransactionResource;
use App\Model\Transaction;
use App\Services\Payments\AdminTransactionLedger;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditTransaction extends EditRecord
{
    protected static string $resource = TransactionResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    /** @param Transaction $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(AdminTransactionLedger::class)->update($record, $data);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
