<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Sessions\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Concerns\DeniesUnpublishedRelationAbilities;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Render;
use Liberu\Ecommerce\AttributionAnalytics\Models\AnalyticsEvent;

/**
 * What happened during one visit, in order.
 *
 * **`modifyQueryUsing` adds the tenant predicate and it is load-bearing.**
 * `TrackingSession::events()` is a `hasMany` joined on `session_ref`, and
 * `session_ref` is unique per *tenant* rather than globally — the migration's
 * key is `unique(['tenant_id', 'session_ref'])`. Two merchants whose front ends
 * mint session references the same way therefore collide, and the bare relation
 * would list the other merchant's events inside this one's session. The domain
 * itself never reaches through this relation — every query there states its
 * tenant as a `where` — so nothing in the domain package exercises the hole,
 * and a surface is where it would first be paid for.
 *
 * Read-only, like everything over the event stream. The rows are not clickable:
 * an event has its own page under the event-stream resource, but offering it
 * from here would route through a resource this relation manager publishes no
 * view ability for. The reason is authorization rather than a type error.
 */
final class SessionEventsRelationManager extends RelationManager
{
    use DeniesUnpublishedRelationAbilities;

    protected static string $relationship = 'events';

    protected static ?string $title = 'Events in this visit';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('tenant_id', PanelTenant::current()))
            ->columns([
                TextColumn::make('occurred_at')->label('Happened')->dateTime()->sortable(),
                TextColumn::make('name')->label('Event')->badge(),
                TextColumn::make('subject_ref')->label('Subject')->limit(20)->placeholder('—'),
                TextColumn::make('quantity')->label('Quantity')->placeholder('—'),
                TextColumn::make('amount_minor')
                    ->label('Amount reported')
                    ->state(fn (AnalyticsEvent $record): string => Render::money($record->amount())),
                TextColumn::make('received_at')->label('Received')->dateTime(),
            ])
            ->filters([])
            ->defaultSort('occurred_at')
            ->recordUrl(null)
            ->recordAction(null)
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }
}
