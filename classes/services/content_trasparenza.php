<?php

use Opencontent\Opendata\Api\ClassRepository;
use Opencontent\Opendata\Api\ContentSearch;

class ObjectHandlerServiceContentTrasparenza extends ObjectHandlerServiceBase
{
    const PAGINA_TRASPARENZA_CLASS = 'pagina_trasparenza';

    const NOTA_TRASPARENZA_CLASS = 'nota_trasparenza';

    const FOLDER_CLASS = 'folder';

    const BLOCKS_ATTRIBUTE = 'fields_blocks';

    const TABLE_FIELDS_ATTRIBUTE = 'fields';

    const SUGGESTED_CLASSES_ATTRIBUTE = 'suggested_classes';

    const CLASS_GROUP_NAME = 'Amministrazione trasparente';

    /** @var array|null memoizzazione di fetchAttiDiConcessioneRighe() */
    private $attiDiConcessioneRigheCache = null;

    /** @var bool[] memoizzazione di isDatasetEmpty(), per remote_id */
    private $datasetEmptyCache = [];

    function run()
    {
        $this->fnData['has_nota_trasparenza'] = 'hasNotaTrasparenza';
        $this->fnData['nota_trasparenza'] = 'getNotaTrasparenza';

        $this->fnData['count_children_trasparenza'] = 'getCountTrasparenzaChildren';
        $this->fnData['children_trasparenza_fetch_parameters'] = 'getTrasparenzaChildrenFetchParameters';

        $this->fnData['count_children_folder'] = 'getCountFolderChildren';
        $this->fnData['children_folder_fetch_parameters'] = 'getFolderChildrenFetchParameters';

        $this->fnData['count_children'] = 'getCountChildren';
        $this->fnData['children_fetch_parameters'] = 'getChildrenFetchParameters';

        $this->fnData['has_blocks'] = 'hasBlocks';
        $this->fnData['blocks_attribute'] = 'getBlocksAttribute';

        $this->fnData['has_table_fields'] = 'hasTableFields';
        $this->fnData['table_fields_attribute'] = 'getTableFieldsAttribute';
        $this->fnData['table_fields'] = 'getTableFieldsParameters';
        $this->fnData['has_table_fields_replaced_by_live_rendering'] = 'hasTableFieldsReplacedByLiveRendering';

        $this->fnData['show_alert'] = 'showAlert';

        $this->fnData['count_children_extra'] = 'getCountExtraChildren';
        $this->fnData['children_extra_fetch_parameters'] = 'getExtraChildrenFetchParameters';
        $this->fnData['children_extra_exclude_classes'] = 'getExcludeClassesForExtraChildren';

        $this->fnData['remote_id_map'] = 'getRemoteIdMap';

        $this->fnData['use_custom_template'] = 'isUseCustomTemplate';

        $this->fnData['has_anac_exports'] = 'hasAnacExports';
        $this->fnData['anac_exports'] = 'getAnacExports';

        $this->fnData['live_rendering_blocks'] = 'getLiveRenderingBlocks';

        $this->fnData['last_update'] = 'getLastUpdate';
    }

    /**
     * Quante versioni precedenti di ciascun export si elencano in pagina.
     * Lo storico cresce a ogni pubblicazione e non ha limite: in pagina si
     * mostrano solo le ultime. I file delle versioni piu' vecchie restano
     * sul server e raggiungibili dal loro indirizzo (la Guida Online ANAC
     * chiede che le versioni precedenti "restino accessibili", non un elenco
     * completo in pagina).
     */
    const MAX_PREVIOUS_VERSIONS = 5;

    /**
     * Tiene la versione corrente e al massimo $max versioni precedenti (le piu'
     * recenti, nell'ordine ricevuto: ExportPublisher::getVersions() le da dalla
     * piu' recente).
     *
     * @param array $versions elenco di getVersions(), ciascuna con 'isLatest'
     * @return array {versions: array, truncated: bool} truncated e' true se ne
     *         sono state scartate
     */
    public static function limitPreviousVersions(array $versions, $max)
    {
        $kept = [];
        $previous = 0;
        $truncated = false;
        foreach ($versions as $version) {
            if (!empty($version['isLatest'])) {
                $kept[] = $version;
                continue;
            }
            if ($previous < (int)$max) {
                $kept[] = $version;
                $previous++;
            } else {
                $truncated = true;
            }
        }

        return ['versions' => $kept, 'truncated' => $truncated];
    }

