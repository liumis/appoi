<?php

namespace App\Filament\Resources\Visits\Pages;

use App\Filament\Resources\Visits\VisitResource;
use App\Models\Visit;
use App\Support\PanelAccess;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

class ListVisits extends ListRecords
{
    protected static string $resource = VisitResource::class;

    public function mount(): void
    {
        $filters = [];

        if ($cabinet = PanelAccess::defaultCabinetId()) {
            $filters['cabinet_id'] = ['value' => [$cabinet]];
        }

        if ($this->tableFilters === null && $filters !== []) {
            $this->tableFilters = $filters;
        }

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Naujas vizitas'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return ($this->tableFilters['visit_date']['scope'] ?? null) === 'past' ? 'past' : 'future';
    }

    public function updatedActiveTab(): void
    {
        if (is_array($this->tableFilters) && array_key_exists('visit_date', $this->tableFilters)) {
            $this->tableFilters['visit_date']['scope'] = null;
        }

        parent::updatedActiveTab();
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'future' => Tab::make('Būsimi vizitai')
                ->modifyQueryUsing(function (Builder $query): Builder {
                    if ($this->visitHistoryIsVisible()) {
                        return $query;
                    }

                    return $query->where('visit_starts', '>=', now());
                })
                ->excludeQueryWhenResolvingRecord(),
            'past' => Tab::make('Buvę vizitai')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('visit_starts', '<', now()))
                ->excludeQueryWhenResolvingRecord(),
        ];
    }

    public function getTabsContentComponent(): Component
    {
        return parent::getTabsContentComponent()
            ->extraAttributes(['class' => 'visit-period-tabs']);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
                EmbeddedTable::make(),
                $this->getTabsContentComponent(),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
            ]);
    }

    private function visitHistoryIsVisible(): bool
    {
        return (bool) ($this->tableFilters['visit_date']['show_history'] ?? false);
    }

    public function saveVisitComment(int|string $record, string $field, mixed $value): bool
    {
        if ($field !== 'comment') {
            return false;
        }

        if (is_string($value)) {
            $value = trim($value);

            if ($value === '') {
                $value = null;
            }
        }

        $validator = Validator::make(
            ['comment' => $value],
            ['comment' => ['nullable', 'string', 'max:5000']],
        );

        if ($validator->fails()) {
            Notification::make()
                ->title($validator->errors()->first())
                ->danger()
                ->send();

            return false;
        }

        Visit::query()->forCurrentUser()->findOrFail($record)->update($validator->validated());

        return true;
    }
}
