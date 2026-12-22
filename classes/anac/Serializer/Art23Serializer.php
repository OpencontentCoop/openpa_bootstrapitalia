<?php

namespace OpenPABootstrapItalia\Anac\Serializer;

/**
 * Export art. 23 (cms#489): Provvedimenti amministrativi adottati dagli
 * organi di indirizzo politico e dai dirigenti, profilo C1. Risoluzione tag
 * per remote_id hardcoded (vedi REMOTE_ID_TO_INFO sotto), stesso pattern di
 * Art31Serializer::TAG_REMOTE_ID_TO_KEY - NON per keyword (il keyword e'
 * l'etichetta mostrata al redattore, editabile da backend; un matching per
 * testo fallirebbe silenziosamente a una rinomina anche minima, vedi nota di
 * design nel piano di implementazione, Task 5).
 *
 * Struttura JSON verificata scaricando lo schema reale in questa sessione:
 * https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/art.23-v1.0.schema.json
 * (fixture locale in classes/anac/schema/, vedi JsonSchemaValidator).
 *
 * `provvedimentiDirigDiSceltaContraente` omesso: fuori scope (nessun
 * attributo oggi distingue una determina di scelta del contraente da
 * un'altra determina).
 */
class Art23Serializer
{
    const SCHEMA_IDENTIFIER_ORGANI = 'art.23-org';
    const SCHEMA_IDENTIFIER_DIRIGENTI = 'art.23-altra-tipologia';
    const SCHEMA_IDENTIFIER_JSON = 'art.23';

    const SCHEMA_URL = 'https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/art.23-v1.0.schema.json';

    /**
     * remote_id del tag document_type (ramo "Tipo di documento -> Documenti
     * Albo Pretorio -> Atto amministrativo") => ['denominazione' => tag
     * padre nella tassonomia, es. 'Decreto', 'group' => 'organi'|'dirigenti'].
     * Verificato su installer/tagtree_csv/documenti.csv (vedi spec §1.3 e
     * piano, Task 5, tabella remote_id/keyword/denominazione/gruppo).
     */
    const REMOTE_ID_TO_INFO = [
        'ccf6761810b5ac50d32eade1fbe17fca' => ['denominazione' => 'Decreto', 'group' => 'organi'],
        '99af81198d42521cfc45090770824e26' => ['denominazione' => 'Determinazione', 'group' => 'organi'],
        '2039d8bedb749132b8bf4301f4c6aeb6' => ['denominazione' => 'Ordinanza', 'group' => 'organi'],
        '4271686f78f9dbc0fb871f32553ffb6c' => ['denominazione' => 'Deliberazione', 'group' => 'organi'],
        '19123462b045f0b8977ce0b1a9047032' => ['denominazione' => 'Deliberazione', 'group' => 'organi'],
        '7634e3355a07d671094fe120d7919653' => ['denominazione' => 'Deliberazione', 'group' => 'organi'],
        '7bda99bae095fde15daa1fe54af6861c' => ['denominazione' => 'Deliberazione', 'group' => 'organi'],
        '5b1e0b73926e47e0e8691c727a2a57df' => ['denominazione' => 'Deliberazione', 'group' => 'organi'],
        '2a8a6817a8f54531c77be68f03655833' => ['denominazione' => 'Deliberazione', 'group' => 'organi'],
        '173d943cedd25729d8707a753b12280c' => ['denominazione' => 'Deliberazione', 'group' => 'organi'],
        'fd0176933fb88cb62d6a3ad4be3cdaa2' => ['denominazione' => 'Decreto', 'group' => 'dirigenti'],
        'f3431b7c90f441bab1a0b2e3068325d4' => ['denominazione' => 'Determinazione', 'group' => 'dirigenti'],
        '4bdaece33ace3d1c3911b3b43c554b47' => ['denominazione' => 'Ordinanza', 'group' => 'dirigenti'],

        // Tag padre generico (es. un documento taggato semplicemente
        // "Deliberazione", senza specificare quale organo) - confermato con
        // Marco di includerli. 'Deliberazione' (remote_id sotto) e' l'unico
        // dei 4 padri generici non ambiguo: TUTTI i suoi figli oggi sono
        // 'organi' (nessun "Deliberazione del Dirigente" esiste nella
        // tassonomia) - verificato su tagtree_csv/documenti.csv (parent_id
        // di tutti i 7 figli = 69, lo stesso id di questo tag). I padri
        // generici "Decreto"/"Determinazione"/"Ordinanza" restano VOLUTAMENTE
        // fuori: hanno entrambi un figlio 'organi' E uno 'dirigenti' (del
        // Sindaco vs del Dirigente), quindi il gruppo per il tag generico
        // da solo e' ambiguo - decisione in sospeso, vedi classes/anac/CLAUDE.md.
        '5cf98dba69d46a79d7afa5fcbeea364a' => ['denominazione' => 'Deliberazione', 'group' => 'organi'],
    ];