    /**
     * Export ANAC (#479, discoverability): elenco degli schemi che QUESTA
     * pagina espone (via schema_pubblicazione, vedi SchemaPubblicazioneLookup)
     * gia' pubblicati almeno una volta (con url dell'ultima versione e
     * storico), o falliti all'ultimo tentativo del cron (solo per utenti
     * loggati - vedi ExportErrorTracker, cms#488). Non filtrato su
     * isPaginaTrasparenza(): l'attributo schema_pubblicazione esiste solo su
     * pagina_trasparenza, quindi un oggetto di un'altra classe restituisce
     * sempre [] per costruzione (nessun controllo esplicito necessario).
     *
     * Alcuni schemi possono essere nascosti anche se gia' pubblicati in
     * passato, quando il loro dato sorgente e' vuoto ADESSO - [Trasparenza]
     * HideExportIfEmpty[] (ini, array di schema identifier), stesso pattern
     * di HideLiveRenderingBlockIfEmpty ma applicato all'export invece che al
     * rendering live (vedi getLiveRenderingBlocks() sotto). A differenza del
     * rendering live, qui non tocchiamo mai la pubblicazione del cron (che
     * continua a scrivere un CSV con sola intestazione se vuoto, vedi
     * publishArt2627() in cronjobs/anac_export.php) - solo la visibilita'
     * del link in pagina, senza guardare il tracking storico
     * (ExportPublisher::getLatestUrls() non c'entra con questo controllo).
     *
     * @return array [] se questa pagina non espone nessuno schema ANAC (o li
     *         espone ma nessuno e' mai stato pubblicato ne' fallito),
     *         altrimenti lista di ['schema' => 'art.31-oiv', 'label' =>
     *         'Organismi indipendenti di valutazione', 'error' =>
     *         ['message' => string, 'date' => 'gg/mm/aaaa']|null, e, solo se
     *         gia' pubblicato almeno una volta: 'latest_urls' => ['csv' =>
     *         '...'], 'last_modified' => 'gg/mm/aaaa', 'last_modified_time'
     *         => 'hh:mm'|null (null sui tracking scritti prima di questo
     *         campo, finche' non ripubblicano), 'versions' => [...]] (vedi
     *         ExportPublisher::getVersions())
     */
    protected function getAnacExports()
    {
        if (!$this->container->hasContentObject()) {
            return [];
        }

        $schemas = \SchemaPubblicazioneLookup::schemasForObject($this->container->getContentObject());
        $schemasToHideIfEmpty = (array)OpenPAINI::variable('Trasparenza', 'HideExportIfEmpty', []);

        // L'errore dell'ultimo tentativo di export (vedi
        // ExportErrorTracker/cronjobs/anac_export.php) e' un dettaglio
        // operativo per chi gestisce i dati, non per un visitatore anonimo -
        // stesso principio gia' in uso altrove in questo file (vedi
        // require_user in parseTableFieldsParameter()).
        $isLoggedIn = !eZUser::currentUser()->isAnonymous();

        $exports = [];
        foreach ($schemas as $schema) {
            if (in_array($schema, $schemasToHideIfEmpty, true) && $this->isAnacSchemaSourceEmpty($schema)) {
                continue;
            }

            // Dati di un dataset nascosto: non si mostra il link all'export
            // (il cron non lo aggiorna piu', ticket 32493).
            if (!\OpenPABootstrapItalia\Anac\DatasetVisibility::isSchemaSourcePublic($schema)) {
                continue;
            }

            $publisher = new \OpenPABootstrapItalia\Anac\ExportPublisher($schema);
            $latestUrls = $publisher->getLatestUrls();
            $error = $isLoggedIn ? (new \OpenPABootstrapItalia\Anac\ExportErrorTracker($schema))->getError() : null;

            if (empty($latestUrls) && $error === null) {
                // mai pubblicato (schema dichiarato ma cron non ancora
                // passato) e nessun errore da segnalare - non mostrare un
                // blocco vuoto/rotto.
                continue;
            }

            $export = [
                'schema' => $schema,
                'label' => \SchemaPubblicazioneLookup::labelForSchema($schema),
                'error' => $error,
                // Default per uno schema mai pubblicato con successo (solo
                // errore) - il template itera su questi campi anche quando
                // $latestUrls e' vuoto, senza chiavi mancanti.
                'latest_urls' => [],
                'last_modified' => null,
                'last_modified_time' => null,
                'versions' => [],
                'versions_truncated' => false,
                'show_subtitle' => false,
            ];

            if (!empty($latestUrls)) {
                // Schemi diversi sulla stessa pagina possono avere date di
                // ultimo aggiornamento diverse (es. "Articolazione degli
                // uffici" espone sia art.13-as sia art.13-op, aggiornati
                // indipendentemente l'uno dall'altro) - la data va mostrata
                // per schema, non come sottotitolo unico di pagina. La
                // versione corrente e' sempre il primo elemento di
                // getVersions() (isLatest: true).
                $versions = $publisher->getVersions();

                // L'ora e' letta dal tracking corrente, non da $versions[0]:
                // e' mostrata solo nella lista corrente, non nello storico
                // versioni (vedi ExportPublisher::resolveAndPublish()),
                // quindi non serve farla transitare da
                // getVersions()/extractVersion().
                $tracking = $publisher->getTracking();

                // Il link mostrato in pagina punta al file datato (gia'
                // risolto in $versions[0], stesso usato dallo storico
                // "versioni precedenti"), non piu' all'alias "-latest" -
                // richiesta esplicita di Marco (piu' comodo per chi deve
                // referenziare o controllare una versione specifica). Il
                // file "-latest" resta comunque pubblicato e raggiungibile
                // (ExportPublisher::writeVersionedFile() lo scrive sempre),
                // solo non e' piu' il link mostrato qui.
                $export['latest_urls'] = $versions[0]['urls'];
                $export['last_modified'] = $versions[0]['dataUltimaModifica'];
                $export['last_modified_time'] = $tracking['oraUltimaModifica'] ?? null;
                $limited = self::limitPreviousVersions($versions, self::MAX_PREVIOUS_VERSIONS);
                $export['versions'] = $limited['versions'];
                $export['versions_truncated'] = $limited['truncated'];
                $export['show_subtitle'] = \SchemaPubblicazioneLookup::shouldShowExportSubtitle($schema);
            }

            $exports[] = $export;
        }

        // Piu' schemi possono avere stessa etichetta e stesso errore (es.
        // "Atti di concessione" in CSV e in JSON, entrambi generati dagli
        // stessi dati): l'errore va elencato una volta sola nel riquadro.
        $errorsSeen = [];
        foreach ($exports as $index => $export) {
            $exports[$index]['error_is_duplicate'] = false;
            if ($export['error'] !== null) {
                $key = $export['label'] . '|' . $export['error']['message'];
                if (isset($errorsSeen[$key])) {
                    $exports[$index]['error_is_duplicate'] = true;
                }
                $errorsSeen[$key] = true;
            }
        }

        return $exports;
    }

    /**
     * Righe del dataset "Atti di concessione" (art.26-27-atti-concessione,
     * art.26-27-atto-revoca, art.26-27-atti) - memoizzate per richiesta,
     * una sola query anche se la pagina dichiara piu' di uno di questi tre
     * schemi (caso normale: le tre sottosezioni sono sempre sulla stessa
     * pagina).
     *
     * @return array righe grezze ($searchableObject->getDataset()->getData()),
     *         [] se il dataset non esiste su questo sito o non ha righe
     */
    private function fetchAttiDiConcessioneRighe()
    {
        if ($this->attiDiConcessioneRigheCache === null) {
            $this->attiDiConcessioneRigheCache = [];
            $attiObject = \eZContentObject::fetchByRemoteID('atti_di_concessione');
            if ($attiObject instanceof \eZContentObject) {
                $attiDataMap = $attiObject->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
                $attiAttribute = $attiDataMap['csv_resource'] ?? null;
                if ($attiAttribute !== null) {
                    $serializer = new \OpenPABootstrapItalia\Anac\Serializer\Art2627Serializer(null, $attiAttribute);
                    $this->attiDiConcessioneRigheCache = $serializer->fetchRigheAtti();
                }
            }
        }

        return $this->attiDiConcessioneRigheCache;
    }

    /**
     * Se un dataset di uno schema ANAC (art.29 "Bilancio preventivo"/
     * "Bilancio consuntivo", cms#556; art.32 costi contabilizzati, servizi in
     * rete, class action, cms#528; art.42 provvedimenti straordinari, cms#530)
     * e' vuoto - memoizzato per richiesta e per
     * remote_id (una cache per dataset: con piu' dataset sulla stessa pagina
     * il risultato di uno non deve mai valere per un altro). A differenza di
     * fetchAttiDiConcessioneRighe() sopra (che serve anche a mappare il
     * singolo stato di revoca), qui l'unico uso e' un controllo di
     * vuoto/non-vuoto (isAnacSchemaSourceEmpty()): basta
     * countSearchableObjects(), non serve caricare tutte le righe ad ogni
     * rendering della pagina "Bilanci" (trovato in revisione, 2026-11-26 -
     * la prima versione caricava l'intero dataset solo per un empty()).
     *
     * @param string $remoteId remote_id del dataset
     * @return bool true se il dataset non esiste su questo sito o non ha righe
     */
    private function isDatasetEmpty($remoteId)
    {
        if (!array_key_exists($remoteId, $this->datasetEmptyCache)) {
            $empty = true;
            $object = \eZContentObject::fetchByRemoteID($remoteId);
            if ($object instanceof \eZContentObject) {
                $dataMap = $object->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
                $attribute = $dataMap['csv_resource'] ?? null;
                if ($attribute !== null) {
                    $repository = new \OpendataDatasetSearchableRepository($attribute);
                    $empty = $repository->countSearchableObjects() === 0;
                }
            }
            $this->datasetEmptyCache[$remoteId] = $empty;
        }

        return $this->datasetEmptyCache[$remoteId];
    }

    /**
     * @return bool true se il dataset "Atti di governo del territorio" (art.39) non esiste o non ha righe
     */
    private function isArt39AttiEmpty()
    {
        $object = \eZContentObject::fetchByRemoteID(\OpenPABootstrapItalia\Anac\Serializer\Art39Serializer::DATASET_REMOTE_ID);
        if (!$object instanceof \eZContentObject) {
            return true;
        }
        $dataMap = $object->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
        if (!isset($dataMap['csv_resource'])) {
            return true;
        }
        $repository = new \OpendataDatasetSearchableRepository($dataMap['csv_resource']);

        return $repository->countSearchableObjects() === 0;
    }

