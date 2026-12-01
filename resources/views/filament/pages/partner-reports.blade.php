<x-filament-panels::page>
    @php
        $report = $this->report();
        $summary = $report['summary'];
        $trends = $this->trends();
        $money = fn ($value) => '€ '.number_format((float) $value, 2, ',', '.');
    @endphp

    <div class="business-report">
        <section class="business-report-toolbar">
            <div class="business-report-toolbar-copy">
                <span class="business-report-toolbar-icon"><x-heroicon-o-user-group /></span>
                <div>
                    <h2>Periodo e partner</h2>
                    <p>Confronta merce caricata, incassi, scarti e spese nel periodo selezionato.</p>
                </div>
            </div>
            @unless ($this->isPartnerAccount())
                <div class="business-report-period">
                    <label for="partner-report-partner">Partner</label>
                    <select id="partner-report-partner" wire:model.live="partnerId">
                        @foreach ($this->partnerOptions() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endunless
            <div class="business-report-period">
                <label for="partner-report-period">Raggruppamento</label>
                <select id="partner-report-period" wire:model.live="period">
                    <option value="day">Giorno</option>
                    <option value="week">Settimana</option>
                    <option value="month">Mese</option>
                </select>
            </div>
            <div class="business-report-period">
                <label for="partner-report-date">Data di riferimento</label>
                <input id="partner-report-date" type="date" wire:model.live="referenceDate">
                <span class="business-report-period-caption">{{ $this->periodLabel() }}</span>
            </div>
        </section>

        <section class="business-report-cards">
            @foreach ([
                ['purchases_gross', 'Merce acquistata', $summary['purchases_gross'], 'IVA inclusa', 'heroicon-o-shopping-cart', 'is-blue'],
                ['revenue_gross', 'Incassi registrati', $summary['revenue_gross'], 'Importi giornalieri lordi', 'heroicon-o-banknotes', 'is-green'],
                ['waste_amount', 'Scarti', $summary['waste_amount'], 'Perdita registrata', 'heroicon-o-trash', 'is-red'],
                ['expense_amount', 'Spese', $summary['expense_amount'], 'Costi aggiuntivi', 'heroicon-o-receipt-percent', 'is-violet'],
                ['estimated_result', 'Risultato stimato', $summary['estimated_result'], number_format($summary['estimated_margin_percentage'], 1, ',', '.').'% sugli incassi', 'heroicon-o-chart-bar', $summary['estimated_result'] >= 0 ? 'is-green' : 'is-red'],
            ] as [$key, $label, $value, $description, $icon, $tone])
                @php($trend = $trends[$key] ?? ['direction' => 'flat', 'percentage' => 0, 'favorable' => true])
                <article class="business-report-card {{ $tone }}">
                    <span class="business-report-card-icon"><x-dynamic-component :component="$icon" /></span>
                    <div class="business-report-card-copy">
                        <span class="business-report-card-label">{{ $label }}</span>
                        <strong class="business-report-card-value">{{ $money($value) }}</strong>
                        <span class="business-report-card-description">{{ $description }}</span>
                        <span
                            class="business-report-trend {{ $trend['direction'] === 'flat' ? 'is-flat' : ($trend['favorable'] ? 'is-positive' : 'is-negative') }}"
                            title="{{ $trend['direction'] === 'flat' ? 'Andamento stabile' : ($trend['favorable'] ? 'Andamento favorevole' : 'Andamento sfavorevole') }}"
                            aria-label="{{ $trend['direction'] === 'flat' ? 'Andamento stabile' : ($trend['favorable'] ? 'Andamento favorevole' : 'Andamento sfavorevole') }}"
                        >
                            @if ($trend['direction'] === 'flat')
                                <x-heroicon-m-minus />
                            @elseif ($trend['favorable'])
                                <x-heroicon-m-arrow-trending-up />
                            @else
                                <x-heroicon-m-arrow-trending-down />
                            @endif
                        </span>
                    </div>
                </article>
            @endforeach
            <article class="business-report-card is-blue">
                <span class="business-report-card-icon"><x-heroicon-o-truck /></span>
                <div class="business-report-card-copy">
                    <span class="business-report-card-label">Numero totale di consegne</span>
                    <strong class="business-report-card-value">{{ $summary['deliveries_count'] }}</strong>
                    <span class="business-report-card-description">Bolle nel periodo selezionato</span>
                </div>
            </article>
        </section>

        <div class="business-report-grid">
            <section class="business-report-section is-wide is-product" x-data="{ open: false }">
                <button type="button" class="business-report-section-heading is-toggle" x-on:click="open = ! open" x-bind:aria-expanded="open">
                    <span class="business-report-section-icon"><x-heroicon-o-cube /></span>
                    <span class="business-report-section-heading-text">
                        <h2>Merce caricata per prodotto</h2>
                        <p>Valore effettivamente fornito da Antonio ad Angela. Clicca per aprire.</p>
                    </span>
                    <x-heroicon-m-chevron-down class="business-report-section-toggle-icon" x-bind:class="{ 'is-open': open }" />
                </button>
                <div x-show="open" x-collapse x-cloak>
                    <div class="business-report-table-wrap">
                        <table class="business-report-table">
                            <thead><tr><th>Prodotto</th><th class="is-number">Quantità</th><th class="is-number">Netto</th><th class="is-number">IVA</th><th class="is-number">Totale</th></tr></thead>
                            <tbody>
                                @forelse ($report['products'] as $row)
                                    <tr>
                                        <td class="is-name">{{ $row->name }}</td>
                                        <td class="is-number">{{ rtrim(rtrim(number_format($row->quantity, 3, ',', '.'), '0'), ',') }} {{ $row->symbol }}</td>
                                        <td class="is-number">{{ $money($row->net) }}</td>
                                        <td class="is-number">{{ $money($row->tax) }}</td>
                                        <td class="is-number"><strong>{{ $money($row->gross) }}</strong></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="business-report-empty">Nessun carico nel periodo.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            @foreach ([
                ['Incassi giornalieri', $report['receipts'], 'receipt_date', 'gross_amount', 'is-receipts'],
                ['Scarti giornalieri', $report['wastes'], 'waste_date', 'amount', 'is-waste'],
                ['Spese', $report['expenses'], 'expense_date', 'amount', 'is-expenses'],
            ] as [$title, $rows, $dateField, $amountField, $tone])
                <section class="business-report-section {{ $tone }}" x-data="{ open: false }">
                    <button type="button" class="business-report-section-heading is-toggle" x-on:click="open = ! open" x-bind:aria-expanded="open">
                        <span class="business-report-section-icon"><x-heroicon-o-calendar-days /></span>
                        <span class="business-report-section-heading-text">
                            <h2>{{ $title }}</h2>
                            <p>Movimenti inseriti nel periodo. Clicca per aprire.</p>
                        </span>
                        <x-heroicon-m-chevron-down class="business-report-section-toggle-icon" x-bind:class="{ 'is-open': open }" />
                    </button>
                    <div x-show="open" x-collapse x-cloak>
                        <div class="business-report-table-wrap">
                            <table class="business-report-table">
                                <thead><tr><th>Data</th><th class="is-number">Importo</th></tr></thead>
                                <tbody>
                                    @forelse ($rows as $row)
                                        <tr><td class="is-name">{{ $row->{$dateField}->format('d/m/Y') }}</td><td class="is-number"><strong>{{ $money($row->{$amountField}) }}</strong></td></tr>
                                    @empty
                                        <tr><td colspan="2" class="business-report-empty">Nessun movimento.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
