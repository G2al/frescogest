<x-filament-panels::page>
    @php
        $summary = $this->summary();
        $trends = $this->trends();
        $activityDescription = 'Ordini pagati: '.$summary['ordersCount'].' · Forniture partner: '.$summary['partnerSuppliesCount'];
        $cards = [
            ['revenue', 'Ricavi netti', $summary['revenue'], $activityDescription, 'heroicon-o-banknotes', 'is-green'],
            ['grossRevenue', 'Ricavi IVA inclusa', $summary['grossRevenue'], 'Totale realmente incassato', 'heroicon-o-currency-euro', 'is-teal'],
            ['tax', 'IVA sulle vendite', $summary['tax'], 'IVA complessiva del periodo', 'heroicon-o-receipt-percent', 'is-red'],
            ['purchaseTax', 'IVA sugli acquisti', $summary['purchaseTax'], 'IVA compresa nei costi della merce', 'heroicon-o-arrow-down-tray', 'is-blue'],
            ['vatBalance', 'Saldo IVA', $summary['vatBalance'], 'IVA vendite meno IVA acquisti', 'heroicon-o-scale', $summary['vatBalance'] >= 0 ? 'is-amber' : 'is-green'],
            ['discounts', 'Sconti concessi', $summary['discounts'], 'Riduzione netta applicata in bolla', 'heroicon-o-tag', 'is-pink'],
            ['costOfGoods', 'Food cost netto', $summary['costOfGoods'], 'Costo della merce venduta', 'heroicon-o-shopping-bag', 'is-cyan'],
            ['grossMargin', 'Margine lordo', $summary['grossMargin'], number_format($summary['marginPercentage'], 1, ',', '.').'% sui ricavi', 'heroicon-o-arrow-trending-up', 'is-orange'],
            ['extraCosts', 'Costi extra', $summary['extraCosts'], 'Movimenti registrati nel periodo', 'heroicon-o-receipt-percent', 'is-violet'],
            ['personnelCosts', 'Costo del personale', $summary['personnelCosts'], $this->periodType === 'month' ? 'Paghe del mese' : 'Conteggiato solo analizzando un mese intero', 'heroicon-o-identification', 'is-indigo'],
            ['operatingCosts', 'Costi operativi', $summary['operatingCosts'], 'Costi extra e costo del personale', 'heroicon-o-calculator', 'is-slate'],
            ['netResult', 'Risultato reale', $summary['netResult'], 'Margine al netto di tutti i costi operativi', 'heroicon-o-scale', $summary['netResult'] >= 0 ? 'is-green' : 'is-red'],
        ];
        $products = $this->products();
        $categories = $this->categories();
        $customers = $this->customers();
        $taxBreakdown = $this->taxBreakdown();
        $dailyBreakdown = $this->dailyBreakdown();
        $dayTotals = $this->dayTotals();
        $dayOrders = $this->dayOrders();
        $todayKey = now()->toDateString();
        $dayNames = ['Domenica', 'Lunedì', 'Martedì', 'Mercoledì', 'Giovedì', 'Venerdì', 'Sabato'];
        $monthNames = ['', 'Gen', 'Feb', 'Mar', 'Apr', 'Mag', 'Giu', 'Lug', 'Ago', 'Set', 'Ott', 'Nov', 'Dic'];
    @endphp

    <div class="business-report">
        <section class="business-report-toolbar">
            <div class="business-report-toolbar-copy">
                <span class="business-report-toolbar-icon">
                    <x-heroicon-o-calendar-days />
                </span>
                <div>
                    <h2>Periodo di analisi</h2>
                    <p>Confronta ordini pagati e forniture ai partner senza duplicare gli incassi dei partner.</p>
                </div>
            </div>

            <div class="business-report-period">
                <label for="business-report-period-type">Raggruppamento</label>
                <select id="business-report-period-type" wire:model.live="periodType">
                    <option value="day">Giorno</option>
                    <option value="week">Settimana</option>
                    <option value="month">Mese</option>
                </select>
            </div>
            <div class="business-report-period">
                @if ($this->periodType === 'month')
                    <label for="business-report-month">Mese analizzato</label>
                    <input id="business-report-month" type="month" wire:model.live="month">
                @else
                    <label for="business-report-reference-date">Data di riferimento</label>
                    <input id="business-report-reference-date" type="date" wire:model.live="referenceDate">
                @endif
                <span class="business-report-loading" wire:loading wire:target="month, periodType, referenceDate">Aggiornamento dati…</span>
            </div>
            <div class="business-report-period">
                <label id="business-report-customer-type-label">Tipologia cliente</label>
                <div
                    class="business-report-select"
                    wire:key="business-report-customer-type-select"
                    x-data="{ open: false, value: $wire.entangle('customerType').live, options: @js($this->customerTypeOptions()) }"
                    x-on:click.outside="open = false"
                    x-on:keydown.escape.window="open = false"
                >
                    <button
                        id="business-report-customer-type"
                        class="business-report-select-trigger"
                        type="button"
                        aria-labelledby="business-report-customer-type-label business-report-customer-type"
                        x-bind:aria-expanded="open"
                        x-on:click.stop="open = ! open"
                    >
                        <span x-text="options[value]"></span>
                        <x-heroicon-m-chevron-down x-bind:class="{ 'is-open': open }" />
                    </button>
                    <div class="business-report-select-menu" role="listbox" x-cloak x-show="open" x-transition.origin.top>
                        @foreach ($this->customerTypeOptions() as $value => $label)
                            <button
                                class="business-report-select-option"
                                type="button"
                                role="option"
                                x-bind:class="{ 'is-selected': value === @js($value) }"
                                x-bind:aria-selected="value === @js($value)"
                                x-on:click.stop="value = @js($value); open = false"
                            >
                                <span>{{ $label }}</span>
                                <x-heroicon-m-check />
                            </button>
                        @endforeach
                    </div>
                </div>
                <span class="business-report-loading" wire:loading wire:target="customerType">Aggiornamento dati…</span>
            </div>
        </section>

        <section class="business-report-cards" aria-label="Riepilogo economico">
            @foreach ($cards as [$key, $label, $value, $description, $icon, $tone])
                @php($trend = $trends[$key])
                <article class="business-report-card {{ $tone }}">
                    <span class="business-report-card-icon">
                        <x-dynamic-component :component="$icon" />
                    </span>
                    <div class="business-report-card-copy">
                        <span class="business-report-card-label">{{ $label }}</span>
                        <strong class="business-report-card-value">€ {{ number_format($value, 2, ',', '.') }}</strong>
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
        </section>

        <div class="business-report-grid">
            <section class="business-report-section is-wide is-daily" x-data="{ open: false }">
                <button type="button" class="business-report-section-heading is-toggle" x-on:click="open = ! open" x-bind:aria-expanded="open">
                    <span class="business-report-section-icon"><x-heroicon-o-calendar /></span>
                    <span class="business-report-section-heading-text">
                        <h2>Guadagno giorno per giorno</h2>
                        <p>Ricavi meno food cost meno costi extra di ogni giorno, con il totale di ogni settimana. Clicca per aprire.</p>
                    </span>
                    <x-heroicon-m-chevron-down class="business-report-section-toggle-icon" x-bind:class="{ 'is-open': open }" />
                </button>
                <div x-show="open" x-collapse x-cloak>
                    <div class="business-report-daily-filter">
                        <div class="business-report-period">
                            <label for="business-report-daily-from">Dal</label>
                            <input id="business-report-daily-from" type="date" wire:model.live="dailyFrom">
                        </div>
                        <div class="business-report-period">
                            <label for="business-report-daily-to">Al</label>
                            <input id="business-report-daily-to" type="date" wire:model.live="dailyTo">
                        </div>
                        @if ($dailyFrom)
                            <button type="button" class="business-report-daily-filter-reset" wire:click="resetDailyRange">Torna al mese intero</button>
                        @endif
                        <span class="business-report-loading" wire:loading wire:target="dailyFrom, dailyTo">Aggiornamento…</span>
                        <span class="business-report-daily-hint">Clicca un giorno per vedere le bolle di quella data.</span>
                    </div>
                    <div class="business-report-table-wrap">
                        <table class="business-report-table">
                            <thead>
                                <tr>
                                    <th>Giorno</th>
                                    <th class="is-number">Ricavi netti</th>
                                    <th class="is-number">Food cost</th>
                                    <th class="is-number">Guadagno</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($dailyBreakdown as $row)
                                    @if ($row->type === 'week')
                                        <tr class="business-report-week-total">
                                            <td class="is-name">Totale settimana {{ $row->date->format('d') }}–{{ $row->date_end->format('d') }} {{ $monthNames[(int) $row->date_end->format('n')] }}</td>
                                            <td class="is-number">€ {{ number_format($row->revenue, 2, ',', '.') }}</td>
                                            <td class="is-number">€ {{ number_format($row->cost, 2, ',', '.') }}</td>
                                            <td class="is-number"><strong>€ {{ number_format($row->margin, 2, ',', '.') }}</strong></td>
                                        </tr>
                                    @else
                                        <tr
                                            class="business-report-day-row @if ($row->date->toDateString() === $todayKey) business-report-today @endif"
                                            wire:click="showDay('{{ $row->date->toDateString() }}')"
                                        >
                                            <td class="is-name">{{ $dayNames[(int) $row->date->format('w')] }} {{ $row->date->format('d') }} {{ $monthNames[(int) $row->date->format('n')] }}</td>
                                            <td class="is-number">€ {{ number_format($row->revenue, 2, ',', '.') }}</td>
                                            <td class="is-number">€ {{ number_format($row->cost, 2, ',', '.') }}</td>
                                            <td class="is-number"><span class="business-report-margin">€ {{ number_format($row->margin, 2, ',', '.') }}</span></td>
                                        </tr>
                                    @endif
                                @empty
                                    <tr><td colspan="4" class="business-report-empty">Nessun dato nel periodo selezionato.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <section class="business-report-section is-wide is-tax" x-data="{ open: false }">
                <button type="button" class="business-report-section-heading is-toggle" x-on:click="open = ! open" x-bind:aria-expanded="open">
                    <span class="business-report-section-icon"><x-heroicon-o-receipt-percent /></span>
                    <span class="business-report-section-heading-text">
                        <h2>Riepilogo IVA</h2>
                        <p>IVA sulle vendite, IVA compresa negli acquisti e relativo saldo, suddivisi per aliquota. Clicca per aprire.</p>
                    </span>
                    <x-heroicon-m-chevron-down class="business-report-section-toggle-icon" x-bind:class="{ 'is-open': open }" />
                </button>
                <div x-show="open" x-collapse x-cloak>
                    <div class="business-report-table-wrap">
                        <table class="business-report-table">
                            <thead><tr><th>Aliquota</th><th class="is-number">Vendite nette</th><th class="is-number">IVA vendite</th><th class="is-number">Acquisti netti</th><th class="is-number">IVA acquisti</th><th class="is-number">Saldo IVA</th><th class="is-number">Vendite IVA inclusa</th></tr></thead>
                            <tbody>
                                @forelse ($taxBreakdown as $row)
                                    <tr><td class="is-name">IVA {{ number_format($row->tax_percentage, 2, ',', '.') }}%</td><td class="is-number">€ {{ number_format($row->taxable, 2, ',', '.') }}</td><td class="is-number"><strong>€ {{ number_format($row->tax, 2, ',', '.') }}</strong></td><td class="is-number">€ {{ number_format($row->purchase_taxable, 2, ',', '.') }}</td><td class="is-number">€ {{ number_format($row->purchase_tax, 2, ',', '.') }}</td><td class="is-number"><strong>€ {{ number_format($row->vat_balance, 2, ',', '.') }}</strong></td><td class="is-number">€ {{ number_format($row->gross, 2, ',', '.') }}</td></tr>
                                @empty
                                    <tr><td colspan="7" class="business-report-empty">Nessun dato IVA nel periodo.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
            <section class="business-report-section is-wide is-product" x-data="{ open: false }">
                <button type="button" class="business-report-section-heading is-toggle" x-on:click="open = ! open" x-bind:aria-expanded="open">
                    <span class="business-report-section-icon"><x-heroicon-o-cube /></span>
                    <span class="business-report-section-heading-text">
                        <h2>Redditività per prodotto</h2>
                        <p>Quantità vendute, ricavi, food cost e margine di ogni prodotto. Clicca per aprire.</p>
                    </span>
                    <x-heroicon-m-chevron-down class="business-report-section-toggle-icon" x-bind:class="{ 'is-open': open }" />
                </button>
                <div x-show="open" x-collapse x-cloak>
                    <div class="business-report-table-wrap">
                        <table class="business-report-table">
                            <thead>
                                <tr>
                                    <th>Prodotto</th>
                                    <th class="is-number">Quantità</th>
                                    <th class="is-number">Ricavi netti</th>
                                    <th class="is-number">Food cost</th>
                                    <th class="is-number">Margine</th>
                                    <th class="is-number">Margine %</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($products as $row)
                                    @php($marginPercentage = (float) $row->revenue > 0 ? (float) $row->margin / (float) $row->revenue * 100 : 0)
                                    <tr>
                                        <td class="is-name">{{ $row->product_name }}</td>
                                        <td class="is-number">{{ rtrim(rtrim(number_format($row->quantity, 3, ',', '.'), '0'), ',') }} {{ $row->unit_of_measure_symbol }}</td>
                                        <td class="is-number">€ {{ number_format($row->revenue, 2, ',', '.') }}</td>
                                        <td class="is-number">€ {{ number_format($row->cost, 2, ',', '.') }}</td>
                                        <td class="is-number"><strong>€ {{ number_format($row->margin, 2, ',', '.') }}</strong></td>
                                        <td class="is-number"><span class="business-report-margin">{{ number_format($marginPercentage, 1, ',', '.') }}%</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="business-report-empty">Nessun ordine pagato nel periodo selezionato.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <section class="business-report-section is-category" x-data="{ open: false }">
                <button type="button" class="business-report-section-heading is-toggle" x-on:click="open = ! open" x-bind:aria-expanded="open">
                    <span class="business-report-section-icon"><x-heroicon-o-tag /></span>
                    <span class="business-report-section-heading-text">
                        <h2>Redditività per categoria</h2>
                        <p>Confronto economico tra le categorie vendute. Clicca per aprire.</p>
                    </span>
                    <x-heroicon-m-chevron-down class="business-report-section-toggle-icon" x-bind:class="{ 'is-open': open }" />
                </button>
                <div x-show="open" x-collapse x-cloak>
                    <div class="business-report-table-wrap">
                        <table class="business-report-table">
                            <thead>
                                <tr>
                                    <th>Categoria</th>
                                    <th class="is-number">Ricavi</th>
                                    <th class="is-number">Costo</th>
                                    <th class="is-number">Margine</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($categories as $row)
                                    <tr>
                                        <td class="is-name">{{ $row->name }}</td>
                                        <td class="is-number">€ {{ number_format($row->revenue, 2, ',', '.') }}</td>
                                        <td class="is-number">€ {{ number_format($row->cost, 2, ',', '.') }}</td>
                                        <td class="is-number"><span class="business-report-margin">€ {{ number_format($row->margin, 2, ',', '.') }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="business-report-empty">Nessuna categoria disponibile nel periodo.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <section class="business-report-section is-recipient" x-data="{ open: false }">
                <button type="button" class="business-report-section-heading is-toggle" x-on:click="open = ! open" x-bind:aria-expanded="open">
                    <span class="business-report-section-icon"><x-heroicon-o-users /></span>
                    <span class="business-report-section-heading-text">
                        <h2>Forniture per destinatario</h2>
                        <p>Clienti e partner ordinati per valore delle forniture registrate. Clicca per aprire.</p>
                    </span>
                    <x-heroicon-m-chevron-down class="business-report-section-toggle-icon" x-bind:class="{ 'is-open': open }" />
                </button>
                <div x-show="open" x-collapse x-cloak>
                    <div class="business-report-table-wrap">
                        <table class="business-report-table">
                            <thead>
                                <tr>
                                    <th>Destinatario</th>
                                    <th>Tipo</th>
                                    <th class="is-number">Movimenti</th>
                                    <th class="is-number">Ricavi</th>
                                    <th class="is-number">Margine</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($customers as $row)
                                    <tr>
                                        <td class="is-name">{{ $row->display_name }}</td>
                                        <td><span class="business-report-source">{{ $row->recipient_type }}</span></td>
                                        <td class="is-number">{{ $row->orders_count }}</td>
                                        <td class="is-number">€ {{ number_format($row->revenue, 2, ',', '.') }}</td>
                                        <td class="is-number"><span class="business-report-margin">€ {{ number_format($row->margin, 2, ',', '.') }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="business-report-empty">Nessuna fornitura disponibile nel periodo.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </div>

        @if ($selectedDay && $dayTotals)
            <div class="business-report-day-modal-backdrop" wire:click="closeDay"></div>
            <div class="business-report-day-modal" role="dialog" aria-modal="true">
                <div class="business-report-day-modal-panel">
                    <button type="button" class="business-report-day-modal-close" wire:click="closeDay" aria-label="Chiudi">
                        <x-heroicon-o-x-mark />
                    </button>
                    <header class="business-report-day-modal-header">
                        <span class="business-report-section-icon"><x-heroicon-o-calendar /></span>
                        <div>
                            <h2>{{ $dayNames[(int) $dayTotals->date->format('w')] }} {{ $dayTotals->date->format('d') }} {{ $monthNames[(int) $dayTotals->date->format('n')] }} {{ $dayTotals->date->format('Y') }}</h2>
                            <p>Bolle e forniture registrate in questa data.</p>
                        </div>
                    </header>
                    <div class="business-report-day-modal-totals">
                        <div><span>Ricavi netti</span><strong>€ {{ number_format($dayTotals->revenue, 2, ',', '.') }}</strong></div>
                        <div><span>Food cost</span><strong>€ {{ number_format($dayTotals->cost, 2, ',', '.') }}</strong></div>
                        <div><span>Costi extra</span><strong>€ {{ number_format($dayTotals->extra_costs, 2, ',', '.') }}</strong></div>
                        <div class="is-margin"><span>Guadagno</span><strong>€ {{ number_format($dayTotals->margin, 2, ',', '.') }}</strong></div>
                    </div>
                    <div class="business-report-table-wrap">
                        <table class="business-report-table">
                            <thead>
                                <tr>
                                    <th>Destinatario</th>
                                    <th>Tipo</th>
                                    <th class="is-number">Ricavi</th>
                                    <th class="is-number">Margine</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($dayOrders as $row)
                                    <tr>
                                        <td class="is-name">{{ $row->display_name }}</td>
                                        <td><span class="business-report-source">{{ $row->recipient_type }}</span></td>
                                        <td class="is-number">€ {{ number_format($row->revenue, 2, ',', '.') }}</td>
                                        <td class="is-number"><span class="business-report-margin">€ {{ number_format($row->margin, 2, ',', '.') }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="business-report-empty">Nessuna bolla in questa data.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
