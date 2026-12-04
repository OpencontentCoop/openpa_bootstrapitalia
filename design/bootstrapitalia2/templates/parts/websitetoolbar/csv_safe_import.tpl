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
        <span class="toolbar-item-label">{'Bulk upload from file'|i18n( 'bootstrapitalia/csvimport' )}</span>
    </a>
    <script src={'javascript/jquery.csvsafeimport.js'|ezdesign()} defer></script>
    <span hidden data-l="title">{'Bulk upload from file'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="close">{'Close'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="type">{'What do you want to upload'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="step1">{'1. Prepare the file'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="help">{'Use the template: it already has the right headers and an example row. Columns marked with * are required. Separate columns with a semicolon (;) and save as UTF-8.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="template">{'Download the template (CSV)'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="help_link">{'Open the template and follow the instructions it contains: it already has the right headers. Then upload your file, or paste the link to your spreadsheet, in the next step.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="template_link">{'Open the template'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="values">{'Allowed values for'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="values_title">{'Lists of allowed values'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="values_help">{'In these columns the value must be one already present on the site. Download the list and copy the right value.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="step2">{'2. Choose the file'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="file">{'CSV file'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="choose_file">{'Choose the file'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="no_file">{'No file selected'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="limits">{'Maximum %rows rows and %mb MB per file. If the file is larger, split it and upload it in parts.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="file_rows_ok">{'%n rows in the file (maximum %max)'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="file_too_many">{'The file has about %n rows: the maximum is %max. Split it into %files files of at most %max rows and upload them one after the other (repeat the header row in each).'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="file_too_big">{'The file is %mb MB: the maximum is %max MB. Split it into several files.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="or">{'or'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="sheet">{'Link to a Google Sheets spreadsheet (shared with "anyone with the link")'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="check">{'Check the file'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="checking">{'Checking…'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="nothing_chosen">{'Choose a file or paste the link to a spreadsheet.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="errors_title">{'Errors to fix: nothing has been imported'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="row">{'Row'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="message">{'What to fix'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="more_errors">{'more errors: download the file with the errors marked'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="download_report">{'Download the file with the errors marked'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="again">{'Choose another file'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="warnings_title">{'Warnings (they do not block the import)'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="ready_title">{'The file is ready'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="create_one">{'1 item will be created'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="create_many">{'%n items will be created'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="skip_one">{'1 item already present will be skipped'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="skip_many">{'%n items already present will be skipped'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="will_create">{'To be created'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="will_skip">{'Already present, skipped'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="preview">{'Preview of the first rows, as citizens will see them'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="import">{'Import'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="contents">{'items'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="content">{'item'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="nothing_to_do">{'All the rows in the file are already present: there is nothing to import.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="show_history">{'See recent uploads'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="new_upload">{'New upload'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="no_history">{'No recent uploads.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="started_title">{'Import started'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="started">{'You can follow the status below: it updates by itself'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="history">{'Recent uploads'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="undo_window">{'You can undo this upload within %hours hours.'|i18n( 'bootstrapitalia/csvimport', , hash( '%hours', ezini( 'SafeImport', 'UndoRetentionHours', 'csvimport.ini' ) ) )}</span>
    <span hidden data-l="undo">{'Move the created items to the trash'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="undo_ask">{'The items created by this upload will be moved to the trash (those modified afterwards, or with other items added below them, are not touched). They can be restored from the trash. Continue?'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="undo_resume">{'Resume'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="undo_working">{'Moving to the trash…'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="undo_error">{'The operation was interrupted. You can resume it: it will restart from where it stopped, without redoing what has already been moved.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="yes">{'Yes, move to the trash'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="no">{'No'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="session_error">{'I cannot reach the site or the session has expired. Reload the page and try again.'|i18n( 'bootstrapitalia/csvimport' )}</span>
    <span hidden data-l="list_link">{'Refresh the page to see the new items'|i18n( 'bootstrapitalia/csvimport' )}</span>
</li>
{/if}
{/if}
{/if}
