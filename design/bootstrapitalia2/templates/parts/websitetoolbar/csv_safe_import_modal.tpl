{*
  Modale del caricamento massivo (stesso schema di editor_tools: markup nel template, apertura con data-bs-toggle).
  Va incluso FUORI dal menu della toolbar (dentro un dropdown chiuso resterebbe nascosto).
  Il contenuto del corpo lo disegna jquery.csvsafeimport.js.
*}
{if and( ezini_hasvariable( 'SafeImport', 'EnabledClasses', 'csvimport.ini' ) )}
{if ezini( 'SafeImport', 'EnabledClasses', 'csvimport.ini' )|count()|gt( 0 )}
{if fetch( 'user', 'has_access_to', hash( 'module', 'csvimport', 'function', 'safe_import' ) )}
<div id="csv-safe-import-modal" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="csv-safe-import-title" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="csv-safe-import-title">{'Caricamento massivo da file'|i18n( 'bootstrapitalia/csvimport' )}</h5>
                <button type="button" class="close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="{'Close'|i18n( 'bootstrapitalia' )}" title="{'Close'|i18n( 'bootstrapitalia' )}">
                    <span aria-hidden="true">×</span>
                </button>
            </div>
            <div class="modal-body pb-4"></div>
        </div>
    </div>
</div>
{/if}
{/if}
{/if}