    private $amministrazione;

    /** @var array|null tagId (int) => ['denominazione' => string, 'group' => 'organi'|'dirigenti'], risolto una sola volta per istanza */
    private $tagMap;

    public function __construct(array $amministrazione = null)
    {
        $this->amministrazione = $amministrazione;
    }

    private function getAmministrazione()
    {
        if ($this->amministrazione === null) {
            $this->amministrazione = \OpenPABootstrapItalia\Anac\IntestazioneProvider::getAmministrazione();
        }

        return $this->amministrazione;
    }

    /**
     * Risolve REMOTE_ID_TO_INFO (13 voci fisse) in tagId => info, una sola
     * query per remote_id (nessuna risoluzione per keyword/tree-walk - vedi
     * docblock di classe). Un remote_id che non risolve piu' a un tag
     * esistente (tassonomia cancellata a mano, mai il caso su un'istanza
     * reale non manomessa) viene saltato, non blocca l'intero export.
     *
     * Include anche i SINONIMI di ciascun tag (es. "Decreto sindacale" per
     * "Decreto del Sindaco" - vedi `tagtree_csv/documenti.csv`, colonna
     * `synonyms_it`, tutte e 13 le voci ne hanno uno), mappati alla stessa
     * denominazione/group del tag principale. Necessario: `eztags.ini`
     * (`[SearchSettings] IndexSynonyms`) e' `enabled` in questo progetto (non
     * sovrascritto), e `ezfSolrDocumentFieldeZTags::processTag()` a quel
     * punto NON risolve un sinonimo al suo tag principale prima di indicizzare
     * - un documento taggato con un sinonimo viene indicizzato con l'id DEL
     * SINONIMO, non quello del tag principale. Senza questa espansione, un
     * documento taggato "Decreto sindacale" invece di "Decreto del Sindaco"
     * sparirebbe silenziosamente dalla query (il suo tag id non e' tra quelli
     * cercati) - trovato dalla review finale whole-branch, verificato
     * leggendo `ezfSolrDocumentFieldeZTags::processTag()`.
     *
     * @return array tagId => ['denominazione' => string, 'group' => 'organi'|'dirigenti']
     */
    public function resolveTagMap()
    {
        if ($this->tagMap !== null) {
            return $this->tagMap;
        }

        $this->tagMap = [];
        foreach (self::REMOTE_ID_TO_INFO as $remoteId => $info) {
            $tag = \eZTagsObject::fetchByRemoteID($remoteId);
            if (!$tag instanceof \eZTagsObject) {
                continue;
            }
            $this->tagMap[(int)$tag->attribute('id')] = $info;
            foreach ($tag->getSynonyms() as $synonym) {
                if ($synonym instanceof \eZTagsObject) {
                    $this->tagMap[(int)$synonym->attribute('id')] = $info;
                }
            }
        }

        return $this->tagMap;
    }

