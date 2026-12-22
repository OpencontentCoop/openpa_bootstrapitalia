{*
  Bottone della toolbar: errori degli export ANAC di tutti gli schemi.
  Lo vedono solo gli editor trasparenza (anac_export_errors_count() restituisce false agli altri).
  Il bottone, col pallino rosso e il numero, compare solo se ci sono errori: a zero errori non si vede.
  L'elenco si carica all'apertura del modale.
  Il modale sta in anac_export_errors_modal.tpl, fuori dalla toolbar.
*}
{def $anac_errors_count = anac_export_errors_count()}
{if $anac_errors_count|gt( 0 )}
<li class="position-relative">
    <button type="button" class="btn" id="anac-export-errors-open" data-bs-toggle="modal" data-toggle="modal" data-bs-target="#anac-export-errors-modal" data-target="#anac-export-errors-modal" title="{'Export errors'|i18n( 'bootstrapitalia/anac_export' )}">
        <i aria-hidden="true" class="fa fa-exclamation-triangle"></i>
        <span class="toolbar-label">{'Export errors'|i18n( 'bootstrapitalia/anac_export' )}</span>
    </button>
    <span class="badge badge-danger bg-danger rounded-pill position-absolute" style="top: 0;right: 0;">
        {$anac_errors_count}<span class="visually-hidden sr-only"> {'schemas with errors'|i18n( 'bootstrapitalia/anac_export' )}</span>
    </span>
</li>
{/if}
{undef $anac_errors_count}
