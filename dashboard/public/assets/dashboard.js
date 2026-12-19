const toggleUpload = document.querySelector('.new-upload');
const uploadPanel = document.getElementById('upload-panel');
function setUploadOpen(open) {
    uploadPanel.hidden = !open;
    toggleUpload.setAttribute('aria-expanded', String(open));
    toggleUpload.textContent = open ? 'Fechar envio' : '＋ Enviar arquivos';
}
toggleUpload.addEventListener('click', () => setUploadOpen(uploadPanel.hidden));
document.addEventListener('click', event => {
    if (event.target.closest('a[href="#upload-title"]')) setUploadOpen(true);
});
const activity = document.getElementById('activity');
const warning = document.getElementById('activity-error');
let previous = '';
const tracking = document.getElementById('tracking');
const message = document.getElementById('batch-message');
let batchId = null;
let polling;
let pendingRequest;
let processing = false;

function followBatch(id, replayed = false) {
    batchId = id;
    processing = Boolean(id);
    tracking.hidden = !id;
    tracking.dataset.state = 'pending';
    message.textContent = replayed ? 'Envio recuperado sem duplicar arquivos.' : 'Envio recebido. Aguardando a engine…';
    refreshActivity();
}
document.getElementById('show-all').onclick = () => followBatch(null);

// Cancela a consulta anterior para que um lote antigo não sobrescreva o atual.
async function refreshActivity() {
    clearTimeout(polling);
    pendingRequest?.abort();
    const controller = new AbortController();
    pendingRequest = controller;
    const timeout = setTimeout(() => controller.abort(), 10000);
    try {
        const url = batchId ? '/api/activity?batch=' + encodeURIComponent(batchId) : '/api/activity';
        const response = await fetch(url, {signal: controller.signal});
        if (response.status === 404 && batchId) return followBatch(null);
        if (!response.ok) throw new Error(response.status);
        const html = await response.text();
        if (controller !== pendingRequest) return;
        if (html !== previous) {
            const template = document.createElement('template');
            template.innerHTML = html;
            const sections = Array.from(template.content.children);
            if (sections.length !== activity.children.length) {
                activity.replaceChildren(...sections);
            } else {
                sections.forEach((section, index) => {
                    const current = activity.children[index];
                    if (current.isEqualNode(section)) return;
                    const scroll = current.querySelector('.results')?.scrollLeft ?? 0;
                    current.replaceWith(section);
                    const results = section.querySelector('.results');
                    if (results) results.scrollLeft = scroll;
                });
            }
            previous = html;
        }
        const batch = activity.querySelector('[data-done]')?.dataset;
        if (batchId && batch) {
            processing = batch.done !== batch.total;
            const failed = Number(batch.failed);
            tracking.dataset.state = processing ? 'pending' : failed ? 'error' : 'done';
            const label = processing ? 'Processamento em andamento' : failed ? 'Finalizado com falhas' : 'Processamento concluído';
            const text = label + ' · ' + batch.done + ' de ' + batch.total + ' finalizados' + (failed ? ' · Falhas: ' + failed : '');
            if (message.textContent !== text) message.textContent = text;
        }
        warning.hidden = true;
    } catch {
        if (controller === pendingRequest) warning.hidden = false;
    } finally {
        clearTimeout(timeout);
        if (controller === pendingRequest) polling = setTimeout(refreshActivity, processing ? 650 : 2000);
    }
}
refreshActivity();

