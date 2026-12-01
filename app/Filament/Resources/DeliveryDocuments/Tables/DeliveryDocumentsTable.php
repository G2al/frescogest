<?php

namespace App\Filament\Resources\DeliveryDocuments\Tables;

use App\Filament\Resources\DeliveryDocuments\Actions\EditOrderDeliveryDocumentAction;
use App\Filament\Resources\Partners\Actions\DeletePartnerDeliveryDocumentAction;
use App\Filament\Resources\Partners\Actions\EditPartnerDeliveryDocumentAction;
use App\Models\Customer;
use App\Models\DeliveryDocument;
use App\Models\Partner;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Component;

class DeliveryDocumentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('document_number')->label('Numero')->searchable()->sortable(),
                TextColumn::make('revision')->label('Revisione')->prefix('Rev. '),
                TextColumn::make('recipient_sequence_number')->label('N. bolla cliente')->suffix('ª')
                    ->tooltip('Numero progressivo solo tra le bolle di questo destinatario, non sostituisce il numero ufficiale'),
                TextColumn::make('order.order_number')->label('Ordine')->searchable()->placeholder('Bolla partner'),
                TextColumn::make('recipient_name')->label('Ricevente'),
                TextColumn::make('recipient_type')->label('Tipo')->badge()->color(fn (string $state): string => $state === 'Partner' ? 'warning' : 'info'),
                TextColumn::make('issued_at')->label('Emessa il')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('payment_method_snapshot')->label('Pagamento')->placeholder('Da concordare'),
                TextColumn::make('discount_percentage')->label('Sconto')->suffix('%')->sortable(),
                TextColumn::make('total_net')->label('Netto')->money('EUR')->sortable(),
                TextColumn::make('total_tax')->label('IVA')->money('EUR')->sortable(),
                TextColumn::make('total_gross')->label('IVA inclusa')->money('EUR')->sortable(),
            ])
            ->filters([
                SelectFilter::make('customer_id')
                    ->label('Cliente')
                    ->visible(fn (): bool => auth('admin')->user()?->hasAdminPanelRole() === true)
                    ->options(fn (): array => Customer::query()->orderBy('company_name')->get()->mapWithKeys(fn (Customer $customer): array => [$customer->id => $customer->display_name])->all())
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $documents, $customerId): Builder => $documents->whereHas('order', fn (Builder $orders): Builder => $orders->where('customer_id', $customerId)))),
                SelectFilter::make('partner_id')
                    ->label('Partner')
                    ->visible(fn (): bool => auth('admin')->user()?->hasAdminPanelRole() === true)
                    ->options(fn (): array => Partner::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                Filter::make('issued_at')
                    ->label('Periodo')
                    ->schema([
                        DatePicker::make('from')->label('Dal'),
                        DatePicker::make('until')->label('Al'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $documents, $date): Builder => $documents->whereDate('issued_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $documents, $date): Builder => $documents->whereDate('issued_at', '<=', $date))),
            ])
            ->defaultSort('issued_at', 'desc')
            ->recordActions([
                Action::make('download')->label('Scarica')->icon('heroicon-o-arrow-down-tray')->iconButton()->tooltip('Scarica bolla')
                    ->action(function (DeliveryDocument $record, Component $livewire): void {
                        $url = route('admin.delivery-documents.show', $record);
                        $livewire->js('ilParadisoShareOrDownload('.json_encode($url).')');
                    }),
                EditPartnerDeliveryDocumentAction::make()
                    ->visible(fn (DeliveryDocument $record): bool => auth('admin')->user()?->hasAdminPanelRole() === true
                        && filled($record->partner_id) && blank($record->order_id)),
                EditOrderDeliveryDocumentAction::make()
                    ->visible(fn (DeliveryDocument $record): bool => auth('admin')->user()?->hasAdminPanelRole() === true
                        && filled($record->order_id)),
                DeletePartnerDeliveryDocumentAction::make()
                    ->visible(fn (DeliveryDocument $record): bool => auth('admin')->user()?->hasAdminPanelRole() === true
                        && filled($record->partner_id) && blank($record->order_id)),
            ])
            ->toolbarActions([
                Action::make('downloadFiltered')
                    ->label('Scarica PDF risultati filtrati')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('success')
                    ->visible(fn (): bool => auth('admin')->user()?->hasAdminPanelRole() === true)
                    ->action(function (ListRecords $livewire): void {
                        $ids = $livewire->getFilteredSortedTableQuery()?->pluck('delivery_documents.id')->all() ?? [];

                        if ($ids === []) {
                            return;
                        }

                        $url = route('admin.delivery-documents.export', ['documents' => implode(',', $ids)]);
                        $livewire->js('ilParadisoShareOrDownload('.json_encode($url).')');
                    }),
                BulkAction::make('downloadBook')
                    ->label('Scarica PDF selezionati')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('success')
                    ->visible(fn (): bool => auth('admin')->user()?->hasAdminPanelRole() === true)
                    ->action(function (Collection $records, Component $livewire): void {
                        $url = route('admin.delivery-documents.export', ['documents' => implode(',', $records->modelKeys())]);
                        $livewire->js('ilParadisoShareOrDownload('.json_encode($url).')');
                    }),
            ]);
    }
}
