<?php

namespace App\Filament\Resources\Logs;

use App\Enums\UserRole;
use App\Filament\Concerns\AuthorizesArea;
use App\Filament\Resources\Logs\Pages\ListLogs;
use App\Models\Log;
use App\Models\User;
use App\Services\Espbi\EspbiDocuments;
use App\Support\PanelAccess;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class LogResource extends Resource
{
    use AuthorizesArea;

    protected static function accessArea(): string
    {
        return 'system';
    }

    protected static ?string $model = Log::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationLabel = 'Žurnalas';

    protected static ?string $modelLabel = 'Įrašas';

    protected static ?string $pluralModelLabel = 'Žurnalas';

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $administrators = User::query()->whereJsonContains('roles', UserRole::Admin->value);

        if (! self::viewerIsAdmin()) {
            $query->where(function (Builder $query): void {
                $query->whereNull('context')
                    ->orWhere('context', 'not like', '%"impersonator"%');
            });
        }

        return $query
            ->where(function (Builder $query) use ($administrators): void {
                $query->whereNull('user_id')
                    ->orWhereNotIn('user_id', (clone $administrators)->select('id'));
            })
            ->where(function (Builder $query) use ($administrators): void {
                $query->whereNull('username')
                    ->orWhereNotIn('username', (clone $administrators)->select('username'));
            });
    }

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label('Laikas')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),

                TextColumn::make('username')
                    ->label('Vartotojo vardas')
                    ->searchable()
                    ->sortable()
                    ->placeholder('—'),

                TextColumn::make('detail')
                    ->label('Detalės')
                    ->getStateUsing(fn (Log $record): string => self::detail($record))
                    ->placeholder('—')
                    ->searchable(query: fn ($query, string $search) => $query->where('context', 'like', '%'.$search.'%'))
                    ->copyable(),

                TextColumn::make('action')
                    ->label('Veiksmas')
                    ->badge()
                    ->color(fn (string $state): string => self::actionColor($state))
                    ->formatStateUsing(fn (string $state, Log $record): string => self::actionLabel($state, $record))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('context.impersonator')
                    ->label('Administratorius')
                    ->placeholder('—')
                    ->visible(fn (): bool => self::viewerIsAdmin()),

                TextColumn::make('context.patient')
                    ->label('Pacientas')
                    ->placeholder('—')
                    ->searchable(query: fn ($query, string $search) => $query->where('context', 'like', '%'.$search.'%')),

                TextColumn::make('espbi_document')
                    ->label('Dokumentas')
                    ->getStateUsing(fn (Log $record): string => self::documentName($record))
                    ->placeholder('—'),

                IconColumn::make('success')
                    ->label('Pavyko')
                    ->boolean(),

                TextColumn::make('ip')
                    ->label('IP')
                    ->searchable()
                    ->placeholder('—')
                    ->copyable(),

                TextColumn::make('user_agent')
                    ->label('Naršyklė')
                    ->limit(48)
                    ->tooltip(fn (Log $record): ?string => $record->user_agent)
                    ->searchable()
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('action')
                    ->label('Veiksmas')
                    ->options(fn (): array => Log::query()
                        ->distinct()
                        ->pluck('action')
                        ->mapWithKeys(fn (string $action): array => [$action => self::actionLabel($action)])
                        ->sort()
                        ->all())
                    ->searchable()
                    ->native(false),

                TernaryFilter::make('success')
                    ->label('Pavyko')
                    ->trueLabel('Taip')
                    ->falseLabel('Ne')
                    ->placeholder('Visi'),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(4)
            ->deferFilters(false)
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                DeleteAction::make()
                    ->label('Ištrinti')
                    ->modalHeading('Ištrinti žurnalo įrašą')
                    ->modalDescription('Įrašas ištrinamas ir jo nebegalima atkurti.')
                    ->modalSubmitActionLabel('Ištrinti')
                    ->visible(fn (): bool => self::viewerIsAdmin()),
            ])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLogs::route('/'),
        ];
    }

    private static function viewerIsAdmin(): bool
    {
        return PanelAccess::role() === UserRole::Admin;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return self::viewerIsAdmin();
    }

    public static function canDeleteAny(): bool
    {
        return self::viewerIsAdmin();
    }

    public static function actionLabel(string $action, ?Log $record = null): string
    {
        if ($action === Log::ACTION_LOGIN) {
            return 'Prisijungimas';
        }

        if ($action === Log::ACTION_LOGIN_2FA) {
            return ($record?->context['type'] ?? null) === 'request'
                ? '2FA prašymas'
                : '2FA';
        }

        if ($action === Log::ACTION_ESVEIKATA_ARRIVAL_CODE) {
            return ($record?->context['type'] ?? null) === 'request'
                ? 'Atvykimo kodo prašymas'
                : 'Atvykimo kodas';
        }

        if ($action === Log::ACTION_IP_BLOCKED) {
            return 'IP užblokuotas';
        }

        if ($action === Log::ACTION_IMPERSONATE_START) {
            return 'Prisijungta kaip vartotojas';
        }

        if ($action === Log::ACTION_IMPERSONATE_STOP) {
            return 'Grįžta į administratorių';
        }

        $subject = self::espbiSubject($action);

        if (self::isEspbiWrite($action)) {
            return 'ESPBI rašymas: '.$subject;
        }

        if (self::isEspbiRead($action)) {
            return 'ESPBI skaitymas: '.$subject;
        }

        return $action;
    }

    public static function actionColor(string $action): string
    {
        return self::isEspbiWrite($action) || str_starts_with($action, 'impersonate_') ? 'warning' : 'gray';
    }

    private static function isEspbiRead(string $action): bool
    {
        return str_starts_with($action, 'esveikata_get_');
    }

    private static function isEspbiWrite(string $action): bool
    {
        return str_starts_with($action, 'esveikata_send_') || str_starts_with($action, 'esveikata_sign_');
    }

    private static function espbiSubject(string $action): string
    {
        return match ($action) {
            Log::ACTION_ESVEIKATA_DIAGNOSES_GET => 'diagnozės',
            Log::ACTION_ESVEIKATA_PRESCRIPTIONS_GET => 'receptai',
            Log::ACTION_ESVEIKATA_HELP_TYPES_GET => 'pagalbos tipai',
            Log::ACTION_ESVEIKATA_ARRIVAL_EVENTS_GET => 'atvykimo įvykiai',
            Log::ACTION_ESVEIKATA_ARRIVAL_TYPES_GET => 'atvykimo tipai',
            Log::ACTION_ESVEIKATA_SERVICE_METHODS_GET => 'aptarnavimo būdai',
            Log::ACTION_ESVEIKATA_DIAGNOSIS_TYPES_GET => 'diagnozės tipai',
            Log::ACTION_ESVEIKATA_DIAGNOSIS_STATUSES_GET => 'diagnozės būsenos',
            Log::ACTION_ESVEIKATA_DIAGNOSIS_VERIFICATIONS_GET => 'diagnozės tikrumai',
            Log::ACTION_ESVEIKATA_DIAGNOSIS_SEVERITIES_GET => 'diagnozės sunkumai',
            Log::ACTION_ESVEIKATA_REFERRAL_TYPES_GET => 'siuntimų tipai',
            Log::ACTION_ESVEIKATA_PRESCRIPTION_TYPES_GET => 'receptų tipai',
            Log::ACTION_ESVEIKATA_ARRIVAL_CREATE, Log::ACTION_ESVEIKATA_ENCOUNTER_GET => 'atvykimas',
            Log::ACTION_ESVEIKATA_DOCUMENT_SEND, Log::ACTION_ESVEIKATA_DOCUMENT_GET => 'dokumentas',
            Log::ACTION_ESVEIKATA_DOCUMENT_SIGN => 'pasirašymas',
            default => self::resourceSubject((string) preg_replace('/^esveikata_(get|send|sign)_/', '', $action)),
        };
    }

    public static function detail(Log $record): string
    {
        $context = $record->context ?? [];

        if (filled($context['password'] ?? null)) {
            return (string) $context['password'];
        }

        if (($context['type'] ?? null) === 'request') {
            return $record->success ? 'Kodas išsiųstas' : 'Kodas neišsiųstas';
        }

        if (filled($context['code'] ?? null)) {
            return (string) $context['code'];
        }

        return '';
    }

    public static function documentName(Log $record): string
    {
        $context = $record->context ?? [];
        $codes = $context['documents'] ?? $context['document'] ?? null;

        if (is_string($codes)) {
            $codes = [$codes];
        }

        if (! is_array($codes)) {
            return '';
        }

        $labels = [];

        foreach ($codes as $code) {
            if (! is_string($code) || $code === '') {
                continue;
            }

            $labels[] = EspbiDocuments::LABELS[$code] ?? $code;
        }

        return implode(', ', $labels);
    }

    private static function resourceSubject(string $slug): string
    {
        return match ($slug) {
            'patient' => 'pacientas',
            'practitioner' => 'specialistas',
            'organization' => 'įstaiga',
            'encounter' => 'atvykimas',
            'condition' => 'diagnozė',
            'observation' => 'stebėjimas',
            'list' => 'sąrašas',
            'order' => 'siuntimas',
            'orderresponse' => 'siuntimo atsakymas',
            'composition' => 'dokumentas',
            'provenance' => 'kilmė',
            'document-sign' => 'pasirašymas',
            'document-confirm' => 'pasirašymo patvirtinimas',
            'document-pdf' => 'PDF',
            'document' => 'dokumentas',
            default => str_replace('-', ' ', $slug),
        };
    }
}
