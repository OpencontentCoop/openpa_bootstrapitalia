<?php

/**
 * Binding pagina <-> schema di pubblicazione ANAC, tramite l'attributo
 * `schema_pubblicazione` (ezselection, multi-valore) su `pagina_trasparenza`
 * (installer/modules/trasparenza/classes/pagina_trasparenza.yml), valorizzato
 * da `trasparenza-c1` (patch_content) per ogni pagina reale.
 *
 * Sostituisce i remote_id hardcoded che il cron ANAC usava prima (decisione
 * con Marco il 2026-09-15): un solo binding vero, letto sia dal cron sia dai
 * template - non piu' due copie della stessa mappa da tenere allineate.
 *
 * Non usato per gli schemi ancorati a un oggetto `dataset` (art.4-bis,
 * art.31-cc): la classe `dataset` non ha `schema_pubblicazione` (l'attributo
 * esiste solo su `pagina_trasparenza`), e il remote_id del dataset stesso
 * (es. `dati_sui_pagamenti`, `corte_dei_conti`) e' gia' un identificativo
 * deliberato e leggibile, non un hash opaco - non e' il problema che questa
 * classe risolve. Vedi openpa_bootstrapitalia/classes/anac/CLAUDE.md.
 */
class SchemaPubblicazioneLookup
{
    /**
     * Lingua forzata per tutta la pipeline di export ANAC (schema lookup,
     * serializer, cron): gli obblighi di trasparenza sono normati in
     * italiano, l'export non deve dipendere dalla lingua primaria del sito,
     * che potrebbe non essere ita-IT su un ente plurilingue.
     */
    const EXPORT_LANGUAGE = 'ita-IT';

    /**
     * Deve restare sincronizzato con le opzioni dell'ezselection in
     * installer/modules/trasparenza/classes/pagina_trasparenza.yml
     * (schema_pubblicazione.data_text5) - stessi id, stessi nomi.
     *
     * ATTENZIONE id: più branch in corso possono riservare id diversi prima
     * che tutti arrivino su master - non basta guardare master per sapere
     * quali id sono davvero liberi. Prima di aggiungerne di nuovi,
     * controllare anche i branch attivi (es. `git branch -r | grep
     * trasparenza-additional`) con `git show <branch>:classes/SchemaPubblicazioneLookup.php`.
     * Successo qui il 2026-11-26: 26/27/28 erano gia' riservati da
     * art.23 (trasparenza-additional-scheme-23, gia' su dev) - scoperto
     * solo in revisione finale, non durante lo sviluppo. Gli id 26-28
     * restano quindi un buco qui finche' quel branch non arriva su master:
     * non riusarli per nessun nuovo schema nel frattempo.
     */
    const OPTION_IDS = [
        'art.4-bis' => 1,
        'art.13-as' => 2,
        'art.13-op' => 3,
        'art.13-oa' => 4,
        'art.13-org' => 5,
        'art.31-oiv' => 6,
        'art.31-or' => 7,
        'art.31-cc' => 8,
        'art.13-pa' => 9,
        'art.13-se' => 10,
        'art.31' => 11,
        'art.13-rif' => 12,
        'art.12-scadenz' => 13,
        'art.12-pa-1bis' => 14,
        'art.36-as' => 15,
        'art.36' => 16,
        'art.20-premi' => 17,
        'art.20' => 18,
        'art.20-dirig' => 19,
        'art.20-non-dirig' => 20,
        'art.20-c2' => 21,
        'art.26-27-criteri' => 22,
        'art.26-27-atti-concessione' => 23,
        'art.26-27-atto-revoca' => 24,
        'art.26-27-atti' => 25,
        'art.23-org' => 26,
        'art.23-altra-tipologia' => 27,
        'art.23' => 28,
        'art.29-as' => 29,
        'art.29-PA-prev' => 30,
        'art.29-PA-cons' => 31,
        'art.32-cs' => 32,
        'art.32-cc' => 33,
        'art.32-qs' => 34,
        'art.32-ca' => 35,
        'art.42' => 41,
        'art.35-proc' => 36,
        'art.35-uff' => 37,
        'art.35-uff-istanze' => 38,
        'art.35-uff-sost' => 39,
        'art.35' => 40,
        'art.39-piani' => 42,
        'art.39-varianti' => 43,
        'art.39' => 44,
        // art.12 co.1-2, atti generali (cms#484). 32-44 sono gia' presi da dev (art.32, 35, 42, 39).
        'art.12-rif' => 45,
        'art.12-atti-gen' => 46,
        'art.12-cod' => 47,
        'art.12-prog' => 48,
        'art.12-atti-val' => 49,
        'art.12-statuti' => 50,
        'art.12-pa' => 51,
        'art.12-as' => 52,
    ];

