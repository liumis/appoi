<?php

namespace App\Filament\Actions;

use Filament\Actions\Action;
use Filament\Support\ArrayRecord;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class SignUnsignedDocument extends Action
{
    /**
     * @param  Model | array<string, mixed>  $record
     */
    public function resolveRecordKey(Model|array $record): ?string
    {
        if (is_array($record)) {
            return strval($record[ArrayRecord::getKeyName()] ?? throw new LogicException('Record arrays must have a unique ['.ArrayRecord::getKeyName().'] entry for identification.'));
        }

        $document = $record->getAttribute('document');

        if (filled($document)) {
            return $record->getKey().'-'.$document;
        }

        return parent::resolveRecordKey($record);
    }
}