    /**
     * Query Solr sempre su tutto il sito (subtree [RootNode], stesso
     * principio di Art13Serializer::fetchRiferimentiContatti()/
     * Art31Serializer::fetchDocumentsByKeys()): un provvedimento con questo
     * tag va trovato ovunque sia pubblicato, non solo sotto "Provvedimenti".
     *
     * La lettura passa da SolrQueryReader, che legge a blocchi fino a
     * esaurire i risultati: senza un limite esplicito la ricerca applica la
     * paginazione di default (10 risultati), troncando silenziosamente
     * CSV/JSON/tabelle live a 10 atti su qualunque ente reale - trovato dalla
     * review finale whole-branch (10 risultati tornati su 29 reali). Il
     * vecchio `limit 1000` scritto a mano e' stato sostituito: un limite fisso
     * avrebbe di nuovo troncato un ente con piu' di 1000 atti.
     *
     * `sort [...]`: ordine esplicito e deterministico (data piu' recente
     * prima, `published` come tiebreaker) - senza un sort esplicito l'ordine
     * dipende dall'ordine interno dell'indice Solr, che puo' cambiare a ogni
     * reindicizzazione e generare una nuova versione datata dell'export
     * anche a dato invariato (il principio "pubblica solo se cambia" di
     * ExportPublisher si basa sull'hash del CSV, quindi un riordino spurio
     * delle righe lo romperebbe).
     *
     * `'Limitation' => array()`: senza, `eZSolr::search()` applica la
     * policy dell'utente corrente (vedi `policyLimitationFilterQuery()` in
     * ezfind) - il cron gira come Anonymous (nessun login esplicito in
     * `cronjobs/anac_export.php`), il cui ruolo limita `content/read` ai soli
     * contenuti `privacy.public` (`installer/roles/Anonymous.yml`): senza
     * questo bypass i provvedimenti privati sparirebbero del tutto dalla
     * query, non solo da `provvedimento`/`allegati` (che e' invece il
     * comportamento voluto, gia' garantito da `isPublic()` in
     * `buildRigaConAllegati()` - vedi spec §4.2) - trovato dalla stessa
     * review finale, verificato tracciando `eZSolr::search()` ->
     * `policyLimitationFilterQuery()`: senza la chiave `Limitation` nei
     * parametri, `$limitation` e' `null` e si usa
     * `eZUser::currentUser()->hasAccessTo('content','read')` (limitato);
     * passando `array()` esplicito si ottiene `accessWord = 'yes'` (nessuna
     * restrizione) - stesso idioma gia' in uso altrove in questo progetto
     * per lo stesso scopo (vedi `OpenPABootstrapItaliaPrivacyFactory.php`).
     *
     * @return array righe {object: eZContentObject, denominazione: string, group: 'organi'|'dirigenti'}
     */
    public function fetchProvvedimenti()
    {
        $tagMap = $this->resolveTagMap();
        if (empty($tagMap)) {
            return [];
        }

        $objects = \OpenPABootstrapItalia\Anac\SolrQueryReader::fetchObjects(
            $this->buildProvvedimentiQuery($tagMap),
            \OpenPABootstrapItalia\Anac\SolrQueryReader::PAGE_SIZE,
            self::SEARCH_PARAMS
        );

        $rows = [];
        foreach ($objects as $object) {
            $classification = $this->classifyProvvedimento($object, $tagMap);
            if ($classification === null) {
                continue;
            }
            $rows[] = [
                'object' => $object,
                'denominazione' => $classification['denominazione'],
                'group' => $classification['group'],
            ];
        }

        return $rows;
    }

    /**
     * Come fetchProvvedimenti(), ma pensato per l'EXPORT (cron): ogni
     * provvedimento viene trasformato subito in una riga semplice (array di
     * stringhe, con provvedimento/allegati gia' risolti) e l'oggetto eZ
     * scartato, leggendo a blocchi. fetchProvvedimenti() invece conserva
     * l'eZContentObject di ogni riga, circa 245 KB l'uno con i suoi attributi:
     * oltre circa 2.000 atti si supera memory_limit (512 MB) e il cron
     * muore. Qui la memoria resta costante (circa 1 KB per riga).
     *
     * Le righe hanno la chiave 'riga' (campi gia' pronti per CSV e JSON):
     * buildRigaBase()/buildRigaConAllegati() la usano senza toccare oggetti.
     *
     * @return array righe {object: null, denominazione, group, riga: {...}}
     */
    public function fetchProvvedimentiPerExport()
    {
        $tagMap = $this->resolveTagMap();
        if (empty($tagMap)) {
            return [];
        }

        $rows = [];
        \OpenPABootstrapItalia\Anac\SolrQueryReader::eachObject(
            $this->buildProvvedimentiQuery($tagMap),
            function (\eZContentObject $object) use ($tagMap, &$rows) {
                $classification = $this->classifyProvvedimento($object, $tagMap);
                if ($classification === null) {
                    return;
                }
                $row = [
                    'object' => $object,
                    'denominazione' => $classification['denominazione'],
                    'group' => $classification['group'],
                ];
                $riga = $this->buildRigaConAllegati($row);
                $rows[] = [
                    'object' => null,
                    'denominazione' => $classification['denominazione'],
                    'group' => $classification['group'],
                    'riga' => $riga,
                ];
            },
            \OpenPABootstrapItalia\Anac\SolrQueryReader::PAGE_SIZE,
            self::SEARCH_PARAMS
        );

        return $rows;
    }

