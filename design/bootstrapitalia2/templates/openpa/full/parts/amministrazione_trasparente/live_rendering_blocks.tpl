{* Rendering live (DataTables lato client) per gli schemi ANAC con un
   fornitore registrato in LiveRenderingRegistry - vedi
   classes/services/content_trasparenza.php, getLiveRenderingBlocks().

   A differenza di children_table_fields.tpl (che usa opendataDataTable,
   un involucro legato per forza alla REST API generica /opendata/api/datatable/search
   - lo stesso percorso che mostra il placeholder "(calculated)" per i campi
   openparole, vedi office_manager), qui si inizializza la libreria DataTables
   standard direttamente, in modalita' client-side (serverSide: false, dati
   gia' in memoria): i dati arrivano gia' calcolati e appiattiti lato PHP
   (responsabile gia' risolto, non il placeholder), incorporati in un blocco
   <script type="application/json"> separato dal blocco di inizializzazione -
   nessun dato, nemmeno quello gia' reso sicuro da toSafeJson()
   (JSON_HEX_TAG/AMP/APOS/QUOT), finisce mai interpolato dentro codice
   JavaScript eseguibile. *}

{def $current_language = ezini('RegionalSettings', 'Locale')}

{* Troncamento con espansione per le colonne "Competenze" (testo libero
   spesso lungo diversi paragrafi, vedi #503) - 3 righe di default via
   line-clamp, bottone "Mostra tutto"/"Mostra meno" per non perdere il dato,
   solo compattarlo. Vedi script sotto per il toggle (delega di evento,
   necessaria perche' DataTables re-crea le celle a ogni pagina/ordinamento). *}
<style>
{literal}
.live-rendering-clamp{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:5;overflow:hidden}
.live-rendering-clamp.is-expanded{display:block;-webkit-line-clamp:unset;overflow:visible}
div[id^="live-rendering-"][id$="_wrapper"]{font-size:0.9rem}
/* Distanza tra l'ultima riga e il bordo della pagina corrente (tutte le tabelle live). */
div[id^="live-rendering-"][id$="_wrapper"] .dataTables_paginate{margin-top:.5rem}
{/literal}
</style>

{* Tabelle live che non si sono potute costruire: solo per utenti loggati
   (vedi content_trasparenza.php, getLiveRenderingBlocks()). *}
{foreach $live_rendering.errors as $error}
<div class="alert alert-danger mt-5 mb-4" role="alert">
    <p class="fw-semibold mb-1">{'Unable to build the table "%title%"'|i18n('bootstrapitalia/anac_export', null, hash('%title%', $error.title))}</p>
    <p class="mb-0 small">{$error.message|wash()}</p>
</div>
{/foreach}

{foreach $live_rendering.blocks as $block}
<section class="mt-5 mb-4 anchor-offset">
    {* art.31-oiv/art.31-or: il titolo dello schema ANAC coincide con l'H1
       della pagina stessa (es. "Organismi indipendenti di valutazione...")
       - mostrarlo di nuovo qui sopra la tabella è un doppione visivo,
       segnalato da Federica Taraboi su cms#525. Per gli altri schemi
       (es. art.13-op/art.13-oa) il titolo aggiunge informazione reale
       ("Uffici degli organi di...") e resta. *}
    {if not(or($block.schema|eq('art.31-oiv'), $block.schema|eq('art.31-or'), $block.schema|eq('art.35-proc')))}
    <h3 class="h4" id="live-rendering-{$block.dom_id}-title">{$block.title|wash()}</h3>
    {/if}
    <script type="application/json" id="live-rendering-{$block.dom_id}-data">{$block.rows_json}</script>
    {if $block.filters_json}<script type="application/json" id="live-rendering-{$block.dom_id}-filters">{$block.filters_json}</script>{/if}
    {if or($block.schema|eq('art.23-org'), $block.schema|eq('art.23-altra-tipologia'))}
    {* Stesso stile del filtro "Filtra per fase" dei Bandi di gara
       (children_table_fields.tpl): form-group m-0 + form-label p-0 m-0 +
       form-control sul select, invece del form-select "nudo" usato prima -
       richiesto da Marco per uniformita' con le altre pagine di trasparenza. *}
    {* accessible-autocomplete: stessa libreria gia' usata da
       opendata_remote_gui.tpl/ricerca_luoghi.tpl/search_people_by_role.tpl
       (jquery.opendata_remote_gui.js) per i filtri a faccette - richiesto da
       Marco per uniformare i 3 select Tipologia/Ufficio/Anno a quel pattern
       gia' funzionante. ezscript_require/ezcss_require (non un <script>/
       <link> diretto) e' il modo con cui quelle pagine la includono: vanno
       nella cache combinata delle risorse di pagina, non ricaricati/duplicati
       se il blocco si ripete (qui per le due tabelle art.23-org/
       art.23-altra-tipologia sulla stessa pagina "Provvedimenti"). *}
    {ezscript_require(array('accessible-autocomplete.min.js'))}
    {ezcss_require(array('accessible-autocomplete.min.css'))}
    <div class="mb-5">
        <div class="row g-3 mb-3 live-rendering-art23-filters" data-dom-id="{$block.dom_id}">
            <div class="col-md-4">
                <div class="form-group m-0">
                    <label class="form-label p-0 m-0" for="live-rendering-{$block.dom_id}-filter-denominazione">{'Denomination'|i18n('bootstrapitalia/anac_export')}</label>
                    <select class="form-control" id="live-rendering-{$block.dom_id}-filter-denominazione">
                        <option value="">{'All'|i18n('bootstrapitalia/anac_export')}</option>
                    </select>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group m-0">
                    <label class="form-label p-0 m-0" for="live-rendering-{$block.dom_id}-filter-struttura">{'Responsible structure'|i18n('bootstrapitalia/anac_export')}</label>
                    <select class="form-control" id="live-rendering-{$block.dom_id}-filter-struttura">
                        <option value="">{'All'|i18n('bootstrapitalia/anac_export')}</option>
                    </select>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group m-0">
                    <label class="form-label p-0 m-0" for="live-rendering-{$block.dom_id}-filter-anno">{'Year'|i18n('bootstrapitalia/anac_export')}</label>
                    <select class="form-control" id="live-rendering-{$block.dom_id}-filter-anno">
                        <option value="">{'All'|i18n('bootstrapitalia/anac_export')}</option>
                    </select>
                </div>
            </div>
        </div>
        <div class="row g-3 live-rendering-art23-filters" data-dom-id="{$block.dom_id}">
            <div class="col-md-3">
                <div class="form-group m-0">
                    <label class="form-label p-0 m-0" for="live-rendering-{$block.dom_id}-filter-data-da">{'From'|i18n('bootstrapitalia/anac_export')}</label>
                    <input type="date" class="form-control" id="live-rendering-{$block.dom_id}-filter-data-da">
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group m-0">
                    <label class="form-label p-0 m-0" for="live-rendering-{$block.dom_id}-filter-data-a">{'To'|i18n('bootstrapitalia/anac_export')}</label>
                    <input type="date" class="form-control" id="live-rendering-{$block.dom_id}-filter-data-a">
                </div>
            </div>
        </div>
    </div>
    {/if}
    <table id="live-rendering-{$block.dom_id}-table" class="table table-striped display" style="width:100%">
        <thead>
            {if $block.schema|eq('art.13-rif')}
            <tr>
                <th>{'Name'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Phone'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Email'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Certified email'|i18n('bootstrapitalia/anac_export')}</th>
            </tr>
            {elseif or($block.schema|eq('art.13-op'), $block.schema|eq('art.13-oa'))}
            <tr>
                <th>{'Body'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{$block.column_labels.competenze|wash()}</th>
            </tr>
            {elseif $block.schema|eq('articolazione-uffici')}
            <tr>
                <th>{'Parent structure'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{$block.column_labels.competenze|wash()} ({'parent structure'|i18n('bootstrapitalia/anac_export')})</th>
                <th>{'Office'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Type'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{$block.column_labels.competenze|wash()} ({'office'|i18n('bootstrapitalia/anac_export')})</th>
                <th>{$block.column_labels.responsabile|wash()}</th>
                <th>{'Phone'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Email'|i18n('bootstrapitalia/anac_export')}</th>
            </tr>
            {elseif $block.schema|eq('art.35-proc')}
            <tr>
                <th>{'Procedure type'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Procedure'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Description'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Legal references'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Organizational unit'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Responsible office'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Competent office'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Office for applications'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Information access'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Completion term'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Substitute declaration'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Tacit consent'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Legal remedies'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Online service'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Online payments'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Substitute power holder'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Substitute power activation'|i18n('bootstrapitalia/anac_export')}</th>
            </tr>
            {elseif or($block.schema|eq('art.31-oiv'), $block.schema|eq('art.31-or'), $block.schema|eq('art.12-cod'), $block.schema|eq('art.12-prog'))}
            <tr>
                <th>{'Document type'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Publication date'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Document'|i18n('bootstrapitalia/anac_export')}</th>
            </tr>
            {elseif $block.schema|eq('art.39-varianti')}
            <tr>
                <th>{'Urban planning variant'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Adoption'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Notice'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Proposals'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Approval'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Preparatory acts'|i18n('bootstrapitalia/anac_export')}</th>
            </tr>
            {elseif or($block.schema|eq('art.23-org'), $block.schema|eq('art.23-altra-tipologia'))}
            <tr>
                <th>{'Date'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Number'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Denomination'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Subject'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Responsible structure'|i18n('bootstrapitalia/anac_export')}</th>
            </tr>
            {else}
            <tr>
                <th>{'Body'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{$block.column_labels.competenze|wash()} ({'organ'|i18n('bootstrapitalia/anac_export')})</th>
                <th>{'Office'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Type'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{$block.column_labels.competenze|wash()} ({'office'|i18n('bootstrapitalia/anac_export')})</th>
                <th>{$block.column_labels.responsabile|wash()}</th>
                <th>{'Phone'|i18n('bootstrapitalia/anac_export')}</th>
                <th>{'Email'|i18n('bootstrapitalia/anac_export')}</th>
            </tr>
            {/if}
        </thead>
    </table>
</section>
{/foreach}

<script type="text/javascript" language="javascript" class="init">
$(document).ready(function () {ldelim}
    function readEmbeddedRows(elementId) {ldelim}
        var el = document.getElementById(elementId);
        if (!el) {ldelim} return []; {rdelim}
        try {ldelim}
            return JSON.parse(el.textContent);
        {rdelim} catch (e) {ldelim}
            return [];
        {rdelim}
    {rdelim}

    var datatableLanguageUrl = "{concat('javascript/datatable/',$current_language,'.json')|ezdesign(no)}";

    var TRUNCATABLE_TEXT_THRESHOLD = 200;

    // art.39-varianti: cella con righe di testo (escape via textContent) e link ai documenti pubblici.
    function renderArt39Cell(lines, docs) {ldelim}
        var wrap = document.createElement('div');
        (lines || []).forEach(function (text) {ldelim}
            if (!text) {ldelim} return; {rdelim}
            var p = document.createElement('p');
            p.className = 'small mb-0';
            p.textContent = text;
            wrap.appendChild(p);
        {rdelim});
        (docs || []).forEach(function (d) {ldelim}
            if (!d) {ldelim} return; {rdelim}
            var p = document.createElement('p');
            p.className = 'small mb-0';
            if (d.url) {ldelim}
                var a = document.createElement('a');
                a.href = d.url;
                a.textContent = d.nome;
                p.appendChild(a);
            {rdelim} else {ldelim}
                p.textContent = d.nome;
            {rdelim}
            wrap.appendChild(p);
        {rdelim});
        return wrap.innerHTML;
    {rdelim}

    function renderTruncatableText(data, type) {ldelim}
        if (type !== 'display') {ldelim} return data; {rdelim}
        var textDiv = document.createElement('div');
        textDiv.textContent = data;
        if (!data || data.length <= TRUNCATABLE_TEXT_THRESHOLD) {ldelim}
            return textDiv.innerHTML;
        {rdelim}
        return '<div class="live-rendering-clamp">' + textDiv.innerHTML + '</div>' +
            '<button type="button" class="btn btn-link btn-xs p-0 text-decoration-underline live-rendering-toggle">' +
            "{'Show all'|i18n('bootstrapitalia/anac_export')|wash()}" +
            '</button>';
    {rdelim}

    // Testo, o link se c'e' un indirizzo (il testo si inserisce con textContent: mai interpretato come HTML).
    function renderLinkOrText(data, type, url) {ldelim}
        if (type !== 'display' || !url) {ldelim} return data; {rdelim}
        var div = document.createElement('div');
        div.textContent = data;
        var a = document.createElement('a');
        a.href = url;
        a.innerHTML = div.innerHTML;
        return a.outerHTML;
    {rdelim}

    $(document).on('click', '.live-rendering-toggle', function () {ldelim}
        var $button = $(this);
        var $text = $button.prev('.live-rendering-clamp');
        var expanded = $text.toggleClass('is-expanded').hasClass('is-expanded');
        $button.text(expanded
            ? "{'Show less'|i18n('bootstrapitalia/anac_export')|wash()}"
            : "{'Show all'|i18n('bootstrapitalia/anac_export')|wash()}");
    {rdelim});

    // Filtri correnti delle tabelle con paginazione lato server (art.23),
    // letti a ogni richiesta ajax da DataTables (vedi ajax.data sotto).
    var art23Filters = {ldelim}{rdelim};

    {foreach $live_rendering.blocks as $block}
    $('#live-rendering-{$block.dom_id}-table').DataTable({ldelim}
        {if $block.server_side}
        {* Paginazione lato server: in pagina non ci sono righe, ogni pagina,
           ordinamento, ricerca e filtro e' una richiesta alla view
           anac_export/live_rows (Solr), cosi' il costo non dipende dal
           numero totale di atti. *}
        serverSide: true,
        processing: true,
        {* In modalita' lato server il testo include "(filtrati da N elementi
           totali)" appena c'e' un filtro: lungo e inutile per il cittadino,
           si toglie la parte tra parentesi lasciando "Vista da 1 a 10 di N elementi". *}
        infoCallback: function (settings, start, end, max, total, pre) {ldelim}
            return pre.replace(/\s*\([^)]*\)\s*$/, '');
        {rdelim},
        ajax: {ldelim}
            url: "{'anac_export/live_rows'|ezurl(no)}",
            data: function (d) {ldelim}
                var f = art23Filters['live-rendering-{$block.dom_id}-table'] || {ldelim}{rdelim};
                d.schema = '{$block.schema}';
                d.denominazione = f.denominazione || '';
                d.struttura = f.struttura || '';
                d.anno = f.anno || '';
                d.da = f.da || '';
                d.a = f.a || '';
            {rdelim}
        {rdelim},
        {else}
        data: readEmbeddedRows('live-rendering-{$block.dom_id}-data'),
        serverSide: false,
        {/if}
        {* Solo i numeri di pagina: "Precedente"/"Successivo" non servono e
           allargano la barra di paginazione. *}
        pagingType: 'numbers',
        scrollX: true,
        pageLength: 10,
        lengthMenu: [10, 20, 25, 50, 100],
        language: {ldelim} url: datatableLanguageUrl {rdelim},
        drawCallback: function () {ldelim}
            var pages = this.api().page.info().pages;
            var $paginate = $(this.api().table().container()).find('.dataTables_paginate');
            $paginate.toggle(pages > 1);
            // DataTables marca la pagina corrente con la classe Bootstrap
            // ".page-item.active", ma il CSS di Bootstrap Italia (piu'
            // specifico: ".pagination .page-item .page-link", 3 classi
            // contro le 2 di ".page-item.active .page-link") la sovrascrive
            // e stila invece in base all'attributo aria-current sul
            // <a class="page-link"> - senza impostarlo la pagina corrente
            // non si distingue affatto dalle altre (segnalato da Marco,
            // capita su ogni tabella live-rendering, non solo art.23).
            $paginate.find('.page-link').removeAttr('aria-current');
            $paginate.find('.page-item.active .page-link').attr('aria-current', 'page');
        {rdelim},
        {if $block.schema|eq('art.13-rif')}
        columns: [
            {ldelim} data: 'denominazione' {rdelim},
            {ldelim} data: 'telefono' {rdelim},
            {ldelim} data: 'email' {rdelim},
            {ldelim} data: 'pec' {rdelim}
        ]
        {elseif or($block.schema|eq('art.13-op'), $block.schema|eq('art.13-oa'))}
        {* Solo gli organi: gli uffici stanno nell'export e nell'articolazione degli uffici. *}
        columns: [
            {ldelim} data: 'organo', render: function (data, type, row) {ldelim} return renderLinkOrText(data, type, row.organoUrl); {rdelim} {rdelim},
            {ldelim} data: 'competenzeOrgano', render: renderTruncatableText {rdelim}
        ]
        {elseif $block.schema|eq('articolazione-uffici')}
        {* Stesse colonne della tabella degli organi: la struttura di appartenenza
           (e le sue competenze) prende il posto dell'organo. Le strutture di
           vertice hanno le prime due colonne vuote. *}
        columns: [
            {ldelim} data: 'struttura', render: $.fn.dataTable.render.text() {rdelim},
            {ldelim} data: 'competenzeStruttura', render: renderTruncatableText {rdelim},
            {ldelim} data: 'denominazione', render: function (data, type, row) {ldelim} return renderLinkOrText(data, type, row.url); {rdelim} {rdelim},
            {ldelim} data: 'tipologia', render: $.fn.dataTable.render.text() {rdelim},
            {ldelim} data: 'competenze', render: renderTruncatableText {rdelim},
            {ldelim} data: 'nominativo', render: $.fn.dataTable.render.text() {rdelim},
            {ldelim} data: 'telefono', render: $.fn.dataTable.render.text() {rdelim},
            {ldelim} data: 'email', render: $.fn.dataTable.render.text() {rdelim}
        ]
        {elseif $block.schema|eq('art.35-proc')}
        {* render.text(): i testi li scrivono i redattori, mai interpretati come HTML. La denominazione e' un link
           alla pagina del procedimento; il servizio e' un link solo se collegato a una scheda servizio
           (servizioUrl), altrimenti il testo dei tempi di attivazione; i pagamenti sono un link solo se l'indirizzo
           e' http(s) (pagamentiUrl, deciso lato server). Una colonna per ogni campo del procedimento. *}
        columns: [
            {ldelim} data: 'tipologia', render: $.fn.dataTable.render.text() {rdelim},
            {ldelim} data: 'denominazione', render: function (data, type, row) {ldelim} return renderLinkOrText(data, type, row.url); {rdelim} {rdelim},
            {ldelim} data: 'descrizione', render: renderTruncatableText {rdelim},
            {ldelim} data: 'riferimenti', render: renderTruncatableText {rdelim},
            {ldelim} data: 'unita', render: $.fn.dataTable.render.text() {rdelim},
            {ldelim} data: 'ufficio', render: $.fn.dataTable.render.text() {rdelim},
            {ldelim} data: 'ufficioCompetente', render: $.fn.dataTable.render.text() {rdelim},
            {ldelim} data: 'ufficioIstanze', render: $.fn.dataTable.render.text() {rdelim},
            {ldelim} data: 'accesso', render: renderTruncatableText {rdelim},
            {ldelim} data: 'termine', render: $.fn.dataTable.render.text() {rdelim},
            {ldelim} data: 'dichiarazione', render: $.fn.dataTable.render.text() {rdelim},
            {ldelim} data: 'silenzio', render: $.fn.dataTable.render.text() {rdelim},
            {ldelim} data: 'tutela', render: renderTruncatableText {rdelim},
            {ldelim} data: 'servizio', render: function (data, type, row) {ldelim} return renderLinkOrText(data, type, row.servizioUrl); {rdelim} {rdelim},
            {ldelim} data: 'pagamenti', render: function (data, type, row) {ldelim} return renderLinkOrText(data, type, row.pagamentiUrl); {rdelim} {rdelim},
            {ldelim} data: 'titolare', render: $.fn.dataTable.render.text() {rdelim},
            {ldelim} data: 'attivazione', render: renderTruncatableText {rdelim}
        ],
        order: [[1, 'asc']]
        {elseif or($block.schema|eq('art.31-oiv'), $block.schema|eq('art.31-or'), $block.schema|eq('art.12-cod'), $block.schema|eq('art.12-prog'))}
        columns: [
            {ldelim} data: 'tipo' {rdelim},
            {ldelim} data: 'data' {rdelim},
            {ldelim} data: 'documento', render: function (data, type, row) {ldelim}
                if (type !== 'display' || !row.url) {ldelim} return data; {rdelim}
                var div = document.createElement('div');
                div.textContent = data;
                var a = document.createElement('a');
                a.href = row.url;
                a.innerHTML = div.innerHTML;
                return a.outerHTML;
            {rdelim} {rdelim}
        ]
        {elseif $block.schema|eq('art.39-varianti')}
        columns: [
            {ldelim} data: 'titolo', render: function (data, type, row) {ldelim}
                if (type !== 'display') {ldelim} return data; {rdelim}
                var a = document.createElement('a');
                a.href = row.url;
                a.textContent = data;
                return a.outerHTML;
            {rdelim} {rdelim},
            {ldelim} data: 'dataAdozione', render: function (data, type, row) {ldelim}
                if (type === 'sort' || type === 'type') {ldelim} return row.dataAdozioneTs || 0; {rdelim}
                var act = (row.tipoAtto || '') + (row.numero ? ' n. ' + row.numero : '') + (data ? ' del ' + data : '');
                if (type !== 'display') {ldelim} return act + ' ' + (row.oggetto || ''); {rdelim}
                return renderArt39Cell([act.trim(), row.oggetto], [row.adozione]);
            {rdelim} {rdelim},
            {ldelim} data: 'modalita', orderable: false, render: function (data, type, row) {ldelim}
                if (type !== 'display') {ldelim} return data; {rdelim}
                return renderArt39Cell([data, row.termine], [row.avviso]);
            {rdelim} {rdelim},
            {ldelim} data: 'proposte', orderable: false, render: function (data, type, row) {ldelim}
                if (type !== 'display') {ldelim} return (data || []).map(function (p) {ldelim} return p.nome + ' ' + p.oggetto; {rdelim}).join(' '); {rdelim}
                var wrap = document.createElement('div');
                (data || []).forEach(function (p) {ldelim}
                    var item = document.createElement('div');
                    item.className = 'mb-2';
                    item.innerHTML = renderArt39Cell([[p.proponente, p.oggetto].filter(Boolean).join(' - ')], [p.documento]);
                    wrap.appendChild(item);
                {rdelim});
                return wrap.innerHTML;
            {rdelim} {rdelim},
            {ldelim} data: 'motivazione', orderable: false, render: function (data, type, row) {ldelim}
                if (type !== 'display') {ldelim} return data; {rdelim}
                return renderArt39Cell([data], [row.approvazione]);
            {rdelim} {rdelim},
            {ldelim} data: 'atti', orderable: false, render: function (data, type, row) {ldelim}
                if (type !== 'display') {ldelim} return (data || []).map(function (d) {ldelim} return d.nome; {rdelim}).join(' '); {rdelim}
                return renderArt39Cell([], data || []);
            {rdelim} {rdelim}
        ],
        order: [[1, 'desc']]
        {elseif or($block.schema|eq('art.23-org'), $block.schema|eq('art.23-altra-tipologia'))}
        columns: [
            {ldelim} data: 'data', render: function (data, type, row) {ldelim}
                if (type === 'sort' || type === 'type') {ldelim} return row.dataTimestamp || 0; {rdelim}
                return data;
            {rdelim} {rdelim},
            {ldelim} data: 'numero', orderable: false {rdelim},
            {ldelim} data: 'denominazione', orderable: false {rdelim},
            {ldelim} data: 'oggetto', render: function (data, type, row) {ldelim}
                if (type !== 'display' || !row.url) {ldelim} return data; {rdelim}
                var div = document.createElement('div');
                div.textContent = data;
                var a = document.createElement('a');
                a.href = row.url;
                a.innerHTML = div.innerHTML;
                return a.outerHTML;
            {rdelim} {rdelim},
            {ldelim} data: 'strutturaResponsabile', orderable: false {rdelim}
        ],
        order: [[0, 'desc']]
        {else}
        columns: [
            {ldelim} data: 'organo', render: function (data, type, row) {ldelim} return renderLinkOrText(data, type, row.organoUrl); {rdelim} {rdelim},
            {ldelim} data: 'competenzeOrgano', render: renderTruncatableText {rdelim},
            {ldelim} data: 'denominazione', render: function (data, type, row) {ldelim}
                if (type !== 'display' || !row.url) {ldelim} return data; {rdelim}
                var div = document.createElement('div');
                div.textContent = data;
                var a = document.createElement('a');
                a.href = row.url;
                a.innerHTML = div.innerHTML;
                return a.outerHTML;
            {rdelim} {rdelim},
            {ldelim} data: 'tipologia' {rdelim},
            {ldelim} data: 'competenze', render: renderTruncatableText {rdelim},
            {ldelim} data: 'nominativo' {rdelim},
            {ldelim} data: 'telefono' {rdelim},
            {ldelim} data: 'email' {rdelim}
        ]
        {/if}
    {rdelim});
    {/foreach}

    // Popola un filtro a tendina da una lista di valori ricevuta dal server
    // (opzioni calcolate con le faccette Solr, vedi
    // Art23Serializer::getFilterOptions()).
    function populateArt23Select($select, options) {ldelim}
        (options || []).forEach(function (option) {ldelim}
            $select.append($('<option></option>').attr('value', option.value).text(option.label));
        {rdelim});
    {rdelim}

    // Uniforma lo stile dei 3 filtri a tendina (Tipologia/Ufficio/Anno) a
    // quello del filtro data (campo testuale, non un <select> nativo) e
    // aggiunge la digitazione per filtrare - richiesto da Marco, utile
    // soprattutto per "Ufficio" su enti con molte unita' organizzative.
    // Stessa configurazione di jquery.opendata_remote_gui.js (filtri a
    // faccette di opendata_remote_gui.tpl/ricerca_luoghi.tpl/
    // search_people_by_role.tpl, l'uso gia' funzionante di questa libreria
    // nel progetto): displayMenu 'overlay' (il menu va in overlay sul resto
    // della pagina invece di spingerlo in basso), dropdownArrow disabilitata,
    // placeholder "Seleziona", autoselect false. Niente preserveNullOptions (default libreria, non
    // impostato nemmeno da jquery.opendata_remote_gui.js): "Tutti" non
    // compare tra i suggerimenti, sarebbe ridondante con il campo vuoto
    // (gia' di per se' "nessun filtro" = "Tutti") - richiesto da Marco.
    // enhanceSelectElement() va chiamato DOPO aver popolato le <option>
    // (legge lo stato del <select> in quel momento) e rinomina l'id del
    // <select> originale in "<id>-select", nascondendolo - l'handler jQuery
    // gia' agganciato sotto per 'change' resta valido perche' e' legato al
    // nodo DOM, non all'id. onConfirm: stesso pattern di
    // jquery.opendata_remote_gui.js (query vuota => opzione con value vuoto,
    // cioe' "Tutti", che qui esiste davvero in markup anche se non e' tra i
    // suggerimenti) ma con trigger('change') esplicito al posto della
    // chiamata diretta a runSearch() del widget faccette - serve perche' il
    // default della libreria imposta solo `option.selected = true` SENZA
    // sparare alcun evento 'change' (mai dispatchato su una modifica fatta
    // da JS): senza il trigger() i filtri smetterebbero di funzionare
    // scegliendo un valore dall'autocomplete.
    function enhanceArt23Select($select) {ldelim}
        var select = $select.get(0);
        accessibleAutocomplete.enhanceSelectElement({ldelim}
            selectElement: select,
            showAllValues: true,
            autoselect: false,
            displayMenu: 'overlay',
            placeholder: "{'Select'|i18n('bootstrapitalia/anac_export')|wash()}",
            dropdownArrow: function () {ldelim} return null; {rdelim},
            defaultValue: '',
            onConfirm: function (query) {ldelim}
                var requestedOption;
                if (query) {ldelim}
                    requestedOption = [].filter.call(select.options, function (option) {ldelim}
                        return (option.textContent || option.innerText) === query;
                    {rdelim})[0];
                {rdelim} else {ldelim}
                    requestedOption = [].filter.call(select.options, function (option) {ldelim}
                        return option.value === '';
                    {rdelim})[0];
                {rdelim}
                if (requestedOption) {ldelim}
                    requestedOption.selected = true;
                    $select.trigger('change');
                {rdelim}
            {rdelim}
        {rdelim});
    {rdelim}

    {foreach $live_rendering.blocks as $block}
    {if $block.server_side}
    (function () {ldelim}
        var domId = '{$block.dom_id}';
        var tableId = 'live-rendering-' + domId + '-table';
        var table = $('#' + tableId).DataTable();
        var options = readEmbeddedRows('live-rendering-' + domId + '-filters');
        if (Array.isArray(options)) {ldelim} options = {ldelim}{rdelim}; {rdelim}
        art23Filters[tableId] = {ldelim}{rdelim};

        populateArt23Select($('#live-rendering-' + domId + '-filter-denominazione'),
            (options.denominazioni || []).map(function (value) {ldelim} return {ldelim} value: value, label: value {rdelim}; {rdelim}));
        populateArt23Select($('#live-rendering-' + domId + '-filter-struttura'),
            (options.strutture || []).map(function (org) {ldelim} return {ldelim} value: org.id, label: org.nome {rdelim}; {rdelim}));
        populateArt23Select($('#live-rendering-' + domId + '-filter-anno'),
            (options.anni || []).map(function (year) {ldelim} return {ldelim} value: year, label: String(year) {rdelim}; {rdelim}));

        function bindFilter(selector, key) {ldelim}
            $(selector).on('change', function () {ldelim}
                art23Filters[tableId][key] = this.value || '';
                table.ajax.reload();
            {rdelim});
        {rdelim}
        bindFilter('#live-rendering-' + domId + '-filter-denominazione', 'denominazione');
        bindFilter('#live-rendering-' + domId + '-filter-struttura', 'struttura');
        bindFilter('#live-rendering-' + domId + '-filter-anno', 'anno');
        bindFilter('#live-rendering-' + domId + '-filter-data-da', 'da');
        bindFilter('#live-rendering-' + domId + '-filter-data-a', 'a');

        enhanceArt23Select($('#live-rendering-' + domId + '-filter-denominazione'));
        enhanceArt23Select($('#live-rendering-' + domId + '-filter-struttura'));
        enhanceArt23Select($('#live-rendering-' + domId + '-filter-anno'));
    {rdelim})();
    {/if}
    {/foreach}
{rdelim});
</script>
