<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Filament\Resources\Orders\Actions\OrderActions;
use App\Filament\Resources\Orders\Schemas\OrderFraudSection;
use App\Filament\Support\Admin;
use App\Models\Order;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'items']))
            ->defaultSort('created_at', 'desc')
            ->poll('60s')
            ->columns([
                TextColumn::make('id')->label('Order')->searchable()->weight('bold')->copyable()
                    ->description(fn (Order $r) => $r->created_at?->timezone('Asia/Dhaka')->format('d M, H:i')),
                TextColumn::make('kind')->label('Kind')->badge()->color('info') // only gift card / Plus purchases get a badge
                    ->getStateUsing(fn (Order $r) => $r->isGoods() ? null : (Order::KINDS[$r->kind] ?? $r->kind)),
                TextColumn::make('user.name')->label('Customer')->searchable(['name', 'phone'])
                    ->description(fn (Order $r) => $r->user?->phone),
                TextColumn::make('status')->badge()->sortable()
                    ->formatStateUsing(fn ($state) => Admin::ORDER_STATUS_LABELS[$state] ?? $state)
                    ->color(fn ($state) => Admin::ORDER_STATUS_COLORS[$state] ?? 'gray'),
                TextColumn::make('markets')->label('Stores')->badge()->color('gray')
                    ->state(fn (Order $r) => $r->items->pluck('market')->unique()->map(fn ($m) => ['amazon' => 'Amazon', 'flipkart' => 'Flipkart', 'myntra' => 'Myntra', 'nykaa' => 'Nykaa', 'ajio' => 'AJIO', 'lenskart' => 'Lenskart', 'meesho' => 'Meesho'][$m] ?? $m)->values()->all()),
                TextColumn::make('items_count')->label('Items')->state(fn (Order $r) => $r->items->sum('qty'))->alignEnd(),
                TextColumn::make('total_bdt')->label('Total')->formatStateUsing(fn ($state) => Admin::bdt($state))->sortable()->alignEnd(),
                TextColumn::make('payment_status')->label('Payment')->badge()
                    ->color(fn ($state) => Admin::PAYMENT_STATUS_COLORS[$state] ?? 'gray')
                    ->description(fn (Order $r) => $r->payment_method),
                TextColumn::make('fraud_level')->label('Risk')->badge()->toggleable() // fraud module
                    ->formatStateUsing(fn ($state, Order $r) => $r->fraud_review ? 'Review '.$r->fraud_score : ucfirst((string) $state))
                    ->color(fn ($state, Order $r) => $r->fraud_review ? 'danger' : (OrderFraudSection::COLORS[$state] ?? 'gray'))
                    ->placeholder('—'),
                TextColumn::make('tracking_code')->label('Tracking')->searchable()->toggleable()->placeholder('—'),
                TextColumn::make('address.district')->label('District')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('staff_notes')->label('Notes')->limit(30)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                // Gift card and Skydrop Plus purchases are hidden by default: they are not operations work.
                SelectFilter::make('kind')->label('Kind')->options(['goods' => 'Goods orders'] + Order::KINDS + ['all' => 'All kinds'])
                    ->default('goods')->selectablePlaceholder(false)
                    ->query(fn (Builder $query, array $data) => $query->when(($data['value'] ?? 'goods') !== 'all',
                        fn ($q) => $q->where('kind', $data['value'] ?? 'goods'))),
                SelectFilter::make('status')->multiple()->options(Admin::ORDER_STATUS_LABELS),
                SelectFilter::make('market')->label('Store')->options(Admin::MARKETS)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $m) => $q->whereHas('items', fn ($i) => $i->where('market', $m)))),
                SelectFilter::make('payment_status')->options(array_combine(array_keys(Admin::PAYMENT_STATUS_COLORS), array_map('ucfirst', array_keys(Admin::PAYMENT_STATUS_COLORS)))),
                SelectFilter::make('payment_method')->options(Order::PAYMENT_LABELS),
                TernaryFilter::make('fraud_review')->label('Needs fraud review'), // fraud module
                Filter::make('created_at')->label('Date')
                    ->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d)))
                    ->indicateUsing(fn (array $data) => array_filter([
                        ($data['from'] ?? null) ? 'From '.$data['from'] : null,
                        ($data['until'] ?? null) ? 'Until '.$data['until'] : null,
                    ])),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    OrderActions::verify(),
                    OrderActions::markPurchased(),
                    OrderActions::handToSkydrop(),
                    OrderActions::advance(),
                    OrderActions::notes(),
                    OrderActions::invoice(),
                    OrderActions::cancel(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make(OrderActions::bulk()),
            ]);
    }
}
