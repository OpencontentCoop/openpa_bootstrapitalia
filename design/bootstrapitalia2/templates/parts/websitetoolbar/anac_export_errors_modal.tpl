{*
  Modale con gli errori degli export ANAC. Va incluso FUORI dai menu della toolbar (dentro un menu chiuso resterebbe nascosto);
  il JavaScript lo sposta nel body, altrimenti lo sfondo scuro del modale lo coprirebbe.
  L'elenco arriva da anac_export/errors (JSON, solo editor trasparenza); i testi sono scritti con textContent, mai come HTML.
*}
{if ne( anac_export_errors_count(), false() )}
<div id="anac-export-errors-modal" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="anac-export-errors-title" aria-hidden="true" data-url="{'anac_export/errors'|ezurl( 'no' )}">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="anac-export-errors-title">{'Data export errors in the ANAC schemas'|i18n( 'bootstrapitalia/anac_export' )}</h5>
                <button type="button" class="close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="{'Close'|i18n( 'bootstrapitalia' )}" title="{'Close'|i18n( 'bootstrapitalia' )}">
                    <span aria-hidden="true">×</span>
                </button>
            </div>
            <div class="modal-body pb-4">
                <p class="mb-4" data-role="intro">{'Some ANAC exports are not up to date'|i18n( 'bootstrapitalia/anac_export' )|wash()}. {'A new export attempt will be made tomorrow. Fix the following errors:'|i18n( 'bootstrapitalia/anac_export' )|wash()}</p>
                <div data-role="list" aria-live="polite"></div>
            </div>
        </div>
    </div>
</div>
<span hidden id="anac-export-errors-labels"
      data-loading="{'Loading…'|i18n( 'bootstrapitalia/anac_export' )|wash()}"
      data-none="{'No errors: all the exports went through.'|i18n( 'bootstrapitalia/anac_export' )|wash()}"
      data-failed="{'Unable to load the list. Reload the page and try again.'|i18n( 'bootstrapitalia/anac_export' )|wash()}"
      data-attempt="{'Last attempt: %date%'|i18n( 'bootstrapitalia/anac_export' )|wash()}"
      data-nopage="{'Not linked to any page'|i18n( 'bootstrapitalia/anac_export' )|wash()}"></span>
<script>
{literal}
(function () {
    var modal = document.getElementById('anac-export-errors-modal');
    var labels = document.getElementById('anac-export-errors-labels');
    var opener = document.getElementById('anac-export-errors-open');
    if (!modal || !labels || !opener) { return; }
    // La toolbar e' un contenitore fisso con un suo livello di sovrapposizione: restando li' dentro il modale finirebbe
    // SOTTO lo sfondo scuro che Bootstrap appende al body. Si sposta nel body (come fa l'import massivo) e, se la
    // toolbar viene ricaricata, si toglie la copia precedente.
    Array.prototype.slice.call(document.body.children).forEach(function (child) {
        if (child.id === 'anac-export-errors-modal' && child !== modal) { document.body.removeChild(child); }
    });
    document.body.appendChild(modal);
    var list = modal.querySelector('[data-role="list"]');

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined && text !== null) { node.textContent = text; }
        return node;
    }

    function render(data) {
        list.textContent = '';
        if (!data.items || !data.items.length) {
            list.appendChild(el('p', 'mb-0', labels.getAttribute('data-none')));
            return;
        }
        // Un callout per schema, stesso stile del banner nella pagina di trasparenza (anac_export.tpl).
        data.items.forEach(function (item) {
            var box = el('div', 'alert alert-danger mb-3');
            box.setAttribute('role', 'alert');
            box.appendChild(el('p', 'fw-semibold mb-2', item.label));
            box.appendChild(el('p', 'mb-2 small', item.message));
            var meta = el('small', 'text-muted');
            meta.appendChild(document.createTextNode(labels.getAttribute('data-attempt').replace('%date%', item.date) + ' · '));
            if (item.pageUrl) {
                var a = el('a', null, item.pageName || item.pageUrl);
                a.setAttribute('href', item.pageUrl);
                meta.appendChild(a);
            } else {
                meta.appendChild(document.createTextNode(labels.getAttribute('data-nopage')));
            }
            box.appendChild(meta);
            list.appendChild(box);
        });
    }

    function load() {
        list.textContent = labels.getAttribute('data-loading');
        fetch(modal.getAttribute('data-url'), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
            .then(function (response) {
                if (!response.ok) { throw new Error('http ' + response.status); }
                return response.json();
            })
            .then(render)
            .catch(function () {
                list.textContent = '';
                list.appendChild(el('p', 'text-danger mb-0', labels.getAttribute('data-failed')));
            });
    }

    opener.addEventListener('click', load);
})();
{/literal}
</script>
{/if}

