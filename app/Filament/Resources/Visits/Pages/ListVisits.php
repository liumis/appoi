<?php

namespace App\Filament\Resources\Visits\Pages;

use App\Filament\Resources\Visits\VisitResource;
use App\Models\Customer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitType;
use App\Support\PanelAccess;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

class ListVisits extends ListRecords
{
    private const PRINT_LIMIT = 400;

    protected static string $resource = VisitResource::class;

    public bool $printing = false;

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
            Action::make('printVisits')
                ->label('Spausdinti')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->action(fn () => $this->printVisits()),
            CreateAction::make()
                ->label('Naujas vizitas'),
        ];
    }

    public function printVisits(): void
    {
        $count = (clone $this->getFilteredSortedTableQuery())->count();

        if ($count === 0) {
            Notification::make()
                ->title('Nėra ką spausdinti')
                ->warning()
                ->send();

            return;
        }

        if ($count > self::PRINT_LIMIT) {
            Notification::make()
                ->title('Per daug vizitų vienam lapui. Susiaurinkite datą arba gydytoją.')
                ->warning()
                ->send();

            return;
        }

        $this->printing = true;
    }

    public function finishPrint(): void
    {
        $this->printing = false;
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
                View::make('filament.visits.print-sheet')
                    ->visible(fn (): bool => $this->printing)
                    ->viewData(fn (): array => $this->printing ? [
                        'visits' => $this->printSheetVisits(),
                        'meta' => $this->printMeta(),
                    ] : [
                        'visits' => collect(),
                        'meta' => '',
                    ]),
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

    /**
     * @return Collection<int, Visit>
     */
    private function printSheetVisits(): Collection
    {
        if (! $this->printing) {
            return collect();
        }

        return $this->getFilteredSortedTableQuery()
            ->limit(self::PRINT_LIMIT)
            ->get();
    }

    private function printMeta(): string
    {
        $filters = $this->tableFilters ?? [];
        $date = $filters['visit_date'] ?? [];
        $parts = [];

        if (filled($date['from'] ?? null) || filled($date['until'] ?? null)) {
            $parts[] = trim(($date['from'] ?: '…').' – '.($date['until'] ?: '…'));
        } elseif (($date['scope'] ?? null) === 'past' || $this->activeTab === 'past') {
            $parts[] = 'Buvę vizitai';
        } else {
            $parts[] = 'Būsimi vizitai';
        }

        $doctors = $this->listedNames(User::class, Arr::wrap($filters['doctor_id']['value'] ?? []));
        $cabinets = $this->listedNames(User::class, Arr::wrap($filters['cabinet_id']['value'] ?? []));
        $types = VisitType::query()
            ->whereKey(Arr::wrap($filters['visit_type_id']['values'] ?? []))
            ->orderBy('name')
            ->pluck('name')
            ->implode(', ');
        $patient = filled($filters['customer_id']['value'] ?? null)
            ? Customer::query()->find($filters['customer_id']['value'])?->displayName()
            : null;

        foreach ([$doctors, $cabinets, $types, $patient] as $part) {
            if (filled($part)) {
                $parts[] = $part;
            }
        }

        $parts[] = now()->format('Y-m-d H:i');

        return implode(' · ', $parts);
    }

    /**
     * @param  class-string<User>  $model
     * @param  array<int, mixed>  $ids
     */
    private function listedNames(string $model, array $ids): string
    {
        $ids = array_values(array_filter($ids, fn (mixed $id): bool => filled($id)));

        if ($ids === []) {
            return '';
        }

        return $model::query()
            ->whereKey($ids)
            ->get()
            ->map(fn (User $user): string => $user->listedName() ?: '—')
            ->implode(', ');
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