    /**
     * Etichette leggibili per il cittadino, riprese dalla nomenclatura degli
     * obblighi ANAC gia' documentata in #479 (suffisso -> significato) - non
     * gli identificativi tecnici (`art.13-as`), ma cosa rappresentano.
     *
     * Testo sorgente in inglese: lato PHP la localizzazione passa da
     * `\ezpI18n::tr($context, $source)` (stesso meccanismo del filtro
     * template `i18n()`, vedi CLAUDE.md root, sezione i18n) - il sorgente e'
     * sempre l'inglese, mai l'italiano, altrimenti la stringa risulterebbe
     * identica su tutte le lingue finche' non tradotta esplicitamente.
     */
    const LABELS = [
        'art.4-bis' => 'Payment data',
        'art.13-as' => 'Subjective scope',
        'art.13-op' => 'Political governing bodies',
        'art.13-oa' => 'Administration and management bodies',
        'art.13-org' => 'Organisation chart',
        'art.13-rif' => 'References and contacts',
        'articolazione-uffici' => 'Office structure',
        'art.13-pa' => 'Organisation',
        'art.13-se' => 'Organisation',
        'art.31-oiv' => 'Independent evaluation bodies',
        'art.31-or' => 'Audit bodies',
        'art.31-cc' => 'Court of Auditors',
        'art.31' => 'Administrative controls and findings',
        'art.12-scadenz' => 'Administrative deadlines',
        'art.12-pa-1bis' => 'Administrative deadlines',
        'art.36-as' => 'Electronic payments - subjective scope',
        'art.36' => 'IBAN and electronic payments',
        'art.20-premi' => 'Amount of performance-related bonuses',
        'art.20' => 'Amount of performance-related bonuses',
        'art.20-dirig' => 'Executive staff bonus allocation',
        'art.20-non-dirig' => 'Non-executive staff bonus allocation',
        'art.20-c2' => 'Staff bonus allocation criteria',
        'art.26-27-criteri' => 'Grant criteria and procedures',
        'art.26-27-atti-concessione' => 'Grant acts',
        'art.26-27-atto-revoca' => 'Grant revocation acts',
        'art.26-27-atti' => 'Grant acts',
        'art.23-org' => 'Measures adopted by political governing bodies',
        'art.23-altra-tipologia' => 'Measures adopted by executives',
        'art.23' => 'Administrative measures',
        'art.29-as' => 'Subjective scope',
        'art.29-PA-prev' => 'Draft budget',
        'art.29-PA-cons' => 'Final budget',
        'art.32-cs' => 'Service charter and quality standards',
        'art.32-cc' => 'Accounted costs',
        'art.32-qs' => 'Online services',
        'art.32-ca' => 'Class action',
        'art.42' => 'Extraordinary and emergency interventions',
        'art.35-proc' => 'Procedures data',
        'art.35-uff' => 'Office contacts',
        'art.35-uff-istanze' => 'Application submission office',
        'art.35-uff-sost' => 'Holders of substitute power',
        'art.35' => 'Administrative procedures',
        'art.39-piani' => 'Government of the territory acts',
        'art.39-varianti' => 'Urban planning variants',
        'art.39' => 'Planning and government of the territory',
        'art.12-rif' => 'Regulatory references',
        'art.12-atti-gen' => 'General administrative acts',
        'art.12-cod' => 'Code of conduct',
        'art.12-prog' => 'Planning documents',
        'art.12-atti-val' => 'Independent evaluation bodies',
        'art.12-statuti' => 'Statutes and regional laws',
        'art.12-pa' => 'General acts',
        'art.12-as' => 'Subjective scope',
    ];

    /**
     * @return string etichetta leggibile e tradotta, o l'identificativo grezzo se non mappato (non dovrebbe succedere)
     */
    public static function labelForSchema($schema)
    {
        if (!isset(self::LABELS[$schema])) {
            return $schema;
        }

        return \ezpI18n::tr('bootstrapitalia/anac_export', self::LABELS[$schema]);
    }

    /**
     * Schemi per cui il sottotitolo del blocco "Open Data" (spiegazione del
     * perche' ci sono questi file) non va mostrato - decisione hardcoded,
     * uguale per tutti i tenant (non configurabile via ini): mostrato per
     * tutti gli schemi tranne quelli qui elencati.
     */
    const HIDE_EXPORT_SUBTITLE = [
    ];

    /**
     * Schemi che NON sono schemi di pubblicazione ANAC: nella pagina vanno
     * nel gruppo "Formati aggiuntivi", separati dai file Open Data. Decisione
     * hardcoded, uguale per tutti i tenant; si aggiunge qui un identificatore
     * se in futuro ne nasce un altro.
     */
    const NON_ANAC_SCHEMAS = [
        'articolazione-uffici',
    ];

    public static function isAnacSchema($schema)
    {
        return !in_array($schema, self::NON_ANAC_SCHEMAS, true);
    }

    public static function shouldShowExportSubtitle($schema)
    {
        return !in_array($schema, self::HIDE_EXPORT_SUBTITLE, true);
    }

