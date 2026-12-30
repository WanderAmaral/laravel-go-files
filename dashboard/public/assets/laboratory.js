// Usa a mesma rota de upload do formulário. Cada etapa aguarda a resposta real do Laravel.
(() => {
    const steps = Array.from(document.querySelectorAll('#lab-steps li'));
    const reset = document.getElementById('lab-reset');
    const keyLabel = document.getElementById('lab-key');
    const result = document.getElementById('lab-result');
    const expected = [201, 200, 409];
    const labels = ['Lote criado', 'Mesmo lote', 'Conflito detectado'];
    let key;

    async function send(index) {
        const button = steps[index].querySelector('button');
        button.disabled = true;
        reset.hidden = true;
        key ??= newUploadKey();
        keyLabel.textContent = key;
        result.textContent = 'Aguardando o Laravel…';

        const body = new FormData();
        body.set('_token', csrf);
        for (const name of index === 2 ? ['B', 'A'] : ['A', 'B']) {
            body.append('files[]', new File([name + '\n'], 'Exemplo-' + name + '.txt', {type: 'text/plain'}));
        }
        try {
            const response = await fetch('/uploads', {
                method: 'POST', body,
                headers: {'Accept': 'application/json', 'Idempotency-Key': key}
            });
            const data = await response.json();
            // Se a primeira resposta se perdeu, a repetição legítima já retorna 200.
            const replay = response.status === 200 && data.replayed === true;
            const valid = index === 2 ? response.status === 409
                : data.batch_id === key && (replay || (index === 0 && response.status === 201));
            if (!valid) throw new Error('Resposta inesperada (HTTP ' + response.status + ').');
            const step = steps[index];
            step.dataset.done = 'true';
            step.querySelector('output').textContent = response.status + ' · ' + labels[replay ? 1 : index];
            followBatch(key, replay, response.status === 201);
            if (index < 2) {
                const next = steps[index + 1].querySelector('button');
                next.disabled = false;
                next.focus({preventScroll: true});
                result.textContent = index === 0 ? 'O lote tem dois arquivos. Agora repita o envio com a mesma chave.'
                    : 'O Laravel reconheceu o pedido e manteve só dois arquivos. Agora troque a ordem.';
            } else {
                result.textContent = 'O 409 era esperado. A ordem mudou, e o Laravel preservou o lote original com dois arquivos.';
                reset.hidden = false;
            }
        } catch (error) {
            result.textContent = 'Não foi possível confirmar a etapa. Repita com a mesma chave ou recarregue a página se a sessão expirou.';
            button.disabled = false;
            reset.hidden = false;
        }
    }

    steps.forEach((step, index) => {
        step.querySelector('button').onclick = () => send(index);
    });
    reset.onclick = () => {
        key = null;
        keyLabel.textContent = 'Aguardando o primeiro envio';
        steps.forEach((step, index) => {
            delete step.dataset.done;
            step.querySelector('button').disabled = index !== 0;
            step.querySelector('output').textContent = 'Esperado · ' + expected[index];
        });
        result.textContent = 'O próximo envio terá uma nova chave.';
        reset.hidden = true;
        steps[0].querySelector('button').focus();
    };
})();
