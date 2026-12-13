<?php

namespace App\Filament\Resources\BlockedIps\Pages;

use App\Filament\Resources\BlockedIps\BlockedIpResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;

class CreateBlockedIp extends CreateRecord
{
    protected static string $resource = BlockedIpResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Blokuoti IP';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['ip'] = User::canonicalIp(is_string($data['ip'] ?? null) ? $data['ip'] : null);
        $data['user_id'] = auth()->id();

        return $data;
    }
}
