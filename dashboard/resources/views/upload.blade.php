<dialog id="upload-panel" aria-labelledby="upload-title" @if ($errors->any()) data-invalid @endif>
    <div class="dialog-header">
        <h2 id="upload-title">Enviar arquivos</h2>
        <button class="icon-button" type="button" aria-label="Fechar envio" data-close><svg><use href="#close"/></svg></button>
    </div>
    @if ($errors->any())
        <div class="notice warning" role="alert">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif
    <form id="upload-form" action="{{ route('uploads.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="key" value="{{ Str::uuid() }}">
        <input class="visually-hidden" id="file-input" name="files[]" type="file" accept=".txt,text/plain" multiple required>
        <label id="upload-dropzone" for="file-input">
            <span class="tile"><svg><use href="#upload"/></svg></span>
            <strong>Arraste seus TXT para cá</strong>
            <span>ou <b>escolha os arquivos</b> no dispositivo</span>
            <span>Até 100 arquivos e 100 MiB no total</span>
        </label>
        <button class="examples" id="use-examples" type="button">
            <svg><use href="#file"/></svg>
            <span><strong>Usar os 3 exemplos</strong><small>Confira se o Go encontra 9 linhas e 237 bytes.</small></span>
            <svg><use href="#right"/></svg>
        </button>
        <div id="file-queue" hidden>
            <div class="queue-heading">
                <strong id="queue-summary"></strong>
                <button class="quiet" id="clear-files" type="button">Limpar seleção</button>
            </div>
            <ul id="file-list" aria-label="Arquivos selecionados"></ul>
        </div>
        <progress id="transfer" aria-label="Transferência dos arquivos" max="100" hidden></progress>
        <p id="upload-status" role="status"></p>
        <div class="actions">
            <button class="secondary" type="button" data-close>Voltar</button>
            <button class="primary" id="submit-upload" type="submit" disabled>Enviar arquivos</button>
        </div>
    </form>
</dialog>