    /**
     * @return bool true se il dato sorgente di $schema e' vuoto ADESSO -
     *         usato solo da getAnacExports() quando lo schema e' elencato in
     *         [Trasparenza] HideExportIfEmpty[]. Schema sconosciuto a questo
     *         controllo: fail-safe, false (non nascondere mai un export gia'
     *         pubblicato per un criterio che non sappiamo valutare).
     */
    private function isAnacSchemaSourceEmpty($schema)
    {
        switch ($schema) {
            case \OpenPABootstrapItalia\Anac\Serializer\Art2627Serializer::SCHEMA_IDENTIFIER_ATTI_CONCESSIONE:
            case \OpenPABootstrapItalia\Anac\Serializer\Art2627Serializer::SCHEMA_IDENTIFIER_ATTI:
                return empty($this->fetchAttiDiConcessioneRighe());

            case \OpenPABootstrapItalia\Anac\Serializer\Art2627Serializer::SCHEMA_IDENTIFIER_ATTO_REVOCA:
                $serializer = new \OpenPABootstrapItalia\Anac\Serializer\Art2627Serializer();
                foreach ($this->fetchAttiDiConcessioneRighe() as $riga) {
                    // hasRevoca(), non mapRigaAtti(): quest'ultima valida telefono e
                    // importo e lancia su un dato sbagliato, mandando in 500
                    // l'intera pagina pubblica - qui basta sapere se c'e' una revoca.
                    if ($serializer->hasRevoca($riga)) {
                        return false;
                    }
                }

                return true;

            case \OpenPABootstrapItalia\Anac\Serializer\Art35Serializer::SCHEMA_IDENTIFIER_PROC:
            case \OpenPABootstrapItalia\Anac\Serializer\Art35Serializer::SCHEMA_IDENTIFIER_UFF:
            case \OpenPABootstrapItalia\Anac\Serializer\Art35Serializer::SCHEMA_IDENTIFIER_UFF_ISTANZE:
            case \OpenPABootstrapItalia\Anac\Serializer\Art35Serializer::SCHEMA_IDENTIFIER_UFF_SOST:
            case \OpenPABootstrapItalia\Anac\Serializer\Art35Serializer::SCHEMA_IDENTIFIER_JSON:
                // file senza dati: il link non ha senso (un ente che non usa il potere sostitutivo
                // o non ha procedimenti su istanza di parte non pubblica quei due file)
                $source = \OpenPABootstrapItalia\Anac\Serializer\Art35Serializer::describeSource(
                    $this->container->getContentObject()->attribute('main_node_id')
                );
                if ($schema === \OpenPABootstrapItalia\Anac\Serializer\Art35Serializer::SCHEMA_IDENTIFIER_UFF_ISTANZE) {
                    return !$source['istanze'];
                }
                if ($schema === \OpenPABootstrapItalia\Anac\Serializer\Art35Serializer::SCHEMA_IDENTIFIER_UFF_SOST) {
                    return !$source['sostitutivo'];
                }

                return $source['procedimenti'] === 0;
            case \OpenPABootstrapItalia\Anac\Serializer\Art42Serializer::SCHEMA_IDENTIFIER:
                return $this->isDatasetEmpty('provvedimenti_straordinari');

            case \OpenPABootstrapItalia\Anac\Serializer\Art29Serializer::SCHEMA_IDENTIFIER_PA_PREV:
                return $this->isDatasetEmpty('bilancio_preventivo');

            case \OpenPABootstrapItalia\Anac\Serializer\Art29Serializer::SCHEMA_IDENTIFIER_PA_CONS:
                return $this->isDatasetEmpty('bilancio_consuntivo');

            case \OpenPABootstrapItalia\Anac\Serializer\Art29Serializer::SCHEMA_IDENTIFIER_AS:
                // "Ambito soggettivo" da solo non ha senso se NESSUNO dei
                // due dataset ha righe - nascosto solo in quel caso (se
                // solo uno dei due e' vuoto, l'altro schema resta
                // comunque pubblicato e collegato).
                return $this->isDatasetEmpty('bilancio_preventivo')
                    && $this->isDatasetEmpty('bilancio_consuntivo');

            case \OpenPABootstrapItalia\Anac\Serializer\Art32Serializer::SCHEMA_IDENTIFIER_CC:
                return $this->isDatasetEmpty('costi_contabilizzati');

            case \OpenPABootstrapItalia\Anac\Serializer\Art32Serializer::SCHEMA_IDENTIFIER_QS:
                return $this->isDatasetEmpty('servizi_in_rete');

            case \OpenPABootstrapItalia\Anac\Serializer\Art32Serializer::SCHEMA_IDENTIFIER_CA:
                return $this->isDatasetEmpty('class_action');

            case \OpenPABootstrapItalia\Anac\Serializer\Art39Serializer::SCHEMA_IDENTIFIER_PIANI:
                return $this->isArt39AttiEmpty();

            case \OpenPABootstrapItalia\Anac\Serializer\Art39Serializer::SCHEMA_IDENTIFIER_VARIANTI:
                return \OpenPABootstrapItalia\Anac\Serializer\Art39Serializer::countVariantiPubbliche() === 0;

            case \OpenPABootstrapItalia\Anac\Serializer\Art39Serializer::SCHEMA_IDENTIFIER_JSON:
                return $this->isArt39AttiEmpty()
                    && \OpenPABootstrapItalia\Anac\Serializer\Art39Serializer::countVariantiPubbliche() === 0;

            default:
                return false;
        }
    }