    /**
     * Una PAGINA di provvedimenti di un gruppo (tabella con paginazione lato
     * server): il costo dipende dalla dimensione della pagina, non dal numero
     * totale di atti (con 10.000+ atti la tabella a righe incorporate
     * esaurisce memoria e tempo). Filtri e ordinamento sono eseguiti da Solr.
     *
     * @param string $group 'organi' | 'dirigenti'
     * @param array $options denominazione (string), struttura (int, id
     *        organizzazione), anno (int), da/a (Y-m-d), q (testo libero),
     *        sort ('data'|'oggetto'), dir ('asc'|'desc'), start, length
     * @return array {rows: [{object, denominazione, group}], total: int,
     *         filtered: int} - `total` e' il numero di atti del gruppo senza
     *         filtri, `filtered` quello dopo i filtri
     */
    public function searchPage($group, array $options)
    {
        $tagMap = $this->resolveTagMap();
        $groupTagMap = array_filter($tagMap, function ($info) use ($group) {
            return $info['group'] === $group;
        });
        if (empty($groupTagMap)) {
            return ['rows' => [], 'total' => 0, 'filtered' => 0];
        }

        $query = $this->buildGroupQuery($groupTagMap);
        $total = \OpenPABootstrapItalia\Anac\SolrQueryReader::fetchPage($query . ' limit 1', 1, 0, self::SEARCH_PARAMS)['total'];

        $filterTagIds = array_keys($groupTagMap);
        if (!empty($options['denominazione'])) {
            $filterTagIds = array_keys(array_filter($groupTagMap, function ($info) use ($options) {
                return $info['denominazione'] === $options['denominazione'];
            }));
            if (empty($filterTagIds)) {
                return ['rows' => [], 'total' => $total, 'filtered' => 0];
            }
        }
        $filtered = $this->buildGroupQuery($groupTagMap, $filterTagIds);

        if (!empty($options['struttura'])) {
            $filtered .= ' and raw[submeta_has_organization___id____si] in [' . (int)$options['struttura'] . ']';
        }
        $filtered .= $this->buildDateFilter($options);
        $text = $this->buildSearchText(isset($options['q']) ? $options['q'] : '');

        $sortField = (isset($options['sort']) && $options['sort'] === 'oggetto') ? 'name' : 'publication_start_time';
        $sortDir = (isset($options['dir']) && strtolower($options['dir']) === 'asc') ? 'asc' : 'desc';
        $filtered .= ' sort [' . $sortField . '=>' . $sortDir . ', published=>desc]';

        $length = max(1, min(100, (int)(isset($options['length']) ? $options['length'] : 10)));
        $unusedFacets = null;
        $page = \OpenPABootstrapItalia\Anac\SolrQueryReader::fetchPage(
            $filtered,
            $length,
            max(0, (int)(isset($options['start']) ? $options['start'] : 0)),
            self::SEARCH_PARAMS,
            $unusedFacets,
            $text
        );

        $rows = [];
        foreach ($page['objects'] as $object) {
            $classification = $this->classifyProvvedimento($object, $groupTagMap);
            if ($classification === null) {
                continue;
            }
            $rows[] = [
                'object' => $object,
                'denominazione' => $classification['denominazione'],
                'group' => $classification['group'],
            ];
        }

        return ['rows' => $rows, 'total' => $total, 'filtered' => $page['total']];
    }

    /**
     * Opzioni dei filtri a tendina (Tipologia, Ufficio, Anno) di un gruppo,
     * calcolate da Solr con le faccette: costo costante, indipendente dal
     * numero di atti.
     *
     * @return array {denominazioni: string[], strutture: [{id, nome}], anni: int[]}
     */
    public function getFilterOptions($group)
    {
        $tagMap = $this->resolveTagMap();
        $groupTagMap = array_filter($tagMap, function ($info) use ($group) {
            return $info['group'] === $group;
        });
        $result = ['denominazioni' => [], 'strutture' => [], 'anni' => []];
        if (empty($groupTagMap)) {
            return $result;
        }

        $facets = [];
        \OpenPABootstrapItalia\Anac\SolrQueryReader::fetchPage(
            $this->buildGroupQuery($groupTagMap)
            . ' limit 1 facets [raw[submeta_has_organization___id____si]|count|500, raw[subattr_publication_start_time___year____dt]|alpha|60, raw[subattr_document_type___tag_ids____si]|count|200]',
            1,
            0,
            self::SEARCH_PARAMS,
            $facets
        );

        $denominazioni = [];
        foreach ((array)($facets['subattr_document_type___tag_ids____si'] ?? []) as $tagId) {
            if (isset($groupTagMap[(int)$tagId])) {
                $denominazioni[$groupTagMap[(int)$tagId]['denominazione']] = true;
            }
        }
        $result['denominazioni'] = array_keys($denominazioni);
        sort($result['denominazioni']);

        foreach ((array)($facets['submeta_has_organization___id____si'] ?? []) as $orgId) {
            $org = \eZContentObject::fetch((int)$orgId);
            if ($org instanceof \eZContentObject) {
                $result['strutture'][] = ['id' => (int)$orgId, 'nome' => trim($org->attribute('name'))];
            }
        }
        usort($result['strutture'], function ($a, $b) {
            return strcasecmp($a['nome'], $b['nome']);
        });

        $anni = [];
        foreach ((array)($facets['subattr_publication_start_time___year____dt'] ?? []) as $yearValue) {
            $year = (int)substr((string)$yearValue, 0, 4);
            if ($year > 1900) {
                $anni[$year] = true;
            }
        }
        $result['anni'] = array_keys($anni);
        rsort($result['anni']);

        return $result;
    }

