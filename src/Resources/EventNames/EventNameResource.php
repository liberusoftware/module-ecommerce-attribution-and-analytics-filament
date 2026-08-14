<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\EventNames;

use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Concerns\DeniesUnpublishedResourceAbilities;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\EventNames\Pages\CreateEventName;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\EventNames\Pages\ListEventNames;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Models\EventNameRegistration;
use UnitEnum;

/**
 * The registry: which event names this merchant accepts, and how long each is kept.
 *
 * An event name is declared before it is accepted, and an unregistered name is
 * refused with a typed failure rather than stored. That is the difference
 * between a metric and a typo: one typo, stored, is a second metric that looks
 * real forever and that nobody ever notices is a duplicate of the first.
 *
 * Retention lives here rather than on a settings page because a retention
 * window is a property of a stream and not of the module. `page_view` is worth
 * ninety days and `purchase` is worth seven years, and a single global window
 * would have to be the longer of the two.
 *
 * **There is no edit page and `canEdit()` is closed by name.** The domain
 * publishes `RegisterEventName` and no update action, so changing a retention
 * window here would be a plain Eloquent write going around the name validation
 * and the duplicate check. That is a gap in the domain package rather than one
 * this panel should paper over; see docs/runbook.md.
 */
final class EventNameResource extends Resource
{
    use DeniesUnpublishedResourceAbilities;

    protected static ?string $model = EventNameRegistration::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'event name';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationLabel = 'Event names';

    protected static UnitEnum|string|null $navigationGroup = 'Measurement';

    protected static ?int $navigationSort = 10;

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    /** @return Builder<EventNameRegistration> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('tenant_id', PanelTenant::current());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Declare an event name')
                ->description('Lower case, digits and underscores, starting with a letter. Once declared it cannot be renamed, because every event already recorded under it would be orphaned.')
                ->schema([
                    TextInput::make('name')
                        ->label('Name')
                        ->required()
                        ->maxLength(64)
                        ->helperText('For example: newsletter_signup'),
                    Textarea::make('description')
                        ->label('What this event means')
                        ->maxLength(1000)
                        ->helperText('Write it for the person who inherits this panel and has to decide whether a new tag should reuse this name.'),
                    TextInput::make('retention_days')
                        ->label('Retention, in days')
                        ->numeric()
                        ->minValue(1)
                        ->helperText('Leave this empty to keep events under this name indefinitely. Pruning only ever touches names that state a window.'),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Event name')
                ->columns(2)
                ->schema([
                    TextEntry::make('name')->label('Name'),
                    IconEntry::make('is_canonical')->label('Defined by the module')->boolean(),
                    TextEntry::make('retention_days')
                        ->label('Retention')
                        ->placeholder('Kept indefinitely')
                        ->suffix(' days'),
                    TextEntry::make('registered_by')->label('Declared by')->placeholder('—'),
                    TextEntry::make('description')->label('Meaning')->placeholder('—')->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                // An event name is the merchant's own vocabulary rather than a
                // fact about a shopper, so it is safe to search. Nothing a
                // shopper typed is searchable anywhere in this package.
                TextColumn::make('name')->label('Name')->searchable()->sortable(),
                IconColumn::make('is_canonical')->label('Canonical')->boolean(),
                TextColumn::make('retention_days')
                    ->label('Retention')
                    ->placeholder('Indefinite')
                    ->formatStateUsing(fn (int $state): string => $state.' days')
                    ->sortable(),
                TextColumn::make('description')->label('Meaning')->limit(60)->placeholder('—'),
            ])
            ->filters([])
            ->defaultSort('name');
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListEventNames::route('/'),
            'create' => CreateEventName::route('/create'),
        ];
    }
}