    /**
     * @return array|false array con chiave 'blocks' (una per schema con
     *         fornitore live attivo su questa pagina E con almeno una riga
     *         di dati: 'schema', 'title', 'rows_json', 'dom_id'), oppure
     *         false se nessuno schema dichiarato da questa pagina ha un
     *         fornitore registrato in LiveRenderingRegistry CON dati non
     *         vuoti (la pagina resta sul meccanismo fields/datatable
     *         esistente, invariato). L'invalidazione della cache HTTP di
     *         questa pagina non dipende da un tag calcolato qui - vedi
     *         LiveRenderingRegistry::clearAllCaches().
     *
     * Attivazione automatica: dipende solo da quali schemi la pagina
     * dichiara in schema_pubblicazione (gia' esistente), non da un nuovo
     * interruttore - vedi LiveRenderingRegistry per il perche'.
     *
     * **Uno schema con fornitore ma zero righe viene omesso SOLO se
     * configurato** (deciso con Marco il 2026-11-11, poi corretto in corsa
     * nella stessa giornata): prima di questo fix uno schema con provider
     * registrato produceva sempre un blocco (titolo + tabella), anche con
     * `rows_json` pari a `"[]"` - un titolo di sezione seguito da una
     * tabella vuota ("Nessun dato disponibile nella tabella"). Stesso
     * principio gia' in uso in getAnacExports() poco sopra per i link di
     * download (`if (empty($latestUrls)) continue;`, "non mostrare un
     * blocco vuoto/rotto") - qui mancava.
     *
     * **Non e' un comportamento unico per tutti gli schemi** - abilitato
     * schema per schema via `[Trasparenza] HideLiveRenderingBlockIfEmpty[]`
     * (openpa.ini), per ora solo `art.13-op` (deciso con Marco, non
     * generalizzato subito a tutti): "vuoto" per la TABELLA live (zero righe
     * appiattite) non e' detto coincida con "vuoto" per l'EXPORT pubblicato
     * dal cron (`cronjobs/anac_export.php`, che non ha questo controllo e
     * non lo avra' - rischio di lasciare un `-latest` non aggiornato se il
     * dato passasse da non-vuoto a vuoto, vedi discussione con Marco) - uno
     * schema alla volta, solo dopo aver verificato che la differenza non
     * produca un'incoerenza percepibile tra tabella e link di download.
     */
    protected function getLiveRenderingBlocks()
    {
        if (!$this->isPaginaTrasparenza() || !$this->container->hasContentObject()) {
            return false;
        }

        $schemas = \SchemaPubblicazioneLookup::schemasForObject($this->container->getContentObject());
        $schemasToHideIfEmpty = (array)OpenPAINI::variable('Trasparenza', 'HideLiveRenderingBlockIfEmpty', []);

        $blocks = [];
        $errors = [];
        $isLoggedIn = !eZUser::currentUser()->isAnonymous();
        foreach ($schemas as $schema) {
            if (!\OpenPABootstrapItalia\Anac\LiveRenderingRegistry::hasProvider($schema)) {
                continue;
            }

            // Un errore nel calcolo di UNA tabella (dato inatteso, tassonomia
            // mancante...) non deve mandare in errore 500 l'intera pagina
            // pubblica: si registra nei log e, solo per gli utenti loggati,
            // si mostra l'errore al posto della tabella (stesso criterio del
            // banner errori degli export, vedi ExportErrorTracker). Il
            // visitatore anonimo non vede ne' la tabella ne' un messaggio.
            $serverSide = \OpenPABootstrapItalia\Anac\LiveRenderingRegistry::isServerSide($schema);
            $filtersJson = null;
            try {
                if ($serverSide) {
                    // Tabella a pagine servite dal server (view
                    // anac_export/live_rows): in pagina non si incorporano
                    // righe, solo le opzioni dei filtri (faccette Solr, costo
                    // costante).
                    $rowsJson = '[]';
                    $filtersJson = (new \OpenPABootstrapItalia\Anac\PageProvvedimentiProvider())
                        ->getFilterOptionsJson(\OpenPABootstrapItalia\Anac\LiveRenderingRegistry::SERVER_SIDE_GROUPS[$schema]);
                } else {
                    $rowsJson = \OpenPABootstrapItalia\Anac\LiveRenderingRegistry::render($schema);
                }
            } catch (\Throwable $e) {
                eZDebug::writeError($schema . ': ' . $e->getMessage(), __METHOD__);
                if ($isLoggedIn) {
                    $errors[] = [
                        'schema' => $schema,
                        'title' => $this->getLiveRenderingBlockTitle($schema),
                        'message' => $e->getMessage(),
                    ];
                }
                continue;
            }
            if (!$serverSide && in_array($schema, $schemasToHideIfEmpty, true) && empty(json_decode($rowsJson, true))) {
                continue;
            }

            $blocks[] = [
                'schema' => $schema,
                'title' => $this->getLiveRenderingBlockTitle($schema),
                'rows_json' => $rowsJson,
                'server_side' => $serverSide,
                'filters_json' => $filtersJson,
                'dom_id' => preg_replace('/[^a-z0-9]+/', '-', strtolower($schema)),
                'column_labels' => $this->getOrganizationFieldLabels(),
            ];
        }

        if (empty($blocks) && empty($errors)) {
            return false;
        }

        return [
            'blocks' => $blocks,
            'errors' => $errors,
        ];
    }

    /**
     * Il nome ufficiale dello schema ANAC (es. "Organi di indirizzo
     * politico") resta invariato per i link di export - vedi
     * getAnacExports(), che lo riusa cosi' com'e' - ma come titolo della
     * tabella live e' fuorviante per art.13-op/art.13-oa: la tabella elenca
     * gli UFFICI raggruppati per organo, non gli organi stessi. Prefisso
     * "Uffici degli " riusando lo stesso nome (lcfirst() per il raccordo
     * grammaticale), non una stringa statica separata.
     */
    private function getLiveRenderingBlockTitle($schema)
    {
        $label = \SchemaPubblicazioneLookup::labelForSchema($schema);
        if (in_array($schema, [
            \OpenPABootstrapItalia\Anac\Serializer\Art13Serializer::SCHEMA_IDENTIFIER_OP,
            \OpenPABootstrapItalia\Anac\Serializer\Art13Serializer::SCHEMA_IDENTIFIER_OA,
        ], true)) {
            return ezpI18n::tr('bootstrapitalia/anac_export', 'Offices of %label', null, ['%label' => lcfirst($label)]);
        }

        return $label;
    }

    /**
     * @return array etichette di colonna prese dal nome reale, gia'
     *         localizzato nella lingua del sito, degli attributi della
     *         content class `organization` usati da Art13Serializer
     *         (main_function, office_manager) - stesso meccanismo gia' usato
     *         da parseTableFieldsParameter() per le tabelle dichiarative
     *         (vedi sopra, $field['name'][$locale]), cosi' non serve
     *         mantenere una traduzione statica separata per "Competenze"/
     *         "Responsabile": seguono automaticamente il nome che il
     *         redattore ha dato a quell'attributo sulla classe, in qualunque
     *         lingua del sito. "Organo"/"Ufficio"/"Tipologia"/"Telefono"/
     *         "Email" restano invece traduzioni statiche (context
     *         bootstrapitalia/anac_export): sono concetti sintetici della
     *         tabella (ruolo nella gerarchia, colonne estratte da una matrice
     *         a testo libero), non corrispondono 1:1 a un singolo attributo
     *         della content class.
     */
    private function getOrganizationFieldLabels()
    {
        $locale = eZINI::instance()->variable('RegionalSettings', 'Locale');
        $labels = [
            'competenze' => ezpI18n::tr('bootstrapitalia/anac_export', 'Body competencies'),
            'responsabile' => ezpI18n::tr('bootstrapitalia/anac_export', 'Manager'),
        ];

        try {
            $classRepository = new ClassRepository();
            $class = (array)$classRepository->load('organization');
            foreach ($class['fields'] as $field) {
                if ($field['identifier'] === 'main_function' && isset($field['name'][$locale])) {
                    $labels['competenze'] = $field['name'][$locale];
                } elseif ($field['identifier'] === 'office_manager' && isset($field['name'][$locale])) {
                    $labels['responsabile'] = $field['name'][$locale];
                }
            }
        } catch (\Exception $e) {
            // Mantiene i fallback statici sopra se la classe non e' leggibile
        }

        return $labels;
    }

    /**
     * Classi sostituite da una tabella live che vanno tolte anche dagli elenchi automatici dei figli (altrimenti
     * ogni contenuto compare due volte): solo i procedimenti (art.35) e le varianti urbanistiche (art.39). Per
     * le altre classi sostituite l'elenco continua a funzionare come prima.
     *
     * @return string[]
     */
    protected function getLiveRenderingListedClasses()
    {
        return array_values(array_intersect(['administrative_procedure', 'urban_variant'], $this->getLiveRenderingReplacedClasses()));
    }

    /**
     * @return string[] identifier di classe gia' coperti da un blocco di
     *         rendering live attivo su questa pagina - usato da
     *         getTableFieldsParameters() per non mostrare la stessa classe
     *         due volte (tabella dichiarativa E blocco live).
     */
    protected function getLiveRenderingReplacedClasses()
    {
        if (!$this->container->hasContentObject()) {
            return [];
        }

        $schemas = \SchemaPubblicazioneLookup::schemasForObject($this->container->getContentObject());
        $replaced = [];
        foreach ($schemas as $schema) {
            if (\OpenPABootstrapItalia\Anac\LiveRenderingRegistry::hasProvider($schema)
                && isset(\OpenPABootstrapItalia\Anac\LiveRenderingRegistry::REPLACES_CLASS_IDENTIFIER[$schema])
            ) {
                $replaced[] = \OpenPABootstrapItalia\Anac\LiveRenderingRegistry::REPLACES_CLASS_IDENTIFIER[$schema];
            }
        }

        return array_unique($replaced);
    }

