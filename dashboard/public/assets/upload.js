(() => {
    const uploadPanel = document.getElementById('upload-panel');
    const examples = document.getElementById('use-examples');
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
        if (changed) key.value = newUploadKey();
        submitButton.textContent = 'Enviar arquivos';
        const transfer = new DataTransfer();
        selectedFiles.forEach((file) => transfer.items.add(file));
        input.files = transfer.files;
        submitButton.disabled = selectedFiles.length === 0;
    }

    function formatSize(bytes) {
        if (bytes < 1024) return `${bytes} B`;

        const units = ['KiB', 'MiB', 'GiB', 'TiB'];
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
        examples.hidden = !queue.hidden;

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
            meta.textContent = formatSize(file.size);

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
        if (selectedFiles.length + accepted.length > 100 || [...selectedFiles, ...accepted].reduce((sum, f) => sum + f.size, 0) > 104857600) {
            syncFileInput(false);
            status.textContent = 'Essa seleção ultrapassa o limite de 100 TXT ou 100 MiB. Escolha menos arquivos.';
            return;
        }
        selectedFiles.push(...accepted);
        syncFileInput();
        renderFiles();

        status.textContent = ignored ? 'Apenas arquivos TXT foram incluídos. Confira a seleção.' : '';
    }

    // Os exemplos passam pela mesma validação e pelo mesmo formulário dos TXT do usuário.
    examples.onclick = async () => {
        examples.disabled = true;
        const currentKey = key.value;
        status.textContent = 'Carregando exemplos…';
        try {
            const files = await Promise.all([1, 2, 3].map(async number => {
                const name = 'exemplo-0' + number + '.txt';
                const response = await fetch('/assets/examples/' + name);
                if (!response.ok) throw new Error(response.status);
                return new File([await response.blob()], name, {type: 'text/plain'});
            }));
            if (currentKey !== key.value) return;
            addFiles(files);
            status.textContent = 'Resultado esperado em conjunto: 9 linhas e 237 bytes.';
            submitButton.focus();
        } catch {
            status.textContent = 'Não foi possível carregar os exemplos. Tente novamente.';
        } finally {
            examples.disabled = false;
        }
    };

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
        uploadPanel.querySelector('[data-close]').disabled = value;
        submitButton.disabled = value || !selectedFiles.length;
        progress.hidden = !value;
        form.setAttribute('aria-busy', String(value));
    }

    uploadPanel.addEventListener('cancel', event => {
        if (busy) event.preventDefault();
    });
    if (uploadPanel.hasAttribute('data-invalid')) uploadPanel.showModal();

    form.addEventListener('submit', event => {
        event.preventDefault();
        if (busy || !selectedFiles.length) return;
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
            uploadPanel.close();
            setLaboratory(false);
            followBatch(result.batch_id, result.replayed, xhr.status === 201);
            window.scrollTo(0, 0);
        };
        xhr.send(body);
    });
})();
