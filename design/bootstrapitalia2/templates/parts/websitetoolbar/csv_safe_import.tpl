{*
  Voce del menu "Altro": caricamento massivo da file (CSV o link Google Fogli).
  Compare solo se almeno una classe è abilitata in csvimport.ini [SafeImport] E l'utente ha accesso al modulo
  csvimport; il JavaScript la mostra solo se il nodo corrente ha davvero un tipo di contenuto caricabile
  (endpoint csvimport/classes). Spenta di default: nessun effetto sui siti che non abilitano nessuna classe.
*}
{if and( is_set( $current_node.node_id ), ezini_hasvariable( 'SafeImport', 'EnabledClasses', 'csvimport.ini' ) )}
{if ezini( 'SafeImport', 'EnabledClasses', 'csvimport.ini' )|count()|gt( 0 )}
{if fetch( 'user', 'has_access_to', hash( 'module', 'csvimport', 'function', 'safe_import' ) )}
<li id="csv-safe-import-item" hidden data-node-id="{$current_node.node_id}" data-base="{'/csvimport'|ezurl(no)}" data-sprite="{'images/svg/sprites.svg'|ezdesign('no')}">
    <a class="list-item left-icon" href="#" data-csv-safe-import-open data-bs-toggle="modal" data-target="#csv-safe-import-modal" data-bs-target="#csv-safe-import-modal">
        <i aria-hidden="true" class="fa fa-fw fa-upload"></i>
        <span class="toolbar-item-label">{'Caricamento massivo da file'|i18n( 'bootstrapitalia/csvimport' )}</span>
    </a>
    <script src={'javascript/jquery.csvsafeimport.js'|ezdesign()} defer></script>
    <span hidden data-l="title">{'Caricamento massivo da file'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="close">{'Chiudi'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="type">{'Che cosa vuoi caricare'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="step1">{'1. Prepara il file'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="help">{'Usa il modello: ha già le intestazioni giuste e una riga di esempio. Le colonne con * sono obbligatorie. Separa le colonne con il punto e virgola (;) e salva in UTF-8.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="template">{'Scarica il modello (CSV)'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="values">{'Valori ammessi per'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="values_title">{'Elenchi dei valori ammessi'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="values_help">{'In queste colonne il valore deve essere uno di quelli già presenti nel sito. Scarica l\'elenco e copia il valore giusto.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="step2">{'2. Scegli il file'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="file">{'File CSV'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="choose_file">{'Scegli il file'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="no_file">{'Nessun file selezionato'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="limits">{'Massimo %rows righe e %mb MB per file. Se il file è più grande, dividilo e caricalo a pezzi.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="file_rows_ok">{'%n righe nel file (massimo %max)'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="file_too_many">{'Il file ha circa %n righe: il massimo è %max. Dividilo in %files file da al massimo %max righe e caricali uno dopo l\'altro (ripeti la riga di intestazione in ciascuno).'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="file_too_big">{'Il file pesa %mb MB: il massimo è %max MB. Dividilo in più file.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="or">{'oppure'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="sheet">{'Link a un foglio Google Fogli (condiviso con "chiunque abbia il link")'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="check">{'Controlla il file'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="checking">{'Controllo in corso…'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="nothing_chosen">{'Scegli un file oppure incolla il link a un foglio.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="errors_title">{'Errori da correggere: non è stato importato nulla'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="row">{'Riga'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="message">{'Cosa correggere'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="more_errors">{'altri errori: scarica il file con gli errori segnati'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="download_report">{'Scarica il file con gli errori segnati'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="again">{'Scegli un altro file'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="warnings_title">{'Avvisi (non bloccano l\'importazione)'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="ready_title">{'Il file è pronto'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="create_one">{'Verrà creato 1 contenuto'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="create_many">{'Verranno creati %n contenuti'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="skip_one">{'1 contenuto già presente verrà saltato'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="skip_many">{'%n contenuti già presenti verranno saltati'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="will_create">{'Verranno creati'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="will_skip">{'Già presenti, saltati'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="preview">{'Anteprima delle prime righe, come le vedrà il cittadino'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="import">{'Importa'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="contents">{'contenuti'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="content">{'contenuto'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="nothing_to_do">{'Tutte le righe del file sono già presenti: non c\'è nulla da importare.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="show_history">{'Vedi i caricamenti recenti'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="new_upload">{'Nuovo caricamento'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="no_history">{'Nessun caricamento recente.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="started_title">{'Importazione avviata'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="started">{'Puoi seguire qui sotto lo stato: si aggiorna da solo'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="history">{'Caricamenti recenti'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="undo">{'Sposta nel cestino i contenuti creati'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="undo_ask">{'Verranno spostati nel cestino i contenuti creati da questo caricamento (quelli modificati dopo non vengono toccati). Si possono recuperare dal cestino. Continuare?'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="undo_resume">{'Riprendi'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="undo_working">{'Spostamento nel cestino in corso…'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="undo_error">{'L\'operazione si è interrotta. Puoi riprenderla: ripartirà da dove si era fermata, senza rifare quello che è già stato spostato.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="yes">{'Sì, sposta nel cestino'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="no">{'No'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="session_error">{'Non riesco a contattare il sito o la sessione è scaduta. Ricarica la pagina e riprova.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="list_link">{'Aggiorna la pagina per vedere i nuovi contenuti'|i18n( 'bootstrapitalia/csvimport' )}</span>
</li>
{/if}
{/if}
{/if}
