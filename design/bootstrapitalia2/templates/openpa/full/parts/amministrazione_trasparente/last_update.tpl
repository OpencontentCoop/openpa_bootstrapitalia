{* Data "Ultimo aggiornamento" di una pagina di trasparenza.
   $last_update: timestamp calcolato da $openpa.content_trasparenza.last_update (0 = non mostrare).
   Stesso markup e stessa etichetta di content_show_modified.tpl. *}
{if $last_update|gt(0)}
    <small class="d-block text-nowrap font-sans-serif">{'Last modified'|i18n('bootstrapitalia')}:</small>
    <p class="fw-semibold font-monospace text-nowrap">{$last_update|l10n('shortdatetime')}</p>
{/if}