    /**
     * Data "Ultimo aggiornamento" della pagina (timestamp, 0 = non mostrare):
     * la piu' recente tra la pagina stessa, i suoi contenuti (figli, vedi
     * getChildrenModified()), le tabelle live attive e gli export ANAC gia'
     * pubblicati. Non e' salvata: si calcola a ogni generazione della pagina,
     * quindi segue la cache HTML della pagina.
     *
     * @see TrasparenzaLastUpdate
     */
    protected function getLastUpdate()
    {
        if (!$this->isPaginaTrasparenza() || !$this->container->hasContentObject()) {
            return 0;
        }

        $object = $this->container->getContentObject();
        $objectModified = (int)$object->attribute('modified');

        // Un errore nel calcolo (Solr, tracking corrotto, ...) non deve rompere la pagina
        // pubblica: si ricade sulla data di modifica della pagina.
        try {
            $schemas = \SchemaPubblicazioneLookup::schemasForObject($object);

            $liveModified = [$this->getTableFieldsModified()];
            $exportModified = [];
            foreach ($schemas as $schema) {
                if (\OpenPABootstrapItalia\Anac\LiveRenderingRegistry::hasProvider($schema)) {
                    $liveModified[] = \OpenPABootstrapItalia\Anac\LiveRenderingRegistry::lastModifiedFor($schema);
                }

                if (!\OpenPABootstrapItalia\Anac\DatasetVisibility::isSchemaSourcePublic($schema)) {
                    continue;
                }
                $tracking = (new \OpenPABootstrapItalia\Anac\ExportPublisher($schema))->getTracking();
                if (is_array($tracking)) {
                    $exportModified[] = \TrasparenzaLastUpdate::exportTimestamp(
                        isset($tracking['dataUltimaModifica']) ? $tracking['dataUltimaModifica'] : null,
                        isset($tracking['oraUltimaModifica']) ? $tracking['oraUltimaModifica'] : null,
                        time()
                    );
                }
            }

            return \TrasparenzaLastUpdate::resolve(
                $objectModified,
                $this->getChildrenModified(),
                $liveModified,
                $exportModified
            );
        } catch (\Throwable $e) {
            eZDebug::writeError($e->getMessage(), __METHOD__);

            return $objectModified;
        }
    }

    /**
     * Data di ultima modifica dei contenuti delle tabelle dichiarative della pagina (campo `fields`).
     * Queste tabelle interrogano Solr con la classe e il ramo dichiarati (spesso tutto il sito,
     * `parent:1`), quindi i loro contenuti non sono figli della pagina e `modified_subnode` non li
     * vede. Si usa la stessa query della tabella; le tabelle sostituite dal rendering live e quelle
     * riservate agli utenti loggati non contano (le prime le copre lastModifiedFor(), le seconde
     * l'anonimo non le vede).
     *
     * @return int massimo tra le tabelle, 0 se la pagina non ne ha
     */
    private function getTableFieldsModified()
    {
        if (!$this->hasTableFields()) {
            return 0;
        }

        $latest = 0;
        foreach ($this->getTableFieldsParameters() as $table) {
            if (!is_array($table) || !empty($table['error']) || empty($table['query']) || !empty($table['replaced_by_live_rendering'])) {
                continue;
            }
            $latest = max($latest, \OpenPABootstrapItalia\Anac\LiveRenderingRegistry::lastModifiedForQuery($table['query']));
        }

        return $latest;
    }

    /**
     * Data di modifica dei contenuti della pagina, con la regola delle
     * sottopagine: le pagine di trasparenza sono indipendenti, una modifica in
     * una sottopagina non sposta la data del padre.
     *
     * - pagina foglia (nessun figlio diretto pagina_trasparenza): modified_subnode
     *   del nodo principale, che eZ aggiorna su ogni pubblicazione,
     *   cancellazione, spostamento e (non)visibilita' sotto di lei (una lettura
     *   per chiave primaria, costo indipendente dal numero di figli);
     * - pagina con sottopagine: se la sezione e' stata toccata dopo l'ultima sottopagina,
     *   il suo `modified_subnode` (copre anche cancellazioni, nascondimenti, spostamenti);
     *   altrimenti il massimo di `modified` dei figli diretti che non sono pagine di
     *   trasparenza, 0 se non ce ne sono (non vede i nipoti, e dopo un evento di una
     *   sottopagina non vede piu' le cancellazioni avvenute prima: limiti dichiarati).
     *
     * Si usa il nodo principale e non il nodo corrente: sulle pagine presenti in
     * piu' posizioni la data deve essere la stessa.
     */
    protected function getChildrenModified()
    {
        if (!$this->container->hasContentObject()) {
            return 0;
        }
        $node = $this->container->getContentObject()->mainNode();
        if (!$node instanceof eZContentObjectTreeNode) {
            return 0;
        }

        $db = eZDB::instance();
        $nodeId = (int)$node->attribute('node_id');
        $pageClass = $db->escapeString(self::PAGINA_TRASPARENZA_CLASS);
        $childrenJoin = 'FROM ezcontentobject_tree t'
            . ' JOIN ezcontentobject o ON o.id = t.contentobject_id'
            . ' JOIN ezcontentclass c ON c.id = o.contentclass_id AND c.version = 0'
            . ' WHERE t.parent_node_id = ' . $nodeId;

        $hasSubpages = $db->arrayQuery(
            'SELECT t.node_id ' . $childrenJoin . " AND c.identifier = '" . $pageClass . "'",
            ['limit' => 1]
        );
        if (empty($hasSubpages)) {
            return (int)$node->attribute('modified_subnode');
        }

        // Cancellazione, nascondimento e spostamento di un figlio diretto non cambiano `modified` di
        // nessun oggetto, ma muovono `modified_subnode` della sezione. Se la sezione e' stata toccata
        // dopo l'ultima sottopagina (modified_subnode piu' grande di tutte le sue sottopagine), l'ultimo
        // evento non viene da una sottopagina: si usa il suo valore. Con valori uguali l'ultimo evento
        // e' di una sottopagina (eZ scrive lo stesso istante su tutto il percorso) e vale il massimo.
        $sub = $db->arrayQuery(
            'SELECT MAX(t.modified_subnode) AS latest ' . $childrenJoin . " AND c.identifier = '" . $pageClass . "'"
        );
        $sectionModified = (int)$node->attribute('modified_subnode');
        if ($sectionModified > (isset($sub[0]['latest']) ? (int)$sub[0]['latest'] : 0)) {
            return $sectionModified;
        }

        $rows = $db->arrayQuery(
            'SELECT MAX(o.modified) AS latest ' . $childrenJoin . " AND c.identifier <> '" . $pageClass . "'"
        );

        return isset($rows[0]['latest']) ? (int)$rows[0]['latest'] : 0;
    }

    protected function hasAnacExports()
    {
        return count($this->getAnacExports()) > 0;
    }

    private function getNode()
    {
        if (OpenPAINI::variable('Trasparenza', 'ForceMainNode', 'disabled') === 'enabled'){
            return $this->container->getContentMainNode();
        }
        return $this->container->getContentNode();
    }

