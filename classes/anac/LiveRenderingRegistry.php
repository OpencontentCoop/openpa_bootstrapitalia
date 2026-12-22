<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Mappa schema ANAC -> fornitore di rendering live, per permettere a
 * QUALUNQUE pagina di trasparenza di mostrare dati live (invece del
 * meccanismo dichiarativo fields/datatable) quando dichiara uno schema qui
 * registrato - nessun nuovo interruttore sul content model: l'attivazione
 * dipende solo da schema_pubblicazione, gia' esistente (stesso principio di
 * SchemaPubblicazioneLookup, "un solo punto decide").
 *
 * Uno schema assente da questo registro significa semplicemente "nessun
 * fornitore di rendering live pronto per questo schema" - la pagina
 * continua a usare il meccanismo fields/datatable esistente, automaticamente,
 * senza bisogno di escluderlo esplicitamente da nessuna parte. Esempi di
 * schemi NON qui (e perche' non sono adattabili allo stesso modo): art.4-bis
 * e art.31-cc leggono da un oggetto `dataset` (righe inserite direttamente
 * in tabella, non un fetch Solr), non da una query sulla pagina.
 */
class LiveRenderingRegistry
{
    /**
     * schema ANAC => [classe fornitore, nome del metodo che restituisce il
     * JSON di righe gia' pronto per l'incorporamento sicuro in pagina].
     */
    /**
     * Schemi la cui tabella live e' servita a pagine dal server (DataTables
     * serverSide, vedi PageProvvedimentiProvider::getTablePageJson() e la view
     * anac_export/live_rows) invece di incorporare tutte le righe nella
     * pagina: con migliaia di atti la tabella incorporata esaurirebbe memoria
     * e tempo. schema => gruppo del serializer.
     */
    const SERVER_SIDE_GROUPS = [
        'art.23-org' => 'organi',
        'art.23-altra-tipologia' => 'dirigenti',
    ];

    public static function isServerSide($schemaIdentifier)
    {
        return isset(self::SERVER_SIDE_GROUPS[$schemaIdentifier]);
    }

    const PROVIDERS = [
        'art.13-op' => [PageArticolazioneUfficiProvider::class, 'getOrganiPoliticiRowsJson'],
        'art.13-oa' => [PageArticolazioneUfficiProvider::class, 'getOrganiAmministrativiRowsJson'],
        'art.13-rif' => [PageRiferimentiContattiProvider::class, 'getRiferimentiContattiRowsJson'],
        'art.31-oiv' => [PageArt31DocumentiProvider::class, 'getOivRowsJson'],
        'art.31-or' => [PageArt31DocumentiProvider::class, 'getOrganiDiRevisioneRowsJson'],
        'art.23-org' => [PageProvvedimentiProvider::class, 'getOrganiRowsJson'],
        'art.23-altra-tipologia' => [PageProvvedimentiProvider::class, 'getDirigentiRowsJson'],
        'art.35-proc' => [PageProcedimentiProvider::class, 'getProcedimentiRowsJson'],
        'art.39-varianti' => [PageVariantiProvider::class, 'getRowsJson'],
        'art.12-cod' => [PageArt12DocumentiProvider::class, 'getCodiceRowsJson'],
        'art.12-prog' => [PageArt12DocumentiProvider::class, 'getProgrammazioneRowsJson'],
    ];

    /**
     * schema ANAC => identifier della classe eZ che il suo rendering live
     * sostituisce nella tabella dichiarativa `fields` esistente - usato per
     * non mostrare due volte lo stesso dato (tabella dichiarativa E blocco
     * live una sotto l'altra) quando uno schema qui registrato e' attivo su
     * una pagina. Non e' detto che coincida 1:1 con PROVIDERS: potrebbe
     * esistere uno schema con fornitore live ma nessuna tabella dichiarativa
     * da sostituire (nessuna voce necessaria in quel caso).
     */
    const REPLACES_CLASS_IDENTIFIER = [
        'art.13-op' => 'organization',
        'art.13-oa' => 'organization',
        'art.13-rif' => 'online_contact_point',
        'art.31-oiv' => 'document',
        'art.31-or' => 'document',
        'art.23-org' => 'document',
        'art.23-altra-tipologia' => 'document',
        'art.35-proc' => 'administrative_procedure',
        'art.39-varianti' => 'urban_variant',
        'art.12-cod' => 'document',
        'art.12-prog' => 'document',
    ];

    /**
     * Interruttore esplicito (openpa.ini, [Trasparenza] EnableAnacLiveRendering,
     * default disabled): finche' non e' enabled su un tenant, nessuna pagina
     * passa al rendering live, a prescindere da quali schemi dichiara - un
     * solo punto controlla il flag, non serve ripeterlo in ogni chiamante
     * (getLiveRenderingBlocks()/getLiveRenderingReplacedClasses() in
     * content_trasparenza.php passano gia' tutte da qui). Con il flag
     * disabled il comportamento e' lo stesso di "nessun provider registrato
     * per questo schema": la pagina resta sul meccanismo fields/datatable
     * esistente, automaticamente (vedi docblock di classe).
     */
    public static function hasProvider($schemaIdentifier)
    {
        if (\OpenPAINI::variable('Trasparenza', 'EnableAnacLiveRendering', 'disabled') !== 'enabled') {
            return false;
        }

        return isset(self::PROVIDERS[$schemaIdentifier]);
    }

    /**
     * @return string|null JSON di righe pronto per DataTables, o null se lo
     *         schema non ha un fornitore registrato
     */
    public static function render($schemaIdentifier)
    {
        if (!self::hasProvider($schemaIdentifier)) {
            return null;
        }

        [$providerClass, $method] = self::PROVIDERS[$schemaIdentifier];
        $provider = new $providerClass();

        return $provider->$method();
    }

    /**
     * Classi eZ mostrate dalle tabelle live che non filtrano per tag (stessa
     * idea di REPLACES_CLASS_IDENTIFIER, ma per la data di ultima modifica):
     * uno schema qui elencato si muove per qualunque oggetto di queste classi.
     * Per eccesso, mai per difetto: le tabelle di art.13 mostrano anche i
     * responsabili (ruoli e persone), quindi anche quelle classi contano.
     */
    const LAST_MODIFIED_CLASSES = [
        'art.13-op' => ['organization', 'online_contact_point', 'time_indexed_role', 'public_person'],
        'art.13-oa' => ['organization', 'online_contact_point', 'time_indexed_role', 'public_person'],
        'art.13-rif' => ['organization', 'online_contact_point'],
        'art.35-proc' => ['administrative_procedure'],
        'art.39-varianti' => ['urban_variant', 'urban_proposal'],
    ];

    /**
     * Query Solr (senza ordinamento) con gli stessi filtri della tabella live
     * dello schema: classe e, per i documenti, tag. I filtri dei documenti
     * vengono dai serializer che alimentano la tabella (nessuna copia a mano).
     *
     * @return string|null null se lo schema non ha una tabella live, o se i suoi
     *         tag non esistono su questo sito
     */
    public static function lastModifiedQuery($schemaIdentifier)
    {
        if (isset(self::LAST_MODIFIED_CLASSES[$schemaIdentifier])) {
            return 'classes [' . implode(',', self::LAST_MODIFIED_CLASSES[$schemaIdentifier]) . ']';
        }

        switch ($schemaIdentifier) {
            case 'art.23-org':
                return (new Serializer\Art23Serializer())->lastModifiedQuery('organi');
            case 'art.23-altra-tipologia':
                return (new Serializer\Art23Serializer())->lastModifiedQuery('dirigenti');
            case 'art.31-oiv':
                return (new Serializer\Art31Serializer())->lastModifiedQuery(Serializer\Art31Serializer::OIV_KEYS);
            case 'art.31-or':
                return (new Serializer\Art31Serializer())->lastModifiedQuery(Serializer\Art31Serializer::OR_KEYS);
            case 'art.12-cod':
                return Serializer\Art12DocumentiSerializer::tagsQuery([Serializer\Art12DocumentiSerializer::codiceTagRemoteId()]);
            case 'art.12-prog':
                return Serializer\Art12DocumentiSerializer::tagsQuery(Serializer\Art12DocumentiSerializer::TAG_PROGRAMMAZIONE);
        }

        return null;
    }

    /**
     * Data di ultima modifica (timestamp) dei contenuti mostrati dalla tabella
     * live dello schema: una query Solr, `limit 1`, ordinata per modifica
     * decrescente. 0 se lo schema non ha una tabella live attiva, se non ci sono
     * contenuti o se Solr non risponde: un errore qui non deve rompere la pagina,
     * si registra e si prosegue (la data resta quella delle altre fonti).
     *
     * Limite noto: e' un massimo, non un valore salvato. Cancellando l'ultimo
     * oggetto inserito la data scende alla modifica precedente.
     *
     * @param callable|null $reader function(string $query, int $limit, int $offset, array $params): array{objects: \eZContentObject[]};
     *        di default SolrQueryReader::fetchPage (parametro per i test del caso "Solr non risponde")
     * @return int
     */
    public static function lastModifiedFor($schemaIdentifier, callable $reader = null)
    {
        if (!self::hasProvider($schemaIdentifier)) {
            return 0;
        }

        try {
            $query = self::lastModifiedQuery($schemaIdentifier);
        } catch (\Throwable $e) {
            \eZDebug::writeError($schemaIdentifier . ': ' . $e->getMessage(), __METHOD__);

            return 0;
        }

        return $query === null ? 0 : self::lastModifiedForQuery($query, $reader);
    }

    /**
     * Data di ultima modifica (timestamp) del primo contenuto, per modifica
     * decrescente, che una query Solr trova. Parametri di ricerca uguali per tutti:
     * senza policy dell'utente e ignorando la visibilita' dei nodi, perche' la data
     * finisce in una pagina in cache servita a tutti (anonimi compresi) e le tabelle
     * leggono con permessi propri. Puo' sbagliare solo per eccesso (un contenuto
     * non pubblico sposta la data), mai per difetto.
     *
     * Serve sia alle tabelle live sia alle tabelle dichiarative (campo `fields`).
     *
     * @param string $query query del linguaggio ocopendata, senza `sort` ne' `limit`
     * @param callable|null $reader vedi lastModifiedFor()
     * @return int 0 se non trova nulla o se Solr non risponde (si registra e si prosegue)
     */
    public static function lastModifiedForQuery($query, callable $reader = null)
    {
        try {
            $reader = $reader ?: [SolrQueryReader::class, 'fetchPage'];
            // Piu' di un risultato: se il primo non si carica (documento orfano
            // nell'indice) si usa il successivo.
            $result = $reader(
                $query . ' sort [modified=>desc]',
                3,
                0,
                ['Limitation' => ['accessWord' => 'yes'], 'IgnoreVisibility' => true]
            );
            foreach ((array)(isset($result['objects']) ? $result['objects'] : []) as $object) {
                if ($object instanceof \eZContentObject) {
                    return (int)$object->attribute('modified');
                }
            }

            return 0;
        } catch (\Throwable $e) {
            \eZDebug::writeError($query . ': ' . $e->getMessage(), __METHOD__);

            return 0;
        }
    }

    /**
     * Schemi con tabella live che leggono una classe (non `document`: quei contenuti si
     * distinguono per tag, vedi schemasForDocumentTags()). Stessa fonte della data
     * "Ultimo aggiornamento" (LAST_MODIFIED_CLASSES): le due non possono divergere.
     *
     * @param string $classIdentifier
     * @return string[]
     */
    public static function schemasForClass($classIdentifier)
    {
        $schemas = [];
        foreach (self::LAST_MODIFIED_CLASSES as $schema => $classes) {
            if (in_array($classIdentifier, $classes, true)) {
                $schemas[] = $schema;
            }
        }

        return $schemas;
    }

    /**
     * @return string[] classi lette da almeno una tabella live (escluso `document`)
     */
    public static function trackedClasses()
    {
        return array_values(array_unique(array_merge(...array_values(self::LAST_MODIFIED_CLASSES))));
    }

    /**
     * remote_id dei tag `document_type` che una tabella live di documenti legge, per schema.
     * Per art.23 sono compresi i sinonimi: un documento taggato col sinonimo ha il remote_id del sinonimo.
     *
     * @param string $schemaIdentifier
     * @return string[] vuoto se lo schema non legge documenti per tag
     */
    public static function tagRemoteIdsForSchema($schemaIdentifier)
    {
        switch ($schemaIdentifier) {
            case 'art.12-cod':
                return array_values(array_filter([trim((string)Serializer\Art12DocumentiSerializer::codiceTagRemoteId())]));
            case 'art.12-prog':
                return Serializer\Art12DocumentiSerializer::TAG_PROGRAMMAZIONE;
            case 'art.31-oiv':
            case 'art.31-or':
                $keys = $schemaIdentifier === 'art.31-oiv' ? Serializer\Art31Serializer::OIV_KEYS : Serializer\Art31Serializer::OR_KEYS;
                $remoteIds = [];
                foreach (Serializer\Art31Serializer::TAG_REMOTE_ID_TO_KEY as $remoteId => $key) {
                    if (in_array($key, $keys, true)) {
                        $remoteIds[] = $remoteId;
                    }
                }

                return $remoteIds;
            case 'art.23-org':
                return self::art23TagRemoteIds('organi');
            case 'art.23-altra-tipologia':
                return self::art23TagRemoteIds('dirigenti');
        }

        return [];
    }

    /** @var array gruppo art.23 => remote_id (sinonimi compresi), calcolato una volta per processo */
    private static $art23TagCache = [];

    private static function art23TagRemoteIds($group)
    {
        if (!isset(self::$art23TagCache[$group])) {
            $remoteIds = [];
            foreach (Serializer\Art23Serializer::REMOTE_ID_TO_INFO as $remoteId => $info) {
                if ($info['group'] !== $group) {
                    continue;
                }
                $remoteIds[] = $remoteId;
                $tag = \eZTagsObject::fetchByRemoteID($remoteId);
                if ($tag instanceof \eZTagsObject) {
                    foreach ($tag->getSynonyms() as $synonym) {
                        if ($synonym instanceof \eZTagsObject) {
                            $remoteIds[] = $synonym->attribute('remote_id');
                        }
                    }
                }
            }
            self::$art23TagCache[$group] = $remoteIds;
        }

        return self::$art23TagCache[$group];
    }

    /**
     * @param string[] $tagRemoteIds remote_id dei tag `document_type` di un documento
     * @return string[] schemi con tabella live che leggono almeno uno di quei tag
     */
    public static function schemasForDocumentTags(array $tagRemoteIds)
    {
        $schemas = [];
        foreach (array_keys(self::PROVIDERS) as $schema) {
            if (count(array_intersect($tagRemoteIds, self::tagRemoteIdsForSchema($schema))) > 0) {
                $schemas[] = $schema;
            }
        }

        return $schemas;
    }

    /**
     * @return string[] unione dei tag letti da tutte le tabelle live di documenti
     */
    public static function allDocumentTagRemoteIds()
    {
        $remoteIds = [];
        foreach (array_keys(self::PROVIDERS) as $schema) {
            $remoteIds = array_merge($remoteIds, self::tagRemoteIdsForSchema($schema));
        }

        return array_values(array_unique($remoteIds));
    }

    /**
     * Invalida la cache HTTP delle sole pagine che mostrano uno degli schemi indicati
     * (e che hanno un fornitore live registrato). Chiamato dal plugin di indicizzazione
     * con gli schemi toccati dal contenuto appena pubblicato.
     *
     * @param string[] $schemas
     * @param array|null $bindings risultato gia' calcolato di SchemaPubblicazioneLookup::fetchAllBindings()
     */
    public static function clearCachesForSchemas(array $schemas, array $bindings = null)
    {
        if (empty($schemas)) {
            return;
        }
        $bindings = $bindings !== null ? $bindings : \SchemaPubblicazioneLookup::fetchAllBindings();

        $done = [];
        foreach (array_unique($schemas) as $schema) {
            if (!isset(self::PROVIDERS[$schema]) || !isset($bindings[$schema])) {
                continue;
            }
            $objectId = $bindings[$schema]->attribute('id');
            if (isset($done[$objectId])) {
                continue; // piu' schemi sulla stessa pagina: una sola invalidazione
            }
            $done[$objectId] = true;
            \eZContentCacheManager::clearContentCacheIfNeeded($objectId);
        }
    }

    /**
     * Invalida la cache HTTP di ogni pagina_trasparenza con un fornitore live registrato:
     * rete di sicurezza incondizionata del cron di export ANAC (cronjobs/anac_export.php).
     * Il plugin di indicizzazione usa invece clearCachesForSchemas(), mirato.
     *
     * @param array|null $bindings risultato gia' calcolato di SchemaPubblicazioneLookup::fetchAllBindings()
     */
    public static function clearAllCaches(array $bindings = null)
    {
        self::clearCachesForSchemas(array_keys(self::PROVIDERS), $bindings);
    }
}
