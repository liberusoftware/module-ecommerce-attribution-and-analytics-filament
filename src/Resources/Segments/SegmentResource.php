<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments;

use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Liberu\Ecommerce\AttributionAnalytics\Data\SegmentCriterion;
use Liberu\Ecommerce\AttributionAnalytics\Enums\ComparisonOperator;
use Liberu\Ecommerce\AttributionAnalytics\Enums\CriterionField;
use Liberu\Ecommerce\AttributionAnalytics\Enums\MatchType;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Concerns\DeniesUnpublishedResourceAbilities;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\Pages\CreateSegment;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\Pages\EditSegment;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\Pages\ListSegments;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\Pages\ViewSegment;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\RelationManagers\CalculationRunsRelationManager;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Seams;
use Liberu\Ecommerce\AttributionAnalytics\Models\EventNameRegistration;
use Liberu\Ecommerce\AttributionAnalytics\Models\SegmentDefinition;
use UnitEnum;

/**
 * A segment definition: a judgement about people, and never a column on one.
 *
 * The membership it produces is a dated snapshot of one calculation run. There
 * is no `customer_segment` column anywhere in this module, deliberately — the
 * host had four separate segmentation mechanisms, one of them an `enum` column
 * so that adding a segment meant a schema migration, and no two of them agreed.
 * A judgement is produced by a definition that changes, so it is stored with
 * the definition version and the moment, or it is not stored at all.
 *
 * **The operators are `eq`, `ne`, `lt`, `lte`, `gt` and `gte`, and they are not
 * SQL.** Nothing an operator picks here is interpolated into a query. The
 * comparison happens in PHP against a seam's answer, which is what removes the
 * whitelist the host needed for the operators it fed to `whereRaw`.
 *
 * Several criterion fields ask about orders, lifetime value and purchase
 * history, which are Orders' facts and not ours. Those go through
 * `ResolvesSegmentCriterion`, which is unbound unless the host composes Orders
 * in — and the form says so at the point where an operator would otherwise pick
 * one and wonder why nothing ever calculated.
 */
final class SegmentResource extends Resource
{
    use DeniesUnpublishedResourceAbilities;

    protected static ?string $model = SegmentDefinition::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'segment';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'Segments';

    protected static UnitEnum|string|null $navigationGroup = 'Definitions';

    protected static ?int $navigationSort = 50;

    /** @return Builder<SegmentDefinition> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('tenant_id', PanelTenant::current());
    }

    /** @return array<string, string> */
    public static function fieldOptions(): array
    {
        $labels = [
            CriterionField::LifetimeValueMinor->value => 'Lifetime value, in minor units (needs Orders)',
            CriterionField::OrderCount->value => 'Number of orders (needs Orders)',
            CriterionField::LastOrderAt->value => 'Date of last order (needs Orders)',
            CriterionField::HasPurchasedSubject->value => 'Has purchased a subject (needs Orders)',
            CriterionField::EventCount->value => 'Number of events we observed',
            CriterionField::SessionCount->value => 'Number of visits we observed',
            CriterionField::LastEventAt->value => 'Date of last event we observed',
        ];

        return $labels;
    }

    /** @return array<string, string> */
    public static function operatorOptions(): array
    {
        return [
            ComparisonOperator::Equals->value => 'is equal to (eq)',
            ComparisonOperator::NotEquals->value => 'is not equal to (ne)',
            ComparisonOperator::LessThan->value => 'is less than (lt)',
            ComparisonOperator::LessThanOrEqual->value => 'is at most (lte)',
            ComparisonOperator::GreaterThan->value => 'is greater than (gt)',
            ComparisonOperator::GreaterThanOrEqual->value => 'is at least (gte)',
        ];
    }

    /**
     * The form's criteria rows, as the domain's value objects.
     *
     * @param  array<int, mixed>  $rows
     * @return list<SegmentCriterion>
     */
    public static function criteriaFrom(array $rows): array
    {
        $criteria = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $scope = $row['scope_ref'] ?? null;

            $criteria[] = new SegmentCriterion(
                CriterionField::from((string) ($row['field'] ?? '')),
                ComparisonOperator::from((string) ($row['operator'] ?? '')),
                (string) ($row['value'] ?? ''),
                is_string($scope) && $scope !== '' ? $scope : null,
            );
        }

        return $criteria;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Segment')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Name')->required()->maxLength(255),
                    TextInput::make('segment_ref')
                        ->label('Reference')
                        ->required()
                        ->maxLength(255)
                        ->disabledOn('edit')
                        ->helperText('How other modules name this segment. Promotions asks us about this reference when it decides whether an offer applies.'),
                    Textarea::make('description')->label('Description')->maxLength(1000)->columnSpanFull(),
                    Select::make('match_type')
                        ->label('A person is in this segment when')
                        ->options([
                            MatchType::All->value => 'every criterion is satisfied',
                            MatchType::Any->value => 'any criterion is satisfied',
                        ])
                        ->default(MatchType::All->value)
                        ->required(),
                ]),

            Section::make('Criteria')
                ->description(Seams::criterionResolverIsBound()
                    ? 'A criterion resolver is bound, so criteria that ask about orders can be evaluated.'
                    : Seams::NO_CRITERION_RESOLVER_EXPLANATION)
                ->schema([
                    Repeater::make('criteria')
                        ->label('Criteria')
                        ->minItems(1)
                        ->defaultItems(1)
                        ->columns(2)
                        ->schema([
                            Select::make('field')
                                ->label('Fact')
                                ->options(fn (): array => self::fieldOptions())
                                ->live()
                                ->required(),
                            Select::make('operator')
                                ->label('Comparison')
                                ->options(fn (): array => self::operatorOptions())
                                ->required(),
                            TextInput::make('value')
                                ->label('Value')
                                ->required()
                                ->helperText('A whole number for a count or an amount in minor units, or an ISO date for a date.'),
                            // Only the event-scoped fields take a scope, and
                            // the domain refuses one naming an event nobody
                            // declared, so the options are the registry.
                            Select::make('scope_ref')
                                ->label('Restricted to the event')
                                ->options(fn (): array => EventNameRegistration::query()
                                    ->where('tenant_id', PanelTenant::current())
                                    ->orderBy('name')
                                    ->pluck('name', 'name')
                                    ->all())
                                ->required(fn (Get $get): bool => in_array($get('field'), [
                                    CriterionField::EventCount->value,
                                    CriterionField::LastEventAt->value,
                                ], true))
                                ->visible(fn (Get $get): bool => in_array($get('field'), [
                                    CriterionField::EventCount->value,
                                    CriterionField::LastEventAt->value,
                                ], true)),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Name')->searchable()->sortable(),
                TextColumn::make('segment_ref')->label('Reference')->limit(24),
                TextColumn::make('match_type')
                    ->label('Match')
                    ->badge()
                    ->state(fn (SegmentDefinition $record): string => $record->match_type === MatchType::All ? 'All criteria' : 'Any criterion'),
                TextColumn::make('criteria')
                    ->label('Criteria')
                    ->state(fn (SegmentDefinition $record): int => count($record->criteria)),
                TextColumn::make('definition_version')->label('Version')->sortable(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([])
            ->defaultSort('name');
    }

    /** @return array<class-string> */
    public static function getRelations(): array
    {
        return [
            CalculationRunsRelationManager::class,
        ];
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListSegments::route('/'),
            'create' => CreateSegment::route('/create'),
            'view' => ViewSegment::route('/{record}'),
            'edit' => EditSegment::route('/{record}/edit'),
        ];
    }
}