    protected function isUseCustomTemplate(): bool
    {
        if (OpenPAINI::variable('Trasparenza', 'UseCustomTemplate', 'disabled') === 'enabled'
            && $this->container->hasContentObject()) {

            $relatedContainer = eZContentObject::fetchByRemoteID('relazioni-trasparenza');
            if ($relatedContainer instanceof eZContentObject
                && strpos(
                    $this->getNode()->attribute('path_string'),
                    '/' . $relatedContainer->attribute('main_node_id')
                ) !== false
            ){
                return true;
            }

            $rootNode = $this->container->attribute('control_menu')->attribute('side_menu')->attribute('root_node');
            $isInTrasparenza = $rootNode instanceof eZContentObjectTreeNode
                && $rootNode->attribute('class_identifier') === 'trasparenza';

            $contentClass = $this->container->getContentObject()->contentClass();
            if ($contentClass instanceof eZContentClass) {
                $customTemplateClasses = array_merge(
                    ['folder', 'link', 'file'],
                    array_filter((array)OpenPAINI::variable('Trasparenza', 'CustomTemplateExtraClasses', []))
                );
                if (in_array($contentClass->attribute('identifier'), $customTemplateClasses, true)){
                    return $isInTrasparenza;
                }
                $groupList = $contentClass->fetchGroupList();
                foreach ($groupList as $group){
                    if ($group->attribute('group_name') === self::CLASS_GROUP_NAME){
                        return $isInTrasparenza;
                    }
                }
            }
        }

        return false;
    }

    protected function getCountFolderChildren()
    {
        if ($this->isPaginaTrasparenza()) {
            return $this->getNode()->subTreeCount(array(
                'ClassFilterType' => 'include',
                'ClassFilterArray' => array(self::FOLDER_CLASS),
                'Depth' => 1,
                'DepthOperator' => 'eq',
            ));
        }

        return false;
    }

    protected function isPaginaTrasparenza()
    {
        if ($this->container->hasContentNode()) {
            return $this->getNode()->attribute('class_identifier') == self::PAGINA_TRASPARENZA_CLASS;
        }

        return false;
    }

    protected function showAlert()
    {
        if ($this->isPaginaTrasparenza()) {
            return $this->getCountTrasparenzaChildren() == 0
                && $this->getCountChildren() == 0
                && !$this->hasNotaTrasparenza()
                && !$this->hasBlocks()
                && 'rappresentazione_grafica' !== $this->getRemoteIdMapItem($this->container->getContentObject()->attribute('remote_id'))
                && OpenPAINI::variable('Trasparenza', 'MostraAvvisoPaginaVuota', 'disabled') == 'enabled';
        }

        return false;
    }

    protected function getCountTrasparenzaChildren()
    {
        if ($this->isPaginaTrasparenza()) {
            return $this->getNode()->subTreeCount(array(
                'ClassFilterType' => 'include',
                'ClassFilterArray' => array(self::PAGINA_TRASPARENZA_CLASS),
                'Depth' => 1,
                'DepthOperator' => 'eq',
            ));
        }

        return false;
    }

    protected function getCountChildren()
    {
        if ($this->isPaginaTrasparenza()) {
            $suggestedClasses = $this->getSuggestedClasses();
            if (!empty($suggestedClasses)) {
                $parameters = array(
                    'ClassFilterType' => 'include',
                    'ClassFilterArray' => $suggestedClasses,
                    'Depth' => 1,
                    'DepthOperator' => 'eq',
                );
            } else {
                $parameters = array(
                    'ClassFilterType' => 'exclude',
                    'ClassFilterArray' => array(self::PAGINA_TRASPARENZA_CLASS, self::NOTA_TRASPARENZA_CLASS),
                    'Depth' => 1,
                    'DepthOperator' => 'eq',
                );
            }
            return $this->getNode()->subTreeCount($parameters);
        }

        return false;
    }

    protected function getSuggestedClasses()
    {
        $classes = array();
        if (isset($this->container->attributesHandlers[self::SUGGESTED_CLASSES_ATTRIBUTE])
            && $this->container->attributesHandlers[self::SUGGESTED_CLASSES_ATTRIBUTE]->attribute('contentobject_attribute')->attribute('has_content')) {
            $stringClasses = $this->container->attributesHandlers[self::SUGGESTED_CLASSES_ATTRIBUTE]->attribute('contentobject_attribute')->toString();
            $listClasses = explode(',', $stringClasses);
            foreach ($listClasses as $listClass) {
                $classes[] = trim($listClass);
            }
        }

        return array_unique($classes);
    }

    protected function hasNotaTrasparenza()
    {
        if ($this->isPaginaTrasparenza()) {
            return $this->getNode()->subTreeCount(array(
                    'ClassFilterType' => 'include',
                    'ClassFilterArray' => array(self::NOTA_TRASPARENZA_CLASS),
                    'Depth' => 1,
                    'DepthOperator' => 'eq',
                )) > 0;
        }

        return false;
    }

    protected function hasBlocks()
    {
        if ($this->isPaginaTrasparenza()) {
            return isset($this->container->attributesHandlers[self::BLOCKS_ATTRIBUTE])
                && $this->container->attributesHandlers[self::BLOCKS_ATTRIBUTE]->attribute('contentobject_attribute')->attribute('has_content');
        }

        return false;
    }

    protected function getRemoteIdMapItem($remoteId)
    {
        $remoteIdMap = $this->getRemoteIdMap();
        if (isset($remoteIdMap[$remoteId])) {
            return $remoteIdMap[$remoteId];
        }

        return false;
    }

    protected function getRemoteIdMap()
    {
        $remoteIdMap = array(
            '5a2189cac55adf79ddfee35336e796fa' => 'rappresentazione_grafica',
            'b5df51b035ee30375db371af76c3d9fb' => 'consulenti_e_collaboratori',
            'efc995388bebdd304f19eef17aab7e0d' => 'incarichi_amministrativi_di_vertice',
            '9eed77856255692eca75cdb849540c23' => 'dirigenti',
            'c46fafba5730589c0b34a5fada7f3d07' => 'tassi_di_assenza',
            'b7286a151f027977fa080f78817c895a' => 'incarichi_conferiti',
            '90b631e882ab0f966d03aababf3d9f15' => 'atti_di_concessione',
        );

        return array_merge(
            $remoteIdMap,
            OpenPAINI::variable('Trasparenza', 'RemoteIdMap', array())
        );
    }

    protected function getNotaTrasparenza()
    {
        if ($this->isPaginaTrasparenza()) {
            $children = $this->getNode()->subTree(array(
                'ClassFilterType' => 'include',
                'ClassFilterArray' => array(self::NOTA_TRASPARENZA_CLASS),
                'Depth' => 1,
                'DepthOperator' => 'eq',
                'Limit' => 1,
                'SortBy' => array('published', false),
            ));

            return isset($children[0]) ? $children[0] : false;
        }

        return false;
    }

    protected function getTrasparenzaChildrenFetchParameters()
    {
        if ($this->isPaginaTrasparenza()) {
            return array(
                'parent_node_id' => $this->getNode()->attribute('node_id'),
                'class_filter_type' => 'include',
                'class_filter_array' => array(self::PAGINA_TRASPARENZA_CLASS),
                'limit' => OpenPAINI::variable('GestioneFigli', 'limite_paginazione', '25'),
                'offset' => $this->getOffset(),
                'sort_by' => $this->getNode()->attribute('sort_array'),
            );
        }

        return false;
    }

    private function getOffset()
    {
        $uri = $GLOBALS['eZRequestedURI'];
        $userParameters = $uri instanceof eZURI ? $uri->userParameters() : array();

        return isset($userParameters['offset']) ? $userParameters['offset'] : 0;
    }

    protected function getFolderChildrenFetchParameters()
    {
        if ($this->isPaginaTrasparenza()) {
            return array(
                'parent_node_id' => $this->getNode()->attribute('node_id'),
                'class_filter_type' => 'include',
                'class_filter_array' => array(self::FOLDER_CLASS),
                'limit' => OpenPAINI::variable('GestioneFigli', 'limite_paginazione', '25'),
                'offset' => $this->getOffset(),
                'sort_by' => $this->getNode()->attribute('sort_array'),
            );
        }

        return false;
    }