    /**
     * Stessa query della tabella live di un gruppo ('organi'|'dirigenti'), senza
     * ordinamento: serve a LiveRenderingRegistry per la data di ultima modifica.
     * Riusa i filtri della tabella (tag con sinonimi, visibilita'), nessun filtro
     * scritto a mano altrove.
     *
     * @return string|null null se nessun tag del gruppo esiste su questo sito
     */
    public function lastModifiedQuery($group)
    {
        $groupTagMap = array_filter($this->resolveTagMap(), function ($info) use ($group) {
            return $info['group'] === $group;
        });

        return empty($groupTagMap) ? null : $this->buildGroupQuery($groupTagMap);
    }

    private function buildGroupQuery(array $groupTagMap, array $tagIds = null)
    {
        $rootNodeId = (int)\eZINI::instance('content.ini')->variable('NodeSettings', 'RootNode');
        $ids = $tagIds !== null ? $tagIds : array_keys($groupTagMap);
        // Un tag puo' avere sinonimi indicizzati con id propri (vedi
        // resolveTagMap()): gli id del filtro vengono sempre dalla mappa.
        return 'classes [document] and raw[subattr_document_type___tag_ids____si] in [' . implode(',', $ids) . '] and subtree [' . $rootNodeId . ']'
            . $this->buildVisibilityClause();
    }

    /**
     * Clausola Solr: un Documento non pubblico resta in elenco SOLO se e' andato
     * privato per logica dell'albo, cioe' ha il booleano
     * `private_after_publication_end_time` attivo (la regola di cambio stato
     * `set_private_by_publication_end_time` lo porta a privacy.private alla
     * fine della pubblicazione: resta elencato, senza link). Un documento
     * reso privato a mano dal redattore, o non ancora pubblico, non va
     * elencato. I documenti pubblici sono sempre inclusi.
     */
    private function buildVisibilityClause()
    {
        $publicStates = \OpenPABase::initStateGroup('privacy', ['public']);
        $publicStateId = (int)$publicStates['privacy.public']->attribute('id');

        return ' and (raw[meta_object_states_si] in [' . $publicStateId . '] or raw[attr_private_after_publication_end_time_b] = true)';
    }

    /**
     * Filtro per periodo/anno sulla data mostrata in tabella. La colonna
     * "Data" usa act_date, poi data_di_firma, poi publication_start_time
     * (vedi resolveDataNumero()); su Solr si filtra su publication_start_time
     * (sempre presente) e, solo se la classe `document` ha l'attributo
     * act_date (modulo albo-pretorio), anche su quello, in unione.
     */
    private function buildDateFilter(array $options)
    {
        $from = $this->validDate(isset($options['da']) ? $options['da'] : null);
        $to = $this->validDate(isset($options['a']) ? $options['a'] : null);
        $year = isset($options['anno']) ? (int)$options['anno'] : 0;
        if ($year > 1900 && $year < 2200) {
            $from = $from ?: sprintf('%04d-01-01', $year);
            $to = $to ?: sprintf('%04d-12-31', $year);
        }
        if ($from === null && $to === null) {
            return '';
        }
        $start = $from !== null ? $from . 'T00:00:00Z' : '*';
        $end = $to !== null ? $to . 'T23:59:59Z' : '*';

        $fields = ['publication_start_time'];
        $class = \eZContentClass::fetchByIdentifier('document');
        if ($class instanceof \eZContentClass && $class->fetchAttributeByIdentifier('act_date') !== null) {
            $fields[] = 'act_date';
        }
        $parts = array_map(function ($field) use ($start, $end) {
            return $field . ' range [' . $start . ',' . $end . ']';
        }, $fields);

        return count($parts) > 1 ? ' and (' . implode(' or ', $parts) . ')' : ' and ' . $parts[0];
    }

    private function validDate($value)
    {
        return (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false) ? $value : null;
    }

    /**
     * Testo libero della ricerca: si tengono solo lettere, numeri e pochi
     * segni innocui (niente apici, parentesi, due punti, ecc. - niente puo'
     * alterare la sintassi della query), massimo 100 caratteri; ogni parola
     * e' obbligatoria (prefisso `+`: tutte le parole devono comparire, non
     * una qualunque).
     *
     * @return string testo per eZSolr::search(), '' se non c'e' nulla da cercare
     */
    private function buildSearchText($text)
    {
        $text = preg_replace('/[^\p{L}\p{N}\s._\-\/]+/u', ' ', (string)$text);
        $text = trim(mb_substr(preg_replace('/\s+/u', ' ', $text), 0, 100));
        if ($text === '') {
            return '';
        }

        return implode(' ', array_map(function ($word) {
            return '+' . $word;
        }, explode(' ', $text)));
    }

