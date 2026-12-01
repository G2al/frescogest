import { api, currentUser } from './api.js?v=20260720.5';
import { notify } from './ui.js?v=20260902.3';
import { shareOrDownload } from './share-or-download.js?v=20261201.1';

document.body.classList.add('account-page');

function currency(value) {
    return Number(value).toLocaleString('it-IT', { style: 'currency', currency: 'EUR' });
}

function quantity(value) {
    return Number(value).toLocaleString('it-IT', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 3,
    });
}

function escapeHtml(value) {
    const element = document.createElement('div');
    element.textContent = value ?? '';
    return element.innerHTML;
}

function formatDate(value) {
    return new Date(value).toLocaleDateString('it-IT', { day: '2-digit', month: 'long', year: 'numeric' });
}

function deliveryCard(document_) {
    return `<article class="order-card reveal">
        <div class="order-card-header">
            <div><span class="order-card-label">Bolla</span><strong>${escapeHtml(document_.document_number)}</strong></div>
            <button type="button" class="btn btn-small" data-download="${document_.id}">
                <i data-lucide="download"></i><span>Scarica</span>
            </button>
        </div>
        <footer class="order-card-footer">
            <div><span>Emessa il</span><time>${formatDate(document_.issued_at)}</time></div>
            <div class="order-card-total"><span>Totale</span><strong>${currency(document_.total_gross)}</strong></div>
        </footer>
    </article>`;
}

function productRow(product) {
    return `<article class="order-card reveal">
        <div class="order-card-header">
            <div><span class="order-card-label">Prodotto</span><strong>${escapeHtml(product.name)}</strong></div>
        </div>
        <footer class="order-card-footer">
            <div><span>Quantità</span><time>${quantity(product.quantity)} ${escapeHtml(product.symbol || '')}</time></div>
            <div class="order-card-total"><span>Speso</span><strong>${currency(product.gross)}</strong></div>
        </footer>
    </article>`;
}

async function loadReport() {
    const period = document.querySelector('#account-period').value;
    const date = document.querySelector('#account-date').value;
    const { data } = await api(`/account/report?period=${period}&date=${date}`);

    document.querySelector('#account-total').textContent = currency(data.summary.purchases_gross);
    document.querySelector('#account-deliveries-count').textContent = data.summary.deliveries_count;
    document.querySelector('#account-period-label').textContent =
        `${formatDate(data.period.from)} – ${formatDate(data.period.to)}`;

    const deliveriesRoot = document.querySelector('#account-deliveries');
    deliveriesRoot.innerHTML = data.deliveries.length
        ? data.deliveries.map(deliveryCard).join('')
        : '<div class="empty">Nessuna bolla in questo periodo.</div>';

    const productsRoot = document.querySelector('#account-products');
    productsRoot.innerHTML = data.products.length
        ? data.products.map(productRow).join('')
        : '<div class="empty">Nessun prodotto acquistato in questo periodo.</div>';

    deliveriesRoot.querySelectorAll('[data-download]').forEach(button => {
        button.addEventListener('click', () => {
            shareOrDownload(`/api/v1/account/deliveries/${button.dataset.download}`);
        });
    });
}

async function init() {
    if (!await currentUser()) {
        location.href = '/login.html?next=/account.html';
        return;
    }

    const dateInput = document.querySelector('#account-date');
    dateInput.value = new Date().toISOString().slice(0, 10);

    document.querySelector('#account-period').addEventListener('change', () => loadReport().catch(error => notify(error.message, 'error')));
    dateInput.addEventListener('change', () => loadReport().catch(error => notify(error.message, 'error')));

    await loadReport();
}

init().catch(error => notify(error.message, 'error'));