    protected function getChildrenFetchParameters()
    {
        if ($this->isPaginaTrasparenza()) {
            $suggestedClasses = $this->getSuggestedClasses();
            if (!empty($suggestedClasses)) {
                $parameters = array(
                    'parent_node_id' => $this->getNode()->attribute('node_id'),
                    'class_filter_type' => 'include',
                    'class_filter_array' => $suggestedClasses,
                    'limit' => OpenPAINI::variable('GestioneFigli', 'limite_paginazione', '25'),
                    'offset' => $this->getOffset(),
                    'sort_by' => $this->getNode()->attribute('sort_array'),
                );
            } else {
                $parameters = array(
                    'parent_node_id' => $this->getNode()->attribute('node_id'),
                    'class_filter_type' => 'exclude',
                    'class_filter_array' => array_merge(
                        array(self::PAGINA_TRASPARENZA_CLASS, self::NOTA_TRASPARENZA_CLASS),
                        $this->getLiveRenderingListedClasses() // gia' mostrate dalla tabella live
                    ),
                    'limit' => OpenPAINI::variable('GestioneFigli', 'limite_paginazione', '25'),
                    'offset' => $this->getOffset(),
                    'sort_by' => $this->getNode()->attribute('sort_array'),
                );
            }

            return $parameters;
        }

        return false;
    }

    protected function getCountExtraChildren()
    {
        if (OpenPAINI::variable('Trasparenza', 'ShowExtraChildren', 'enabled') === 'disabled'
            && $this->hasTableFields()) {
            return false;
        }
        if ($this->isPaginaTrasparenza()) {
            $excludeClasses = $this->getExcludeClassesForExtraChildren();
            if (is_array($excludeClasses) && count($excludeClasses) > 0) {
                return $this->getNode()->subTreeCount(array(
                    'ClassFilterType' => 'exclude',
                    'ClassFilterArray' => $excludeClasses,
                    'Depth' => 1,
                    'DepthOperator' => 'eq',
                ));
            }
        }

        return false;
    }

    protected function getExcludeClassesForExtraChildren()
    {
        if ($this->isPaginaTrasparenza()) {

            $baseClasses = array(self::PAGINA_TRASPARENZA_CLASS, self::NOTA_TRASPARENZA_CLASS);

            $excludeClasses = array();
            if ($this->hasBlocks()) {
                /** @var eZContentObjectAttribute $blockAttributeContent */
                $blockAttributeContent = $this->getBlocksAttribute()->content();
                /** @var eZPageZone $zone */
                foreach ($blockAttributeContent->attribute('zones') as $zone) {
                    /** @var eZPageBlock $block */
                    foreach ($zone->attribute('blocks') as $block) {
                        $customAttributes = $block->attribute('custom_attributes');
                        if (isset($customAttributes['class'])) {
                            $excludeClasses[] = $customAttributes['class'];
                        }
                    }
                }
            }

            if ($this->hasTableFields()) {
                $tableFieldsParameters = $this->getTableFieldsParameters();
                foreach ($tableFieldsParameters as $tableFieldsParameter) {
                    if (isset($tableFieldsParameter['class_identifier'])) {
                        $excludeClasses[] = $tableFieldsParameter['class_identifier'];
                    }
                }
            }

            // I procedimenti (art.35) si elencano nella tabella live (con il link alla loro pagina): senza questa
            // esclusione compaiono due volte, anche nell'elenco automatico "altri contenuti". Solo questa classe (non tutte quelle sostituite da un blocco live: per le
            // altre l'elenco continua a funzionare come prima). Con il rendering live spento l'elenco
            // resta l'unico modo di vederli.
            // Stesso per le varianti urbanistiche (art.39).
            $excludeClasses = array_merge($excludeClasses, $this->getLiveRenderingListedClasses());

            $excludeClasses = array_merge($baseClasses, $excludeClasses, $this->getSuggestedClasses());

            return array_unique($excludeClasses);
        }

        return false;
    }

    protected function getBlocksAttribute()
    {
        if ($this->isPaginaTrasparenza() && $this->hasBlocks()) {
            return $this->container->attributesHandlers[self::BLOCKS_ATTRIBUTE]->attribute('contentobject_attribute');
        }

        return false;
    }

    protected function hasTableFields()
    {
        if ($this->isPaginaTrasparenza()) {
            return isset($this->container->attributesHandlers[self::TABLE_FIELDS_ATTRIBUTE])
                && $this->container->attributesHandlers[self::TABLE_FIELDS_ATTRIBUTE]->attribute('contentobject_attribute')->attribute('has_content');
        }

        return false;
    }

    /** @var array|null memoizzazione di getTableFieldsParameters(): contiene ricerche a faccette, la usano anche last_update */
    private $tableFieldsParametersCache = null;

    protected function getTableFieldsParameters()
    {
        if ($this->tableFieldsParametersCache === null) {
            $this->tableFieldsParametersCache = $this->buildTableFieldsParameters();
        }

        return $this->tableFieldsParametersCache;
    }

    private function buildTableFieldsParameters()
    {
        if ($this->hasTableFields()) {
            $string = $this->getTableFieldsAttribute()->toString();
            $parameters = explode('&', $string);

            $replacedClasses = $this->getLiveRenderingReplacedClasses();

            $data = array();
            foreach ($parameters as $parameter) {
                $table = $this->getTableFieldsParameter($parameter);
                if (empty($table)) {
                    continue;
                }
                // Non mostrare la tabella dichiarativa per una classe già
                // coperta da un blocco di rendering live attivo su questa
                // pagina (vedi getLiveRenderingBlocks()) - eviterebbe di
                // duplicare lo stesso dato due volte in pagina. Il campo
                // `fields` resta comunque invariato nel content model, serve
                // solo da fallback se il rendering live viene disattivato.
                // La riga resta comunque in $data (non un `continue`): un
                // redattore che guarda "Regole rappresentazione impostate"
                // deve vedere perché quella regola non produce nulla in
                // pagina, non vederla sparire senza spiegazione.
                $table['replaced_by_live_rendering'] = isset($table['class_identifier'])
                    && in_array($table['class_identifier'], $replacedClasses, true);
                $data[] = $table;
            }

            return $data;
        }

        return array(
            array(
                'error' => "Configurazioni di visualizzazione non trovate",
            ),
        );
    }

    /**
     * @return bool true se almeno una riga del campo `fields` di questa
     *         pagina e' sostituita da un blocco di rendering live - usato dal
     *         template per mostrare l'avviso "le regole di rappresentazione
     *         vengono ignorate" UNA sola volta, invece che ripeterlo per ogni
     *         riga sostituita (vedi getTableFieldsParameters()).
     */
    protected function hasTableFieldsReplacedByLiveRendering()
    {
        foreach ($this->getTableFieldsParameters() as $table) {
            if (!empty($table['replaced_by_live_rendering'])) {
                return true;
            }
        }

        return false;
    }

    protected function getTableFieldsAttribute()
    {
        if ($this->isPaginaTrasparenza() && $this->hasTableFields()) {
            return $this->container->attributesHandlers[self::TABLE_FIELDS_ATTRIBUTE]->attribute('contentobject_attribute');
        }

        return false;
    }

    /*
     * [group_by:<identifier>|]<class>|<identifier>[,<identifier>]|<depth[&...]>
     */

    protected function getTableFieldsParameter($string)
    {
        return self::parseTableFieldsParameter($string, $this->getNode());
    }