    /**
     * Parametri di eZSolr::search(): `Limitation => accessWord yes`, NON un
     * array vuoto - vedi il commento di fetchProvvedimenti().
     */
    const SEARCH_PARAMS = ['Limitation' => ['accessWord' => 'yes']];

    private function buildProvvedimentiQuery(array $tagMap)
    {
        $rootNodeId = (int)\eZINI::instance('content.ini')->variable('NodeSettings', 'RootNode');

        return 'classes [document] and raw[subattr_document_type___tag_ids____si] in [' . implode(',', array_keys($tagMap)) . '] and subtree [' . $rootNodeId . ']'
            . $this->buildVisibilityClause()
            . ' sort [publication_start_time=>desc, published=>desc]';
    }

    /**
     * @return array|null {denominazione, group} se il documento ha uno dei tag
     *         art.23 noti, altrimenti null
     */
    private function classifyProvvedimento(\eZContentObject $object, array $tagMap)
    {
        $dataMap = $object->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
        if (!isset($dataMap['document_type'])) {
            return null;
        }
        $tags = $dataMap['document_type']->content();
        if (!$tags instanceof \eZTags) {
            return null;
        }
        foreach ($tags->attribute('tags') as $tag) {
            $tagId = (int)$tag->attribute('id');
            if (isset($tagMap[$tagId])) {
                return ['denominazione' => $tagMap[$tagId]['denominazione'], 'group' => $tagMap[$tagId]['group']];
            }
        }

        return null;
    }

    public function getOrgani(array $provvedimenti = null)
    {
        $provvedimenti = $provvedimenti !== null ? $provvedimenti : $this->fetchProvvedimenti();

        return array_values(array_filter($provvedimenti, function ($row) {
            return $row['group'] === 'organi';
        }));
    }

    public function getDirigenti(array $provvedimenti = null)
    {
        $provvedimenti = $provvedimenti !== null ? $provvedimenti : $this->fetchProvvedimenti();

        return array_values(array_filter($provvedimenti, function ($row) {
            return $row['group'] === 'dirigenti';
        }));
    }

    /**
     * Catena di fallback data/numero (spec §4): act_date/act_number
     * possono essere DEL TUTTO ASSENTI dalla classe (solo il modulo
     * opzionale albo-pretorio li aggiunge), non solo vuoti - isset() prima
     * di controllare se l'attributo e' valorizzato.
     *
     * Pubblico (non piu' solo uso interno di buildRigaBase()): riusato anche
     * da PageProvvedimentiProvider::flattenRows() per la tabella live, che
     * prima duplicava la stessa catena per conto proprio - trovato dalla
     * review finale whole-branch, le due copie erano gia' divergenti
     * (questa tornava '' per 'numero' assente, l'altra null).
     *
     * @return array{data: string|null, numero: string} 'data' in formato gg/mm/aaaa, null se nessuna fonte disponibile;
     *         'numero' stringa vuota (mai null - lo schema ANAC richiede string) se nessuna fonte disponibile
     */
    public function resolveDataNumero(\eZContentObject $object, array $dataMap)
    {
        $data = null;
        foreach (['act_date', 'data_di_firma', 'publication_start_time'] as $field) {
            if (!isset($dataMap[$field])) {
                continue;
            }
            $timestamp = (int)$dataMap[$field]->toString();
            if ($timestamp > 0) {
                $data = date('d/m/Y', $timestamp);
                break;
            }
        }

        $numero = '';
        foreach (['act_number', 'has_code'] as $field) {
            if (!isset($dataMap[$field])) {
                continue;
            }
            $value = trim((string)$dataMap[$field]->content());
            if ($value !== '') {
                $numero = $value;
                break;
            }
        }

        return ['data' => $data, 'numero' => $numero];
    }

    /**
     * @return array{id: int, nome: string}[] organization collegate
     *         (has_organization, ezobjectrelationlist multi-valore) - id
     *         stabile per ciascuna, usato dal filtro "Unita' organizzativa"
     *         della tabella live (spec §2.1, unitaOrganizzativaId): un
     *         documento con piu' organizzazioni deve comparire filtrando per
     *         UNA SOLA di esse, non solo per la combinazione esatta
     *         visualizzata in resolveStrutturaResponsabile() - trovato dalla
     *         review finale whole-branch.
     */
    public function resolveOrganizzazioni(array $dataMap)
    {
        if (!isset($dataMap['has_organization']) || !$dataMap['has_organization']->hasContent()) {
            return [];
        }
        $content = $dataMap['has_organization']->content();
        $organizzazioni = [];
        foreach ((array)($content['relation_list'] ?? []) as $item) {
            $relatedObject = \eZContentObject::fetch((int)$item['contentobject_id']);
            if ($relatedObject instanceof \eZContentObject) {
                $organizzazioni[] = [
                    'id' => (int)$relatedObject->attribute('id'),
                    'nome' => trim($relatedObject->attribute('name')),
                ];
            }
        }

        return $organizzazioni;
    }

