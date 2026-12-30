<section class="lab panel" id="lab" aria-label="Laboratório de idempotência" hidden>
    <p>O Laravel usa uma <strong>chave</strong> para reconhecer um envio. Teste três pedidos com a mesma chave. O primeiro cria um lote real de dois TXT de exemplo.</p>
    <ol id="lab-steps">
        <li>
            <h2><span>1</span> Criar um lote</h2>
            <p>Envie os dois arquivos pela primeira vez.</p>
            <output>Esperado · 201</output>
            <button class="primary" type="button">Enviar A e B</button>
        </li>
        <li>
            <h2><span>2</span> Repetir o envio</h2>
            <p>Envie os mesmos arquivos na mesma ordem.</p>
            <output>Esperado · 200</output>
            <button class="primary" type="button" disabled>Repetir A e B</button>
        </li>
        <li>
            <h2><span>3</span> Testar um conflito</h2>
            <p>Troque a ordem dos arquivos e mantenha a chave.</p>
            <output>Esperado · 409</output>
            <button class="primary" type="button" disabled>Inverter para B e A</button>
        </li>
    </ol>
    <div class="lab-key">Chave do lote <code id="lab-key">Aguardando o primeiro envio</code></div>
    <div class="lab-footer">
        <span id="lab-result" role="status">Comece pela etapa 1 e confira quantos arquivos ficam no lote.</span>
        <button class="quiet" type="button" id="lab-reset" hidden>Novo experimento</button>
    </div>
</section>