    public static function parseTableFieldsParameter($string, eZContentObjectTreeNode $containerNode = null)
    {
        $availableFieldsWithCallback = [
            'parent' => function ($parameter) {
                $asInt = (int)$parameter;
                return $asInt > 0 ? $asInt : null;
            },
            'filters' => null,
            'group_by' => null,
            'order_by' => function ($parameter) {
                return explode(',', $parameter);
            },
            'title' => null,
            'description' => null,
            'require_user' => function ($parameter) {
                return $parameter == 1 || $parameter == 'true' || $parameter == '1';
            },
        ];

        $fieldsPartParser = function ($fieldPart, ?callable $callback = null) {
            $parameters = explode(':', $fieldPart);
            $parameter = $parameters[1] ?? null;
            if ($parameter && is_callable($callback)){
                return $callback($parameter);
            }
            return $parameter;
        };

        $fieldsParts = explode('|', $string);
        $data = [];
        foreach ($fieldsParts as $index => $fieldPart) {
            foreach ($availableFieldsWithCallback as $availableField => $callable) {
                if (strpos($fieldPart, $availableField . ':') === 0) {
                    $data[$availableField] = $fieldsPartParser($fieldPart, $callable);
                    unset($fieldsParts[$index]);
                }
            }
        }
        $requireUser = $data['require_user'];
        if ($requireUser && eZUser::currentUser()->isAnonymous()){
            return false;
        }
        $parentNodeId = $data['parent'] ?? null;
        $filters = $data['filters'] ?? null;
        $facetField = $data['group_by'] ?? null;
        $orderFields = $data['order_by'] ?? null;
        $title = $data['title'] ?? null;
        $description = $data['description'] ?? null;
        $classIdentifier = array_shift($fieldsParts);
        $identifiers = explode(',', array_shift($fieldsParts));
        $depth = array_shift($fieldsParts);
        $facets = array();

        try {
            $classRepository = new ClassRepository();
            $class = (array)$classRepository->load($classIdentifier);

            $locale = eZINI::instance()->variable('RegionalSettings', 'Locale');
            $classFields = array();
            foreach ($identifiers as $index => $identifier) {
                $customTitle = null;
                if (strpos($identifier, '#') !== false) {
                    $identifierAndCustomTitle = explode('#', $identifier);
                    $identifier = $identifierAndCustomTitle[0];
                    $customTitle = $identifierAndCustomTitle[1];
                }
                $identifierParts = explode('.', $identifier);
                $showLink = false;
                if (strpos($identifierParts[0], '*') !== false) {
                    $showLink = true;
                    $identifierParts[0] = str_replace('*', '', $identifierParts[0]);
                }
                foreach ($class['fields'] as $field) {
                    if ($field['identifier'] == $identifierParts[0]) {
                        $fieldTitle = $field['name'][$locale];
                        if ($field['dataType'] == 'ezmatrix' && isset($identifierParts[1])) {
                            $field['matrix_column'] = $identifierParts[1];
                            foreach ($field['template'][0][0] as $columnIdentifier => $columnName) {
                                if ($columnIdentifier === $field['matrix_column']){
                                    $fieldTitle = $fieldTitle . ' ' . str_replace('string (', '(', $columnName);
                                }
                            }
                        }
                        $field['column'] = json_encode([
                            'data' => "data.{$locale}.{$field['identifier']}",
                            'name' => $field['identifier'],
                            'title' => $customTitle ?? $fieldTitle,
                            'searchable' => $field['isSearchable'] && $field['dataType'] !== eZMatrixType::DATA_TYPE_STRING,
                            'orderable' => $field['isSearchable'] && $field['dataType'] !== eZMatrixType::DATA_TYPE_STRING,
                        ]);
                        $field['showLink'] = $index === 0 || $showLink;
                        $field['inputValue'] = $identifier;
                        $classFields[] = $field;
                    }
                }
            }

            // To indicate sorting direction, fields may be prefixed with + (ascending) or - (descending),
            $orders = array();
            if (is_array($orderFields)) {
                foreach ($orderFields as $orderField) {
                    $sort = substr($orderField, 0, 1);
                    $field = substr($orderField, 1);
                    foreach ($classFields as $index => $classField) {
                        if ($classField['identifier'] == $field) {
                            $direction = $sort == '+' ? 'asc' : 'desc';
                            $orders[] = [$index, $direction];
                        }
                    }
                }
            }
            if (empty($orders)) {
                $orders = [[0, 'asc']]; //default
            }

            $node = null;
            if ($parentNodeId) {
                $node = eZContentObjectTreeNode::fetch((int)$parentNodeId);
            }
            if (!$node instanceof eZContentObjectTreeNode) {
                $node = $containerNode;
            }

            $nodeId = $node instanceof eZContentObjectTreeNode ? $node->attribute('node_id') : 1;

            $depthQueryPart = '';
            if (is_numeric($depth) && $node instanceof eZContentObjectTreeNode) {
                $nodeDepth = (int)$node->attribute('depth');
                $queryDepth = $nodeDepth + $depth;
                $depthQueryPart = "raw[meta_depth_si] range [{$nodeDepth},{$queryDepth}] and ";
            }

            $query = "{$depthQueryPart} classes [{$classIdentifier}] subtree [{$nodeId}]";
            if ($filters) {
                $query .= ' and ' . $filters;
            }

            //eZDebug::writeDebug($query, __METHOD__);

            $facetQuery = null;
            if ($facetField) {
                $contentSearch = new ContentSearch();
                $contentSearch->setEnvironment(new DefaultEnvironmentSettings());
                $facetQuery = $query . " limit 1 facets [{$facetField}|alpha|100]";
                $facetSearch = $contentSearch->search($facetQuery);
                $facets = array();
                if (isset($facetSearch->facets[0]['data'])) {
                    foreach ($facetSearch->facets[0]['data'] as $key => $value) {
                        $facetKey = $key;
                        if (strpos($facetField, 'year____dt') !== false) {
                            $facetKey = str_replace('-01-01T00:00:00Z', '', $key);
                        }
                        $facets[] = $facetKey;
                    }
                    if (strpos($facetField, 'dt') !== false || $facetField == 'anno') {
                        $facets = array_reverse($facets);
                    }
                }
            }
            $result = array(
                'raw' => $string,
                'query' => $query,
                'facet_query' => $facetQuery,
                'class_fields' => $classFields,
                'order' => json_encode($orders),
                'group_by' => $facetField,
                'class_identifier' => $classIdentifier,
                'facets' => $facets,
                'parent_node_id' => $nodeId,
                'title' => $title,
                'description' => $description
            );

            $result['query'] = OCOpenDataQueries::getInstance()->optimize($result['query'], ['include_tag_synonym' => true]);
            //eZDebug::writeDebug($result, __METHOD__);

            return $result;


        } catch (Throwable $e) {
            $class = null;
            $error = $e->getMessage();

            return array(
                'error' => $error,
                'string' => $string,
            );
        }
    }

    // [parent:$nodeId|][filters:$queryFilters|][group_by:$identifier|][order_by:+$attribute|]$class|$attribute[,$attribute,...]|$depth

    protected function getExtraChildrenFetchParameters()
    {
        if ($this->isPaginaTrasparenza()) {
            $excludeClasses = $this->getExcludeClassesForExtraChildren();
            if (is_array($excludeClasses) && count($excludeClasses) > 0) {
                return array(
                    'parent_node_id' => $this->getNode()->attribute('node_id'),
                    'class_filter_type' => 'exclude',
                    'class_filter_array' => $excludeClasses,
                    'limit' => OpenPAINI::variable('GestioneFigli', 'limite_paginazione', '25'),
                    'offset' => $this->getOffset(),
                    'sort_by' => $this->getNode()->attribute('sort_array'),
                );
            }
        }

        return false;
    }

}