    /**
     * @return string nomi delle organization collegate (has_organization,
     *         ezobjectrelationlist multi-valore), separate da ", " se piu' di una
     */
    public function resolveStrutturaResponsabile(array $dataMap)
    {
        return implode(', ', array_column($this->resolveOrganizzazioni($dataMap), 'nome'));
    }

    /**
     * @return array{data: string|null, numero: string, denominazione: string, oggetto: string, strutturaResponsabile: string}
     *         campi comuni a CSV e JSON, SENZA provvedimento/allegati (vedi
     *         buildRigaConAllegati() in Task 6, solo per l'export)
     */
    private function buildRigaBase(array $row)
    {
        if (isset($row['riga'])) {
            return $row['riga'];
        }
        $object = $row['object'];
        $dataMap = $object->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
        $dataNumero = $this->resolveDataNumero($object, $dataMap);

        return [
            'data' => $dataNumero['data'],
            'numero' => $dataNumero['numero'],
            'denominazione' => $row['denominazione'],
            'oggetto' => trim($object->attribute('name')),
            'strutturaResponsabile' => $this->resolveStrutturaResponsabile($dataMap),
        ];
    }

    private function toCsvGruppo(array $rows)
    {
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line(['DATA', 'NUMERO', 'DENOMINAZIONE', 'OGGETTO', 'STRUTTURA_RESPONSABILE'])];

        foreach ($rows as $row) {
            $riga = $this->buildRigaBase($row);
            $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line([
                (string)$riga['data'], (string)$riga['numero'], $riga['denominazione'], $riga['oggetto'], $riga['strutturaResponsabile'],
            ]);
        }

