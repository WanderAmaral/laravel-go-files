<dialog id="guide" aria-labelledby="guide-title">
    <div class="dialog-header">
        <h2 id="guide-title">Como funciona</h2>
        <button class="icon-button" type="button" aria-label="Fechar ajuda" data-close><svg><use href="#close"/></svg></button>
    </div>
    <ol class="guide-steps">
        <li><span class="tile"><svg><use href="#upload"/></svg></span>
            <div><h3>O Laravel recebe os TXT</h3><p>Os arquivos de um envio formam um lote. O Laravel identifica esse lote com uma chave única e coloca os arquivos na fila.</p></div></li>
        <li><span class="tile"><svg><use href="#cpu"/></svg></span>
            <div><h3>O Go conta as linhas e os bytes</h3><p>Cada worker lê um arquivo em pequenos blocos. Com quatro workers, o Go pode ler até quatro arquivos ao mesmo tempo.</p></div></li>
        <li><span class="tile"><svg><use href="#check"/></svg></span>
            <div><h3>O Laravel guarda o resultado</h3><p>Abra um lote para ver as tentativas e baixar o relatório nesta sessão. Se a confirmação se perder, o Go consulta o Laravel antes de ler de novo.</p></div></li>
    </ol>
    <p class="hint">Para o primeiro teste, clique em <strong>Enviar arquivos</strong> e depois em <strong>Usar os 3 exemplos</strong>. O resultado esperado é de 9 linhas e 237 bytes.</p>
    <div class="actions">
        <button type="button" class="secondary" id="guide-lab">Ir ao laboratório</button>
        <button type="button" class="primary" data-open="upload-panel">Enviar arquivos</button>
    </div>
</dialog>

<dialog id="compare" aria-labelledby="compare-title">
    <div class="dialog-header">
        <h2 id="compare-title">Comparar tempos</h2>
        <button class="icon-button" type="button" aria-label="Fechar comparação" data-close><svg><use href="#close"/></svg></button>
    </div>
    <div id="comparison"></div>
</dialog>

<dialog id="cancel" aria-labelledby="cancel-title" aria-describedby="cancel-description">
    <div class="dialog-header"><h2 id="cancel-title">Cancelar o lote?</h2></div>
    <p id="cancel-description">A leitura dos arquivos pendentes será interrompida. Os resultados que já foram salvos continuam disponíveis.</p>
    <div class="actions">
        <button type="button" class="secondary" data-close autofocus>Continuar processando</button>
        <button type="button" class="danger" id="confirm-cancel">Cancelar lote</button>
    </div>
</dialog>