(() => {
    const input = document.getElementById('file-input');
    const dropzone = document.getElementById('upload-dropzone');
    const form = document.getElementById('upload-form');
    const queue = document.getElementById('file-queue');
    const queueSummary = document.getElementById('queue-summary');
    const fileList = document.getElementById('file-list');
    const status = document.getElementById('upload-status');
    const submitButton = document.getElementById('submit-upload');
    const selectedFiles = [];

    // Uma seleção nova ganha outro UUID. Uma falha de rede mantém a chave anterior.
    function syncFileInput(changed = true) {
        if (changed) key.value = crypto.randomUUID?.() ?? 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
            const n = crypto.getRandomValues(new Uint8Array(1))[0] & 15;
            return (c === 'x' ? n : (n & 3) | 8).toString(16);
        });
        submitButton.textContent = 'Enviar arquivos';
        const transfer = new DataTransfer();
        selectedFiles.forEach((file) => transfer.items.add(file));
        input.files = transfer.files;
        submitButton.disabled = selectedFiles.length === 0;
    }

    function formatSize(bytes) {
        if (bytes < 1024) return `${bytes} B`;

        const units = ['KB', 'MB', 'GB', 'TB'];
        let size = bytes;

        for (const unit of units) {
            size /= 1024;
            if (size < 1024 || unit === units[units.length - 1]) {
                return `${size.toLocaleString('pt-BR', { maximumFractionDigits: 1 })} ${unit}`;
            }
        }
    }

    function renderFiles() {
        fileList.replaceChildren();
        queue.hidden = selectedFiles.length === 0;

        const totalSize = selectedFiles.reduce((total, file) => total + file.size, 0);
        const count = selectedFiles.length;
        queueSummary.textContent = `${count} ${count === 1 ? 'arquivo selecionado' : 'arquivos selecionados'} · ${formatSize(totalSize)}`;

        selectedFiles.forEach((file, index) => {
            const item = document.createElement('li');
            item.className = 'file-item';

            const badge = document.createElement('span');
            badge.className = 'file-badge';
            badge.setAttribute('aria-hidden', 'true');
            badge.textContent = 'TXT';

            const details = document.createElement('div');
            details.className = 'file-details';

            const name = document.createElement('p');
            name.className = 'file-name';
            name.textContent = file.name;

            const meta = document.createElement('span');
            meta.className = 'file-meta';
            meta.textContent = `${formatSize(file.size)} · Selecionado localmente`;

            const remove = document.createElement('button');
            remove.className = 'remove-file';
            remove.type = 'button';
            remove.textContent = 'Remover';
            remove.setAttribute('aria-label', `Remover ${file.name} da seleção`);
            remove.addEventListener('click', () => {
                selectedFiles.splice(index, 1);
                syncFileInput();
                renderFiles();
                status.textContent = selectedFiles.length
                    ? 'Arquivo removido da lista. Envie os restantes quando estiver pronto.'
                    : 'Seleção limpa. Nenhum arquivo foi enviado.';
            });

            details.append(name, meta);
            item.append(badge, details, remove);
            fileList.append(item);
        });
    }

    function addFiles(files) {
        const accepted = [];
        let ignored = 0;

        Array.from(files).forEach((file) => {
            if (file.name.toLowerCase().endsWith('.txt')) {
                accepted.push(file);
            } else {
                ignored += 1;
            }
        });

        if (!accepted.length) {
            syncFileInput(false);
            status.textContent = 'Selecione arquivos .txt.';
            return;
        }
        selectedFiles.push(...accepted);
        syncFileInput();
        renderFiles();

        if (accepted.length && ignored) {
            status.textContent = `${accepted.length} arquivo(s) .txt selecionado(s); ${ignored} item(ns) ignorado(s). Clique em Enviar arquivos para continuar.`;
        } else if (accepted.length) {
            status.textContent = `${accepted.length} arquivo(s) .txt selecionado(s). Clique em Enviar arquivos para continuar.`;

        }
    }

    input.addEventListener('change', () => {
        addFiles(input.files || []);
    });

    dropzone.addEventListener('dragover', (event) => {
        event.preventDefault();
        dropzone.classList.add('is-dragging');
    });

    dropzone.addEventListener('dragleave', (event) => {
        if (!dropzone.contains(event.relatedTarget)) {
            dropzone.classList.remove('is-dragging');
        }
    });

    dropzone.addEventListener('drop', (event) => {
        event.preventDefault();
        dropzone.classList.remove('is-dragging');
        addFiles(event.dataTransfer?.files || []);
    });

    document.getElementById('clear-files').addEventListener('click', () => {
        selectedFiles.length = 0;
        syncFileInput();
        renderFiles();
        status.textContent = 'Seleção limpa. Nenhum arquivo foi enviado.';
    });

    let busy = false;
    const progress = document.getElementById('transfer');
    const key = form.elements.namedItem('key');

    function setBusy(value) {
        busy = value;
        form.inert = value;
        toggleUpload.disabled = value;
        submitButton.disabled = value || !selectedFiles.length;
        progress.hidden = !value;
        form.setAttribute('aria-busy', String(value));
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        if (busy || !selectedFiles.length) return;
        if (selectedFiles.length > 100 || selectedFiles.reduce((sum, f) => sum + f.size, 0) > 104857600) {
            status.textContent = 'Selecione até 100 arquivos e 100 MB por envio.';
            return;
        }
        const body = new FormData(form);
        // O progresso do XHR mede o envio. Depois, /api/activity acompanha o Go.
        const xhr = new XMLHttpRequest();
        xhr.open('POST', form.action);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.responseType = 'json';
        xhr.timeout = 120000;
        progress.value = 0;
        setBusy(true);
        submitButton.textContent = 'Enviando…';
        status.textContent = 'Iniciando transferência…';
        xhr.upload.onprogress = e => {
            if (!e.lengthComputable) return;
            progress.value = Math.floor(100 * e.loaded / e.total);
            status.textContent = progress.value === 100
                ? 'Transferência concluída. Confirmando o recebimento…'
                : 'Enviando arquivos · ' + progress.value + '%';
        };
        xhr.onloadend = () => {
            setBusy(false);
            const result = xhr.response;
            if (xhr.status < 200 || xhr.status >= 300 || !result?.batch_id) {
                submitButton.textContent = 'Tentar novamente';
                status.textContent = xhr.status === 419 ? 'Sessão expirada. Reabra a página para renovar a sessão.'
                    : xhr.status === 413 ? 'O envio ultrapassou o tamanho permitido.'
                    : [409, 422].includes(xhr.status) ? result?.message || 'Revise os arquivos selecionados.'
                    : 'Não foi possível confirmar o envio. Tente novamente sem alterar a seleção.';
                return;
            }
            selectedFiles.length = 0;
            syncFileInput();
            renderFiles();
            status.textContent = '';
            setUploadOpen(false);
            toggleUpload.focus({preventScroll: true});
            followBatch(result.batch_id, result.replayed);
        };
        xhr.send(body);
    });
})();