        return implode("\n", $lines) . "\n";
    }

    public function toCsvOrgani(array $provvedimenti = null)
    {
        return $this->toCsvGruppo($this->getOrgani($provvedimenti));
    }

    public function toCsvDirigenti(array $provvedimenti = null)
    {
        return $this->toCsvGruppo($this->getDirigenti($provvedimenti));
    }

    /**
     * @return bool true se il Documento e' in stato `privacy.public` adesso.
     *         Un provvedimento che ha raggiunto la fine della pubblicazione
     *         (stato privato/scaduto) resta elencato, ma senza accesso al
     *         documento: serve sia all'export (niente provvedimento/allegati)
     *         sia alla tabella live (niente link, vedi PageProvvedimentiProvider).
     */
    public function isPublic(\eZContentObject $object)
    {
        $publicStates = \OpenPABase::initStateGroup('privacy', ['public']);
        $publicStateId = (int)$publicStates['privacy.public']->attribute('id');

        // 'state_id_array' e' valorizzato come STRINGHE (driver DB) - un
        // confronto stretto in_array(..., true) contro un (int) non
        // matcherebbe mai. Stesso bug/fix gia' documentato in
        // BootstrapItaliaInstallerUtils::hideContentWithRedirect() (Task 2) -
        // normalizzato con array_map('intval', ...).
        $currentStateIdArray = array_map('intval', (array)$object->attribute('state_id_array'));

        return in_array($publicStateId, $currentStateIdArray, true);
    }

    /**
     * @return array{...} stessi campi di buildRigaBase() + 'provvedimento'
     *         (string|null, primo url) e 'allegati' (string[], resto degli
     *         url) - solo se il Documento e' pubblico, altrimenti entrambi
     *         vuoti (la riga resta comunque, con gli altri campi).
     */
    private function buildRigaConAllegati(array $row)
    {
        if (isset($row['riga'])) {
            return $row['riga'];
        }
        $riga = $this->buildRigaBase($row);
        $riga['provvedimento'] = null;
        $riga['allegati'] = [];

        $object = $row['object'];
        if ($this->isPublic($object)) {
            $urls = \OpenPABootstrapItalia\Anac\DocumentFileResolver::resolveAllUrls($object);
            if (!empty($urls)) {
                $riga['provvedimento'] = array_shift($urls);
                $riga['allegati'] = $urls;
            }
        }

        return $riga;
    }

    /**
     * Formato verificato sull'esempio CSV reale ANAC (spec §4.2):
     * DATA;NUMERO;DENOMINAZIONE;OGGETTO;STRUTTURA_RESPONSABILE;PROVVEDIMENTO;ALLEGATO
     * (ALLEGATO singolare) - con piu' allegati per lo stesso atto, una riga
     * ripetuta per allegato (stessi DATA/NUMERO/.../PROVVEDIMENTO, cambia
     * solo ALLEGATO), non una colonna multivalore. Un atto senza allegati
     * produce comunque una riga (ALLEGATO vuoto).
     */
    private function toCsvGruppoConAllegati(array $rows)
    {
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line([
            'DATA', 'NUMERO', 'DENOMINAZIONE', 'OGGETTO', 'STRUTTURA_RESPONSABILE', 'PROVVEDIMENTO', 'ALLEGATO',
        ])];

        foreach ($rows as $row) {
            $riga = $this->buildRigaConAllegati($row);
            $base = [(string)$riga['data'], (string)$riga['numero'], $riga['denominazione'], $riga['oggetto'], $riga['strutturaResponsabile'], (string)$riga['provvedimento']];
            if (empty($riga['allegati'])) {
                $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line(array_merge($base, ['']));
            } else {
                foreach ($riga['allegati'] as $allegato) {
                    $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line(array_merge($base, [$allegato]));
                }
            }
        }

        return implode("\n", $lines) . "\n";
    }

    public function toCsvOrganiConAllegati(array $provvedimenti = null)
    {
        return $this->toCsvGruppoConAllegati($this->getOrgani($provvedimenti));
    }

    public function toCsvDirigentiConAllegati(array $provvedimenti = null)
    {
        return $this->toCsvGruppoConAllegati($this->getDirigenti($provvedimenti));
    }

    /**
     * @param array $organi righe gia' filtrate (getOrgani()), puo' essere []
     * @param array $dirigenti righe gia' filtrate (getDirigenti()), puo' essere []
     * @return string JSON, gia' validato contro art.23-v1.0.schema.json
     * @throws \OpenPABootstrapItalia\Anac\InvalidAnacSchemaException se il JSON costruito non e' conforme
     */
    public function toJson($dataPrimaPubblicazione, $dataUltimaModifica, array $organi, array $dirigenti)
    {
        $data = [
            '$schema' => self::SCHEMA_URL,
            'intestazione' => [
                'amministrazione' => $this->getAmministrazione(),
                'dataPrimaPubblicazione' => $dataPrimaPubblicazione,
                'dataUltimaModifica' => $dataUltimaModifica,
            ],
        ];

        $organiJson = $this->buildJsonProvvedimenti($organi);
        if (!empty($organiJson)) {
            $data['provvedimentiOrganiPolitici'] = $organiJson;
        }

        $dirigentiJson = $this->buildJsonProvvedimenti($dirigenti);
        if (!empty($dirigentiJson)) {
            $data['provvedimentiDirigDiAltraTipologia'] = $dirigentiJson;
        }

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        \OpenPABootstrapItalia\Anac\JsonSchemaValidator::validate('art.23-v1.0.schema.json', $json);

        return $json;
    }

    /**
     * Accetta sia righe grezze {object: eZContentObject, denominazione,
     * group} (da fetchProvvedimenti(), caso reale) sia righe di test gia'
     * "appiattite" con una chiave '__override' (vedi
     * tests/test_art23_serializer_json.php) - hook esplicito di test, non
     * un'eccezione silenziosa: evita di dover costruire un vero
     * eZContentObject pubblicato solo per verificare la FORMA del JSON
     * prodotto. Il percorso con un vero eZContentObject (buildRigaConAllegati())
     * resta l'unico usato in produzione, dal cron (Task 9).
     *
     * @return array righe pronte per il JSON ANAC
     */
    private function buildJsonProvvedimenti(array $rows)
    {
        $items = [];
        foreach ($rows as $row) {
            $riga = ($row['object'] instanceof \eZContentObject || isset($row['riga']))
                ? $this->buildRigaConAllegati($row)
                : array_merge($row['__override'], ['denominazione' => $row['denominazione'], 'provvedimento' => null, 'allegati' => []]);

            $item = [
                'data' => $riga['data'],
                'numero' => $riga['numero'],
                'denominazione' => $riga['denominazione'],
                'oggetto' => $riga['oggetto'],
                'strutturaResponsabile' => $riga['strutturaResponsabile'],
            ];
            if ($riga['provvedimento'] !== null) {
                $item['provvedimento'] = $riga['provvedimento'];
            }
            if (!empty($riga['allegati'])) {
                $item['allegati'] = $riga['allegati'];
            }
            $items[] = $item;
        }

        return $items;
    }
}
