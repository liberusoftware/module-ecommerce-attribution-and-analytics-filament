<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\ForwardingIntents;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Liberu\Ecommerce\AttributionAnalytics\Actions\DeliverForwardingIntent;
use Liberu\Ecommerce\AttributionAnalytics\Data\ForwardingIntentRecord;
use Liberu\Ecommerce\AttributionAnalytics\Enums\ForwardingStatus;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Concerns\DeniesUnpublishedResourceAbilities;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\ForwardingIntents\Pages\ListForwardingIntents as ListForwardingIntentsPage;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Seams;
use Liberu\Ecommerce\AttributionAnalytics\Models\ForwardingDestination;
use Liberu\Ecommerce\AttributionAnalytics\Models\ForwardingIntent;
use Liberu\Ecommerce\AttributionAnalytics\Queries\ListForwardingIntents;
use UnitEnum;

/**
 * The outbox. Forwarding is an outbox and never a call.
 *
 * Recording an event writes an intent; delivery is a separate, retryable,
 * idempotent step; the destination's acknowledgement is stored against the
 * intent. That is what makes reconciliation possible at all — a module that
 * fired a conversion inside the request that recorded the event would have no
 * "what we intended to send" to compare against.
 *
 * **This table is fed by the domain's own `ListForwardingIntents` query rather
 * than by Eloquent**, through Filament 5's `Table::records()`. The rows are the
 * query's records rather than models, which is why three things are unwired
 * here and each would have failed separately: `recordUrl` and `recordAction`
 * are typed against a `Model`, and a `ViewAction` would authorize against one.
 * There is no view page for an intent, and its absence is deliberate rather
 * than an omission — every field an intent has is in this table.
 *
 * **The status column never says "0 forwarded".** When no transport is bound,
 * a pending intent is pending because nothing in this application can send it,
 * and the row says so. "0 forwarded" would read as the destination rejecting
 * everything, which would send an operator to the wrong system entirely.
 */
final class ForwardingIntentResource extends Resource
{
    use DeniesUnpublishedResourceAbilities;

    protected static ?string $model = ForwardingIntent::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $modelLabel = 'forwarding intent';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-stack';

    protected static ?string $navigationLabel = 'Forwarding queue';

    protected static UnitEnum|string|null $navigationGroup = 'Forwarding';

    protected static ?int $navigationSort = 80;

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * An intent is settled by a delivery attempt and never by hand. Editing an
     * acknowledgement would forge the destination's own answer, which is the
     * one number reconciliation exists to check.
     */
    public static function canEdit(Model $record): bool
    {
        return false;
    }

    /** @return Builder<ForwardingIntent> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('tenant_id', PanelTenant::current());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->records(function (?array $filters): Collection {
                $destination = self::filterValue($filters, 'destination_ref');
                $status = self::filterValue($filters, 'status');

                $intents = App::make(ListForwardingIntents::class)(
                    PanelTenant::current(),
                    $destination,
                    $status === null ? null : ForwardingStatus::tryFrom($status),
                    500,
                );

                return collect($intents)
                    ->map(static fn (ForwardingIntentRecord $record): array => $record->toArray())
                    ->keyBy('intent_ref');
            })
            ->columns([
                TextColumn::make('intended_at')->label('Intended')->dateTime(),
                TextColumn::make('destination_ref')->label('Destination')->limit(24),
                TextColumn::make('event_ref')->label('Event')->limit(20),
                TextColumn::make('status')
                    ->label('State')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::stateLabel($state))
                    ->color(fn (string $state): string => match ($state) {
                        ForwardingStatus::Delivered->value => 'success',
                        ForwardingStatus::Failed->value => 'danger',
                        default => Seams::transportIsBound() ? 'warning' : 'gray',
                    }),
                TextColumn::make('attempts')->label('Attempts'),
                TextColumn::make('acknowledgement')->label('Acknowledged as')->limit(24)->placeholder('—'),
                TextColumn::make('failure_reason')->label('Why it failed')->wrap()->placeholder('—'),
                TextColumn::make('settled_at')->label('Settled')->dateTime()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('State')
                    ->options([
                        ForwardingStatus::Pending->value => 'Waiting',
                        ForwardingStatus::Delivered->value => 'Delivered',
                        ForwardingStatus::Failed->value => 'Failed',
                    ]),
                SelectFilter::make('destination_ref')
                    ->label('Destination')
                    ->options(fn (): array => ForwardingDestination::query()
                        ->where('tenant_id', PanelTenant::current())
                        ->orderBy('name')
                        ->pluck('name', 'destination_ref')
                        ->all()),
            ])
            ->recordActions([
                Action::make('deliver')
                    ->label('Deliver now')
                    ->icon('heroicon-o-paper-airplane')
                    ->requiresConfirmation()
                    ->modalHeading('Deliver this intent')
                    ->modalDescription('Hands this conversion to the bound transport once. Delivery is idempotent per intent, and an intent that is already delivered is refused rather than sent twice — a duplicate conversion is a worse error than a missing one.')
                    // Hidden rather than disabled when nothing can send: an
                    // enabled button that quietly does nothing is how an
                    // operator concludes the destination is broken.
                    ->visible(fn (array $record): bool => Seams::transportIsBound()
                        && $record['status'] !== ForwardingStatus::Delivered->value)
                    ->action(function (array $record): void {
                        $intent = App::make(DeliverForwardingIntent::class)(
                            PanelTenant::current(),
                            (string) $record['intent_ref'],
                        );

                        Notification::make()
                            ->title($intent->status === ForwardingStatus::Delivered ? 'Delivered' : 'The destination refused it')
                            ->body($intent->status === ForwardingStatus::Delivered
                                ? 'Acknowledged as '.(string) $intent->acknowledgement.'.'
                                : (string) $intent->failure_reason)
                            ->status($intent->status === ForwardingStatus::Delivered ? 'success' : 'danger')
                            ->send();
                    }),
            ])
            // Typed against Model, and these records are arrays. Unwired here
            // because it would raise, and unwanted here anyway: an intent has
            // no page of its own.
            ->recordUrl(null)
            ->recordAction(null)
            ->toolbarActions([]);
    }

    private static function stateLabel(string $state): string
    {
        if ($state !== ForwardingStatus::Pending->value) {
            return $state === ForwardingStatus::Delivered->value ? 'Delivered' : 'Failed';
        }

        return Seams::transportIsBound() ? 'Waiting' : 'Waiting — '.Seams::NO_TRANSPORT;
    }

    /** @param  array<string, mixed>|null  $filters */
    private static function filterValue(?array $filters, string $name): ?string
    {
        $state = $filters[$name] ?? null;

        $value = is_array($state) ? ($state['value'] ?? null) : $state;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListForwardingIntentsPage::route('/'),
        ];
    }
}
