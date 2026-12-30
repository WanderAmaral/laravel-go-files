const activity = document.getElementById('activity');
const warning = document.getElementById('activity-error');
const tracking = document.getElementById('tracking');
const message = document.getElementById('batch-message');
const connection = document.getElementById('connection');
const cancelBatch = document.getElementById('cancel-batch');
const downloadReport = document.getElementById('download-report');
const owned = new Set(JSON.parse(tracking.dataset.uploads));
const csrf = document.querySelector('#upload-form [name="_token"]').value;
let previous = '';
let batchId = null;
let recovered = false;
let processing = false;
let polling;
let pendingRequest;
let stream;
let useStream = tracking.dataset.stream === '1' && 'EventSource' in window;

function newUploadKey() {
    return crypto.randomUUID?.() ?? 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
        const n = crypto.getRandomValues(new Uint8Array(1))[0] & 15;
        return (c === 'x' ? n : (n & 3) | 8).toString(16);
    });
}

function followBatch(id, replayed = false, created = false) {
    if (created) owned.add(id);
    if (batchId !== id) resetFilters();
    batchId = id;
    recovered = replayed;
    processing = Boolean(id);
    tracking.hidden = !id;
    document.getElementById('jobs-title').textContent = id ? 'Arquivos do lote' : 'Arquivos recentes';
    cancelBatch.hidden = downloadReport.hidden = true;
    tracking.dataset.state = 'pending';
    message.textContent = 'Consultando o lote…';
    refreshActivity();
}

// Os diálogos nativos cuidam do foco, do teclado e da tecla Esc.
const theme = document.getElementById('theme-button');
function updateTheme(dark) {
    document.documentElement.dataset.theme = dark ? 'dark' : 'light';
    theme.setAttribute('aria-pressed', String(dark));
    theme.querySelector('use').setAttribute('href', dark ? '#sun' : '#moon');
}
updateTheme(document.documentElement.dataset.theme === 'dark');
theme.onclick = () => {
    updateTheme(document.documentElement.dataset.theme !== 'dark');
    try { localStorage.setItem('theme', document.documentElement.dataset.theme); } catch {}
};

const lab = document.getElementById('lab');
const labNav = document.getElementById('lab-nav');
const overviewNav = document.getElementById('overview-nav');
function setLaboratory(open) {
    lab.hidden = !open;
    const title = open ? 'Laboratório de idempotência' : 'Visão geral';
    document.title = title + ' · Laravel Go Files';
    document.getElementById('page-title').textContent = title;
    document.querySelector('.subtitle').textContent = open
        ? 'Veja o que acontece quando você repete um envio.'
        : 'Acompanhe os envios e o processamento dos seus arquivos TXT.';
    (open ? labNav : overviewNav).setAttribute('aria-current', 'page');
    (open ? overviewNav : labNav).removeAttribute('aria-current');
}
labNav.onclick = () => setLaboratory(true);
overviewNav.onclick = () => setLaboratory(false);
document.getElementById('guide-lab').onclick = () => {
    document.getElementById('guide').close();
    setLaboratory(true);
    labNav.focus();
};

document.addEventListener('click', event => {
    const button = event.target.closest('[data-open], [data-close], [data-batch]');
    if (!button) return;
    button.closest('dialog')?.close();
    if (button.dataset.open) document.getElementById(button.dataset.open).showModal();
    if (button.dataset.batch) {
        followBatch(button.dataset.batch);
        tracking.scrollIntoView({block: 'start'});
    }
});

document.getElementById('show-all').onclick = () => followBatch(null);
const cancelDialog = document.getElementById('cancel');
cancelBatch.onclick = () => cancelDialog.showModal();
document.getElementById('confirm-cancel').onclick = async () => {
    const id = batchId;
    cancelDialog.close();
    cancelBatch.disabled = true;
    const notice = document.getElementById('notice');
    notice.hidden = true;
    try {
        const response = await fetch('/batches/' + id + '/cancel', {
            method: 'POST',
            headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'}
        });
        if (!response.ok) throw new Error(response.status);
        if (id === batchId) refreshActivity();
    } catch {
        notice.textContent = 'Não foi possível confirmar o cancelamento. Confira o lote e a sessão.';
        notice.hidden = false;
    } finally {
        cancelBatch.disabled = false;
    }
};