    /**
     * Un solo scan della classe `pagina_trasparenza` per tutti gli schemi
     * insieme, non uno scan per schema - il cron risolve tutti i nodi che
     * gli servono con una sola chiamata a inizio funzione.
     *
     * @return \eZContentObject[] schemaIdentifier => oggetto pagina_trasparenza che lo espone
     */
    public static function fetchAllBindings()
    {
        $idToName = array_flip(self::OPTION_IDS);
        $bindings = [];

        $class = \eZContentClass::fetchByIdentifier('pagina_trasparenza');
        if (!$class instanceof \eZContentClass) {
            return $bindings;
        }

        foreach (\eZContentObject::fetchSameClassList($class->attribute('id'), true) as $object) {
            $dataMap = $object->fetchDataMap(false, self::EXPORT_LANGUAGE);
            if (!isset($dataMap['schema_pubblicazione'])) {
                continue;
            }

            foreach ($dataMap['schema_pubblicazione']->content() as $selectedId) {
                if (!isset($idToName[(int)$selectedId])) {
                    continue;
                }
                $schema = $idToName[(int)$selectedId];
                if (isset($bindings[$schema]) && $bindings[$schema]->attribute('id') !== $object->attribute('id')) {
                    \eZDebug::writeWarning(
                        "SchemaPubblicazioneLookup: schema '{$schema}' dichiarato da piu' di una pagina_trasparenza (oggetti {$bindings[$schema]->attribute('id')} e {$object->attribute('id')}) - vince l'ultimo trovato, un ente non dovrebbe avere sia trasparenza-c1 sia trasparenza-c2 installati",
                        __METHOD__
                    );
                }
                $bindings[$schema] = $object;
            }
        }

        // Schema virtuale: stessa pagina di art.13-as (vedi SCHEMA_ARTICOLAZIONE_UFFICI),
        // cosi' chi risolve "quale pagina espone questo schema" (cache, ancoraggio
        // degli url) non deve conoscere il caso speciale.
        if (isset($bindings['art.13-as']) && self::isSchemaEnabled(self::SCHEMA_ARTICOLAZIONE_UFFICI)) {
            $bindings[self::SCHEMA_ARTICOLAZIONE_UFFICI] = $bindings['art.13-as'];
        }

        return $bindings;
    }

    /**
     * Schema "virtuale": non e' un'opzione di `schema_pubblicazione` (nessuna
     * modifica all'installer) e non e' uno schema ANAC - tabella e CSV
     * "Articolazione degli uffici" per gli enti locali. Compare su ogni pagina
     * che dichiara `art.13-as`, se EnableArt13ArticolazioneUffici e' attivo.
     */
    const SCHEMA_ARTICOLAZIONE_UFFICI = 'articolazione-uffici';

    /**
     * @return bool false per gli schemi spenti dalla configurazione: art.13-oa
     *         senza nessun tag degli organi di gestione, articolazione-uffici
     *         con l'interruttore disattivato. Vero per tutti gli altri.
     */
    public static function isSchemaEnabled($schema)
    {
        if ($schema === 'art.13-oa') {
            return \OpenPABootstrapItalia\Anac\Art13Settings::hasOrganiGestione();
        }
        if ($schema === self::SCHEMA_ARTICOLAZIONE_UFFICI) {
            return \OpenPABootstrapItalia\Anac\Art13Settings::isArticolazioneUfficiEnabled();
        }

        return true;
    }

    /**
     * Dagli schemi dichiarati da una pagina a quelli che espone davvero:
     * toglie quelli spenti (isSchemaEnabled) e aggiunge in coda lo schema
     * virtuale articolazione-uffici se la pagina dichiara art.13-as.
     *
     * @param string[] $declared
     * @return string[]
     */
    public static function filterAndExpandSchemas(array $declared)
    {
        $expandAfterOp = in_array('art.13-as', $declared, true) && self::isSchemaEnabled(self::SCHEMA_ARTICOLAZIONE_UFFICI);
        $result = [];
        $added = false;
        foreach ($declared as $schema) {
            if (self::isSchemaEnabled($schema)) {
                $result[] = $schema;
                // L'articolazione e' la seconda tabella, subito dopo gli organi politici
                if ($expandAfterOp && $schema === 'art.13-op') {
                    $result[] = self::SCHEMA_ARTICOLAZIONE_UFFICI;
                    $added = true;
                }
            }
        }
        if ($expandAfterOp && !$added) {
            $result[] = self::SCHEMA_ARTICOLAZIONE_UFFICI;
        }

        return $result;
    }

    /**
     * @return string[] identificatori schema (es. ['art.13-op', 'art.13-pa']) associati a questo oggetto, vuoto se nessuno
     */
    public static function schemasForObject(\eZContentObject $object)
    {
        $dataMap = $object->fetchDataMap(false, self::EXPORT_LANGUAGE);
        if (!isset($dataMap['schema_pubblicazione'])) {
            return [];
        }

        $idToName = array_flip(self::OPTION_IDS);
        $result = [];
        foreach ($dataMap['schema_pubblicazione']->content() as $selectedId) {
            if (isset($idToName[(int)$selectedId])) {
                $result[] = $idToName[(int)$selectedId];
            }
        }

        return self::filterAndExpandSchemas($result);
    }
}