// A busca é local. O histórico carrega até 20 arquivos e um lote pode ter até 100.
const search = document.getElementById('search-input');
const filter = document.getElementById('status-filter');
const perPage = 6;
let page = 1;
function resetFilters() {
    search.value = filter.value = '';
    page = 1;
    filterResults();
}
function filterResults() {
    const rows = [...document.querySelectorAll('#results tbody tr')];
    const term = search.value.toLocaleLowerCase('pt-BR').trim();
    const matches = rows.filter(row =>
        (!filter.value || row.dataset.status === filter.value)
        && row.cells[0].textContent.toLocaleLowerCase('pt-BR').includes(term)
    );
    const pages = Math.max(1, Math.ceil(matches.length / perPage));
    page = Math.max(1, Math.min(pages, page));
    const first = (page - 1) * perPage;
    const visible = matches.slice(first, first + perPage);
    rows.forEach(row => row.hidden = !visible.includes(row));
    search.disabled = filter.disabled = !rows.length;
    const table = document.querySelector('#results table');
    if (table) table.hidden = !matches.length;
    document.getElementById('no-matches').hidden = !rows.length || !!matches.length;
    document.querySelector('.table-footer').hidden = !matches.length;
    document.querySelector('.pagination').hidden = pages === 1;
    document.getElementById('previous').disabled = page === 1;
    document.getElementById('next').disabled = page === pages;
    document.getElementById('page-number').textContent = page + ' / ' + pages;
    const range = (first + 1) + '–' + (first + visible.length) + ' de ' + matches.length;
    document.getElementById('result-count').textContent = matches.length === 1 ? '1 arquivo' : range + ' arquivos';
}
search.oninput = filter.onchange = () => { page = 1; filterResults(); };
document.getElementById('reset-filter').onclick = resetFilters;
document.getElementById('previous').onclick = () => { page--; filterResults(); };
document.getElementById('next').onclick = () => { page++; filterResults(); };

// Atualizar só os blocos que mudaram preserva o foco, o texto da busca e a página atual.
const lastHTML = new Map();
function renderActivity(html) {
    warning.hidden = true;
    if (html !== previous) {
        const template = document.createElement('template');
        template.innerHTML = html;
        for (const block of [...template.content.children]) {
            const content = block.outerHTML;
            if (lastHTML.get(block.id) === content) continue;
            lastHTML.set(block.id, content);
            document.getElementById(block.id).replaceWith(block);
            if (block.id === 'results') filterResults();
        }
        previous = html;
    }
    const batch = activity.querySelector('[data-done]')?.dataset;
    if (!batchId || !batch) return;
    processing = batch.done !== batch.total;
    const failed = Number(batch.failed);
    const cancelled = Number(batch.cancelled);
    const label = processing ? 'Em andamento' : cancelled ? 'Cancelado' : failed ? 'Finalizado com falhas' : 'Concluído';
    tracking.dataset.state = processing ? 'pending' : failed || cancelled ? 'error' : 'done';
    const text = (recovered ? 'Envio recuperado · ' : '') + label + ' · ' + batch.done + ' de ' + batch.total + ' finalizados'
        + (failed ? ' · Falhas ' + failed : '') + (cancelled ? ' · Cancelados ' + cancelled : '');
    if (message.textContent !== text) message.textContent = text;
    cancelBatch.hidden = !owned.has(batchId) || !processing;
    downloadReport.hidden = !owned.has(batchId) || processing;
    downloadReport.href = '/batches/' + batchId + '/report';
}

// O histórico usa consultas periódicas. Durante a leitura, o Laravel pode enviar mudanças via SSE.
function listenForUpdates() {
    const source = new EventSource('/api/activity/stream?batch=' + encodeURIComponent(batchId));
    stream = source;
    connection.textContent = 'Ao vivo via SSE';
    function stop() {
        if (source !== stream) return;
        source.close();
        stream = null;
        connection.textContent = 'Atualização automática';
        polling = setTimeout(refreshActivity, processing ? 650 : 2000);
    }
    source.addEventListener('update', event => {
        if (source !== stream) return;
        renderActivity(JSON.parse(event.data).html);
        if (!processing) stop();
    });
    source.addEventListener('end', stop);
    source.onerror = () => {
        if (stream !== source) return;
        useStream = false;
        stop();
    };
}

async function refreshActivity() {
    clearTimeout(polling);
    stream?.close();
    stream = null;
    connection.textContent = 'Atualização automática';
    pendingRequest?.abort();
    const controller = new AbortController();
    pendingRequest = controller;
    const timeout = setTimeout(() => controller.abort(), 10000);
    try {
        const url = batchId ? '/api/activity?batch=' + encodeURIComponent(batchId) : '/api/activity';
        const response = await fetch(url, {signal: controller.signal});
        if (controller !== pendingRequest) return;
        if (response.status === 404 && batchId) return followBatch(null);
        if (!response.ok) throw new Error(response.status);
        const html = await response.text();
        if (controller !== pendingRequest) return;
        renderActivity(html);
        if (processing && useStream) listenForUpdates();
    } catch {
        if (controller === pendingRequest) warning.hidden = false;
    } finally {
        clearTimeout(timeout);
        if (controller === pendingRequest && !stream) polling = setTimeout(refreshActivity, processing ? 650 : 2000);
    }
}
refreshActivity();
