<?php

namespace OpenPABootstrapItalia\Anac\Serializer;

/**
 * Export art. 13 (#478), profili C1 (pubblica amministrazione) e C2
 * (societa' ed enti) - la tipologia si deriva dal binding reale
 * (schema_pubblicazione), vedi classes/anac/CLAUDE.md, "SchemaPubblicazioneLookup".
 *
 * Fonte dati, tutta gia' esistente (nessun nuovo attributo nel content model,
 * a differenza di art. 31): classe `organization` (organi/uffici, campo
 * eztags `type` su tassonomia "Organizzazione / Tipo di struttura
 * organizzativa") e classe `time_indexed_role` (responsabile di un
 * organo/ufficio, raggiunto tramite l'attributo `office_manager` di
 * `organization` - datatype `openparole`, gia' filtrato su ruolo
 * "Responsabile" - campo booleano `incarico_dirigenziale`, campo eztags
 * `role` per la qualifica).
 */
class Art13Serializer
{
    const SCHEMA_IDENTIFIER_AS = 'art.13-as';
    const SCHEMA_IDENTIFIER_OP = 'art.13-op';
    const SCHEMA_IDENTIFIER_OA = 'art.13-oa';
    const SCHEMA_IDENTIFIER_ORG = 'art.13-org';
    const SCHEMA_IDENTIFIER_RIF = 'art.13-rif';


    /**
     * Il JSON e' un "file unico" con un identificativo proprio, diverso da
     * quelli dei CSV: "pa" per Pubbliche Amministrazioni (C1), "se" per
     * Societa' ed Enti (C2) - da guida-servizi.anticorruzione.it (nomi dei
     * file di esempio scaricabili, es. art.13-pa-YYYYMMDD-YYYYMMDD.v1.0.json).
     */
    const SCHEMA_IDENTIFIER_JSON_C1 = 'art.13-pa';
    const SCHEMA_IDENTIFIER_JSON_C2 = 'art.13-se';

    const AMBITO_C1 = 'Pubbliche amministrazioni';
    const AMBITO_C2 = 'Società ed Enti';

    /**
     * remote_id del tag "Struttura amministrativa" (tagtree_csv/organizzazione.csv),
     * per le query Solr (subattr_type___tag_ids____si contiene l'id del tag
     * assegnato PIU' tutti i suoi antenati - basta cercare l'id della radice
     * per includere qualunque discendente).
     *
     * remote_id, non id numerico: l'id che eZ assegna davvero al tag a
     * runtime dipende dall'ordine di creazione su quello specifico DB (visto
     * con i tag documento di Art31Serializer, stesso id del CSV -> id reali
     * diversi su comunenuovo) - un numero hardcoded qui sarebbe valido solo
     * sul tenant dove e' stato verificato, non sui ~600 enti in produzione.
     * Il remote_id invece e' assegnato una volta sola all'import ed e'
     * stabile ovunque - risolto all'id numerico reale a runtime da
     * resolveTagId(), mai hardcodato.
     */
    const TAG_REMOTE_ID_STRUTTURA_AMMINISTRATIVA = 'd2a46e44a1634e5108ed4c9b40fd84a1';

    /**
     * remote_id del tag "Struttura politica" (tagtree_csv/organizzazione.csv),
     * stesso principio di TAG_REMOTE_ID_STRUTTURA_AMMINISTRATIVA.
     */
    const TAG_REMOTE_ID_STRUTTURA_POLITICA = '1227c1bef6b787b8ac584f3806c6a167';

    /**
     * remote_id del tag "Area" (foglia sotto "Struttura amministrativa"),
     * per i test e per chi configura Art13OrganiGestioneTagRemoteId: la keyword del tag e' tradotta per
     * lingua (es. ger-DE "Bereich"), un confronto per stringa italiana
     * letterale ('"Area"') smette di funzionare non appena il documento Solr
     * corrente e' in una lingua diversa da ita-IT - usare l'id (risolto dal
     * remote_id, stabile per ogni lingua E per ogni tenant), stesso
     * principio di TAG_REMOTE_ID_STRUTTURA_AMMINISTRATIVA/_POLITICA sopra.
     */
    const TAG_REMOTE_ID_AREA = 'bd177d065ac1ed3bc06a911d58d326b3';

    /** @var array<string,int> cache per richiesta di resolveTagId(), un remote_id risolve sempre allo stesso id per tutta la durata del processo */
    private static $tagIdCache = [];

    /**
     * Risolve un remote_id di tag al suo id numerico reale su QUESTO tenant
     * (vedi i commit delle costanti TAG_REMOTE_ID_* sopra per il perche' non
     * si puo' hardcodare l'id). Stesso meccanismo usato dall'installer
     * stesso per sincronizzare i tag (TagTreeCsvV1::findParent(),
     * eZTagsObject::fetchByRemoteID()).
     *
     * @throws \RuntimeException se il tag non esiste su questo tenant - un
     *         id di fallback silenzioso (es. 0) produrrebbe una query Solr
     *         che non trova mai nulla, un export vuoto senza errore e
     *         indistinguibile da "nessun organo censito": meglio fallire in
     *         modo esplicito che pubblicare un export ANAC silenziosamente
     *         incompleto.
     */
    private static function resolveTagId($remoteId)
    {
        if (!isset(self::$tagIdCache[$remoteId])) {
            $tag = \eZTagsObject::fetchByRemoteID($remoteId);
            if (!$tag instanceof \eZTagsObject) {
                throw new \RuntimeException("Tag non trovato per remote_id $remoteId");
            }
            self::$tagIdCache[$remoteId] = (int)$tag->attribute('id');
        }

        return self::$tagIdCache[$remoteId];
    }

    private $amministrazione;

    /**
     * @var array<int,array> cache per istanza di fetchUfficiFigli(), chiave
     *      l'id dell'organo - vedi fetchUfficiFigli() per il perche'.
     */
    private $ufficiFigliCache = [];

    /** @var array<int,array> cache per istanza di buildUfficioRow(), chiave l'id della struttura */
    private $ufficioRowCache = [];

    public function __construct(array $amministrazione = null)
    {
        $this->amministrazione = $amministrazione;
    }

    /** @var self|null */
    private static $sharedInstance;

    /**
     * Un'unica istanza per richiesta, condivisa dalle tabelle live
     * art.13-op/art.13-oa/art.13-rif della stessa pagina: ciascuna creava la
     * propria istanza e ripeteva da capo la visita dell'intero albero delle
     * organizzazioni (cache per istanza di fetchUfficiFigli() e mappa dei
     * figli non condivise), cioe' il costo triplicato.
     */
    public static function shared()
    {
        if (self::$sharedInstance === null) {
            self::$sharedInstance = new self();
        }

        return self::$sharedInstance;
    }

    /**
     * Lazy: il codice fiscale non serve per i metodi usati dal rendering
     * live (fetchOrganiConUffici()/fetchOrganiAmministrativi(), dati grezzi
     * senza intestazione) - calcolarlo sempre nel costruttore romperebbe con
     * MissingCodiceFiscaleException anche solo per mostrare la tabella live,
     * su un sito che non ha ancora compilato il codice fiscale ma non sta
     * nemmeno chiedendo un export. Richiesto solo da toJson().
     */
    private function getAmministrazione()
    {
        if ($this->amministrazione === null) {
            $this->amministrazione = \OpenPABootstrapItalia\Anac\IntestazioneProvider::getAmministrazione();
        }

        return $this->amministrazione;
    }

    /**
     * @param bool $isC1 stessa scelta di toJson(): va passata dal chiamante,
     *        derivata da quale schema e' davvero agganciato a una pagina
     *        reale (art.13-op per C1, art.13-oa per C2) - non da una fonte
     *        esterna separata, altrimenti l'AMBITO_SOGGETTIVO scritto in
     *        questo file potrebbe disallinearsi dalla chiave/dal CSV organi
     *        effettivamente pubblicati (due fonti di verita' diverse nello
     *        stesso export).
     */
    public function getAmbitoSoggettivo($isC1)
    {
        return $isC1 ? self::AMBITO_C1 : self::AMBITO_C2;
    }

    public function toCsvAmbitoSoggettivo($isC1)
    {
        return "AMBITO_SOGGETTIVO\n" . $this->getAmbitoSoggettivo($isC1) . "\n";
    }

    /**
     * L'organigramma (solo C1, non previsto per i C2 - vedi #478) e' anche un
     * CSV a se' stante oltre al campo `organigramma` dentro il JSON "file
     * unico" - verificato scaricando l'esempio reale ANAC
     * (art.13-org-YYYYMMDD-YYYYMMDD.v1.0.csv): header ORGANIGRAMMA, una sola
     * riga con l'url.
     *
     * @param string $organigramma url gia' risolto (vedi Art13Serializer::fetchOrganigramma())
     */
    public function toCsvOrganigramma($organigramma)
    {
        return "ORGANIGRAMMA\n" . $organigramma . "\n";
    }

    /**
     * @return array organi con i loro uffici, gia' pronti per CSV/JSON:
     *         [['denominazione','competenze','url' (solo tabella, mai nel JSON),'uffici' => [['tipologia','denominazione','competenze','nominativo','qualifica','contatti']]]]
     */
    public function fetchOrganiConUffici()
    {
        $organi = [];
        foreach ($this->fetchOrganizzazioniByTagPath(self::resolveTagId(self::TAG_REMOTE_ID_STRUTTURA_POLITICA)) as $organoObject) {
            $organi[] = [
                'denominazione' => $organoObject->attribute('name'),
                'competenze' => $this->plainText($organoObject->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE)['main_function']),
                'url' => $this->resolveUfficioUrl($organoObject),
                'uffici' => $this->fetchUfficiFigli($organoObject),
            ];
        }

        return $organi;
    }

    /**
     * @return array organi di amministrazione e gestione (art.13-oa), stesso
     *         formato di fetchOrganiConUffici(). Un organo e' un
     *         `organization` con uno dei tag configurati in
     *         `[Trasparenza] Art13OrganiGestioneTagRemoteId` (vedi
     *         Art13Settings): niente piu' il criterio fisso "Area senza
     *         genitore", che per i comuni (nessun organo amministrativo)
     *         produceva organi che non esistono. Elenco vuoto (default) =
     *         nessun organo, senza interrogare Solr. Gli uffici di un organo
     *         sono i suoi figli via hold_employment (fetchUfficiFigli()).
     *         Un organo che e' anche figlio di un altro organo con lo stesso
     *         tag compare due volte (come organo e come ufficio): il tag va
     *         scelto in modo da identificare solo i vertici.
     */
    public function fetchOrganiAmministrativi()
    {
        $organi = [];
        foreach ($this->fetchOrganizzazioniByTagIds(\OpenPABootstrapItalia\Anac\Art13Settings::organiGestioneTagIds()) as $candidato) {
            $dataMap = $candidato->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);

            $organi[] = [
                'denominazione' => $candidato->attribute('name'),
                'competenze' => $this->plainText($dataMap['main_function']),
                'url' => $this->resolveUfficioUrl($candidato),
                'uffici' => $this->fetchUfficiFigli($candidato),
            ];
        }

        return $organi;
    }

    /**
     * @param int[] $visitedIds guardia anti-ciclo per la ricorsione sotto -
     *        non dovrebbe mai servire su dati reali (hold_employment non
     *        dovrebbe formare cicli), ma un cron non deve andare in loop
     *        infinito per un dato malformato.
     *
     * Memoizzato per id di $organo (per tutta la durata di questa istanza,
     * cioe' di una singola richiesta/esecuzione cron): senza cache, un
     * organo raggiunto piu' volte nella stessa richiesta - radici duplicate
     * restituite da fetchOrganizzazioniByTagIds()/fetchOrganizzazioniByTagPath(),
     * o un organo/ufficio con piu' di un genitore - rifà da capo tutta la
     * query Solr + ricorsione per ogni occorrenza, invece di una volta sola.
     * Verificato su un tenant con dati di test accumulati (bugliano QA, 6201
     * oggetti `organization` per un solo ente, radici/uffici duplicati): la
     * stessa pagina arrivava a ~64.000 query Solr e 65-70 secondi di
     * rendering per singola richiesta, abbastanza da far scadere il timeout
     * di Varnish (503 "Page Unavailable") - la cache qui sotto rende
     * ciascun organo/ufficio costante (una sola volta), qualunque sia il
     * numero di percorsi/radici duplicate che lo raggiungono, senza
     * cambiare l'elenco di uffici restituito per un organo dato (stesso
     * output di prima a dati puliti, dove ogni organo e' raggiunto una sola
     * volta comunque). Non sostituisce $visitedIds: quella guardia resta
     * l'unica protezione per un vero ciclo (A raggiunge se stesso tramite i
     * propri discendenti nello STESSO ramo di ricorsione, dove la cache non
     * puo' ancora aiutare perche' il risultato di A non e' ancora completo).
     */
    private function fetchUfficiFigli(\eZContentObject $organo, array $visitedIds = [])
    {
        $organoId = (int)$organo->attribute('id');
        if (isset($this->ufficiFigliCache[$organoId])) {
            return $this->ufficiFigliCache[$organoId];
        }

        $uffici = [];
        $visitedIds[] = $organoId;

        $figli = $this->fetchFigliDiOrgano($organo);
        // Un'unica ricerca per i responsabili di tutti i figli, non una per ufficio.
        $this->officeDirectory()->preloadResponsabili($figli);

        foreach ($figli as $ufficioObject) {
            if (in_array((int)$ufficioObject->attribute('id'), $visitedIds, true)) {
                continue;
            }

            $uffici[] = $this->buildUfficioRow($ufficioObject);

            // Gerarchia amministrativa reale fino a 3 livelli (Area ->
            // Direzione -> Ufficio, verificato su comune.verona.it): un
            // "ufficio" trovato qui puo' avere a sua volta altri uffici sotto
            // di se'. Lo schema ANAC prevede solo due livelli (Organo ->
            // Ufficio), quindi si appiattiscono tutti sotto lo stesso organo
            // di vertice invece di annidarli.
            foreach ($this->fetchUfficiFigli($ufficioObject, $visitedIds) as $nipote) {
                $uffici[] = $nipote;
            }
        }

        $this->ufficiFigliCache[$organoId] = $uffici;

        return $uffici;
    }

    /**
     * Riga di un ufficio/area (stesso formato per le tabelle degli organi e
     * per l'articolazione degli uffici). Il responsabile va precaricato con
     * preloadResponsabili() quando si costruiscono molte righe insieme.
     */
    private function buildUfficioRow(\eZContentObject $ufficioObject)
    {
        // Una sola volta per struttura e per istanza: la stessa pagina mostra piu'
        // tabelle (organi, articolazione degli uffici) che condividono
        // Art13Serializer::shared().
        $id = (int)$ufficioObject->attribute('id');
        if (isset($this->ufficioRowCache[$id])) {
            return $this->ufficioRowCache[$id];
        }

        $responsabile = $this->officeDirectory()->fetchResponsabile($ufficioObject);

        return $this->ufficioRowCache[$id] = [
            'tipologia' => $responsabile !== null && $responsabile['incaricoDirigenziale'] ? 'Ufficio dirigenziale' : 'Ufficio non dirigenziale',
            'denominazione' => $ufficioObject->attribute('name'),
            'competenze' => $this->plainText($ufficioObject->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE)['main_function']),
            'nominativo' => $responsabile['nominativo'] ?? '',
            'qualifica' => $responsabile['qualifica'] ?? '',
            'contatti' => $this->officeDirectory()->fetchContatti($ufficioObject),
            // Solo per il rendering live (vedi PageArticolazioneUfficiProvider) -
            // MAI esposta nel JSON pubblico: lo schema ANAC dichiara
            // "additionalProperties": false sull'oggetto Ufficio
            // (verificato su art.13-v1.0.schema.json), quindi questa
            // chiave viene rimossa esplicitamente in
            // filtraUfficiValidiPerJsonSchema() prima di json_encode().
            // Il CSV non e' a rischio: toCsvOrganiUffici() legge le
            // colonne una per una per nome, mai l'array intero.
            'url' => $this->resolveUfficioUrl($ufficioObject),
        ];
    }

    /**
     * Articolazione degli uffici (non e' uno schema ANAC): tutte le aree e gli
     * uffici sotto "Struttura amministrativa", una riga per coppia struttura
     * di appartenenza (padre via hold_employment) -> struttura. Le strutture
     * senza padre hanno `struttura`/`competenzeStruttura` vuoti; una struttura
     * con piu' padri compare una volta per padre. Ordine deterministico
     * (struttura, denominazione, id): l'ordine di Solr cambierebbe l'hash del
     * CSV e produrrebbe versioni datate spurie.
     *
     * @return array righe [struttura, competenzeStruttura, tipologia,
     *         denominazione, competenze, nominativo, qualifica, contatti, url]
     */
    public function fetchStruttureAmministrative()
    {
        $childrenByParent = $this->getChildIdsByParent();

        $pairs = [];
        foreach ($childrenByParent as $parentId => $childIds) {
            foreach ($childIds as $childId) {
                $pairs[] = [(int)$parentId, (int)$childId];
            }
        }

        $objects = [];
        $load = function ($id) use (&$objects) {
            if (!array_key_exists($id, $objects)) {
                $object = \eZContentObject::fetch((int)$id);
                $objects[$id] = $object instanceof \eZContentObject ? $object : null;
            }

            return $objects[$id];
        };

        // Un padre non pubblicato (archiviato, cestinato, bozza) non e' una
        // struttura di appartenenza valida: il suo nome non va in un file
        // pubblico. La coppia si scarta; se non resta nessun padre valido, la
        // struttura e' di vertice.
        $validPairs = [];
        $hasValidParent = [];
        foreach ($pairs as list($parentId, $childId)) {
            $parent = $load($parentId);
            if ($parent === null || (int)$parent->attribute('status') !== \eZContentObject::STATUS_PUBLISHED) {
                continue;
            }
            $validPairs[] = [$parentId, $childId];
            $hasValidParent[$childId] = true;
        }
        foreach ($this->amministrativeIds as $id => $position) {
            if (!isset($hasValidParent[$id])) {
                $validPairs[] = [0, (int)$id];
            }
        }
        $pairs = $validPairs;

        foreach ($pairs as $pair) {
            $load($pair[1]);
        }
        $this->officeDirectory()->preloadResponsabili(array_values(array_filter($objects)));

        $parentCache = [];
        $rows = [];
        foreach ($pairs as list($parentId, $childId)) {
            $child = $load($childId);
            if ($child === null) {
                continue;
            }
            if (!isset($parentCache[$parentId])) {
                $parent = $parentId > 0 ? $load($parentId) : null;
                $mainFunction = $parent === null ? null : ($parent->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE)['main_function'] ?? null);
                $parentCache[$parentId] = $parent === null ? ['', ''] : [
                    (string)$parent->attribute('name'),
                    $this->plainText($mainFunction),
                ];
            }
            $rows[] = [
                'struttura' => $parentCache[$parentId][0],
                'competenzeStruttura' => $parentCache[$parentId][1],
                'parentId' => $parentId,
                'childId' => $childId,
            ] + $this->buildUfficioRow($child);
        }

        // Chiavi: struttura, denominazione, id padre, id figlio. strcmp e non
        // <=> sulle stringhe (due nomi numerici verrebbero confrontati come
        // numeri) e id come ultime chiavi: usort in PHP 7.4 non e' stabile e
        // l'ordine di arrivo delle coppie non e' garantito, un ordine che cambia
        // cambierebbe l'hash del CSV e produrrebbe versioni datate spurie.
        usort($rows, function ($a, $b) {
            return strcmp($a['struttura'], $b['struttura'])
                ?: strcmp($a['denominazione'], $b['denominazione'])
                ?: ($a['parentId'] <=> $b['parentId'])
                ?: ($a['childId'] <=> $b['childId']);
        });
        foreach ($rows as &$row) {
            unset($row['childId'], $row['parentId']);
        }
        unset($row);

        return $rows;
    }

    /**
     * CSV "Articolazione degli uffici": come art.13-op/oa ma la prima coppia
     * di colonne e' la struttura di appartenenza invece dell'organo. Non e'
     * un file dello schema ANAC.
     */
    public function toCsvArticolazioneUffici(array $strutture)
    {
        $headers = [
            'DENOMINAZIONE_STRUTTURA_DI_APPARTENENZA', 'COMPETENZE_STRUTTURA_DI_APPARTENENZA',
            'DENOMINAZIONE_UFFICIO_DIRIGENZIALE', 'DENOMINAZIONE_UFFICIO_NON_DIRIGENZIALE',
            'COMPETENZE_UFFICIO', 'NOMINATIVO_DIRIGENTE', 'QUALIFICA_DIRIGENTE',
            'RECAPITO_TELEFONICO', 'POSTA_ELETTRONICA_ORDINARIA', 'POSTA_ELETTRONICA_CERTIFICATA',
        ];
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line($headers)];

        foreach ($strutture as $struttura) {
            $isDirigenziale = $struttura['tipologia'] === 'Ufficio dirigenziale';
            $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line([
                $struttura['struttura'],
                $struttura['competenzeStruttura'],
                $isDirigenziale ? $struttura['denominazione'] : '',
                $isDirigenziale ? '' : $struttura['denominazione'],
                $struttura['competenze'],
                $struttura['nominativo'],
                $struttura['qualifica'],
                $struttura['contatti']['recapitoTelefonico'] ?? '',
                $struttura['contatti']['postaElettronicaOrdinaria'] ?? '',
                $struttura['contatti']['postaElettronicaCertificata'] ?? '',
            ]);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * Lo schema JSON reale (art.13-v1.0.schema.json, scaricato il 2026-09-15)
     * richiede `nominativo`, `qualifica` e `contatti` come obbligatori per
     * ogni ufficio - e `contatti` a sua volta richiede `recapitoTelefonico`
     * + almeno una tra `postaElettronicaOrdinaria`/`postaElettronicaCertificata`
     * (definizione condivisa `Riferimenti` in commons-v1.0.schema.json). Un
     * ufficio senza responsabile configurato o senza contatti completi
     * produrrebbe un JSON non conforme allo schema - si preferisce OMETTERLO
     * dal blocco JSON piuttosto che pubblicare dati non validi, stesso
     * principio gia' usato per il vocabolario di art. 4-bis. **Solo per il
     * JSON**: il CSV non ha questo vincolo (tollera gia' celle vuote, es.
     * QUALIFICA_DIRIGENTE e' sempre vuota per costruzione - vedi sopra), e
     * mostra quindi tutti gli uffici trovati, incompleti o meno.
     */
    private function filtraUfficiValidiPerJsonSchema(array $organi)
    {
        return array_map(function ($organo) {
            $organo['uffici'] = array_values(array_filter($organo['uffici'], function ($ufficio) {
                // "qualifica" e' sempre vuota per costruzione (vedi OfficeDirectory::fetchResponsabile) -
                // non e' un criterio di filtro utile, si controllano solo nominativo/contatti.
                return empty($this->motiviEsclusioneDalJson($ufficio));
            }));
            $organo['uffici'] = array_map([$this, 'sanitizeUfficioPerJsonSchema'], $organo['uffici']);

            // Anche Organo ha "additionalProperties": false: solo le chiavi dello
            // schema (l'url dell'organo serve alla tabella, non al JSON pubblico).
            return [
                'denominazione' => $organo['denominazione'],
                'competenze' => $organo['competenze'],
                'uffici' => $organo['uffici'],
            ];
        }, $organi);
    }

    /**
     * Perche' un ufficio non puo' entrare nel JSON (lo schema ANAC richiede
     * nominativo e contatti completi): elenco vuoto = pubblicabile. Unico
     * criterio, usato sia dal filtro sia dal messaggio per il redattore.
     *
     * @return string[]
     */
    private function motiviEsclusioneDalJson(array $ufficio)
    {
        $motivi = [];
        // "qualifica" e' sempre vuota per costruzione (vedi OfficeDirectory::fetchResponsabile) -
        // non e' un criterio di filtro utile, si controllano solo nominativo/contatti.
        if ($ufficio['nominativo'] === '') {
            $motivi[] = 'manca il responsabile';
        }
        if (!\OpenPABootstrapItalia\Anac\OfficeDirectory::contattiCompletiPerSchema($ufficio['contatti'])) {
            $motivi[] = 'mancano telefono ed email o PEC';
        }
        // completo ma scritto male (due numeri, un interno, due email): farebbe rifiutare tutto il JSON
        if (empty($motivi)) {
            $formato = \OpenPABootstrapItalia\Anac\AnacSchema::rowProblem('art.13', 'Ufficio', $this->sanitizeUfficioPerJsonSchema($ufficio));
            if ($formato !== null) {
                $motivi[] = $formato;
            }
        }

        return $motivi;
    }

    /**
     * Messaggio per il banner del redattore: gli uffici che il JSON ANAC
     * scarta (vedi filtraUfficiValidiPerJsonSchema()) e perche'. Null se
     * nessuno e' escluso. Restano visibili in pagina e nel CSV.
     *
     * @param array $organi stesso formato di fetchOrganiConUffici()
     * @return string|null
     */
    public function messaggioUfficiEsclusiDalJson(array $organi)
    {
        $esclusi = [];
        foreach ($organi as $organo) {
            foreach ($organo['uffici'] as $ufficio) {
                $motivi = $this->motiviEsclusioneDalJson($ufficio);
                if (!empty($motivi)) {
                    $esclusi[] = $organo['denominazione'] . ' > ' . $ufficio['denominazione'] . ' (' . implode('; ', $motivi) . ')';
                }
            }
        }
        if (empty($esclusi)) {
            return null;
        }

        $max = 10;
        $elenco = implode(', ', array_slice($esclusi, 0, $max));
        if (count($esclusi) > $max) {
            $elenco .= ' e altri ' . (count($esclusi) - $max);
        }

        return (count($esclusi) === 1
            ? "Un ufficio non e' stato inserito nel file JSON dell'export ANAC perche' lo schema richiede responsabile e contatti completi e nel formato previsto: "
            : count($esclusi) . " uffici non sono stati inseriti nel file JSON dell'export ANAC perche' lo schema richiede responsabile e contatti completi e nel formato previsto: ")
            . $elenco . ". Restano visibili nella pagina e nel CSV.";
    }

    /**
     * L'oggetto Ufficio dello schema ANAC dichiara "additionalProperties":
     * false (verificato su art.13-v1.0.schema.json) - qualunque chiave
     * aggiunta all'array condiviso con CSV/rendering live (es. 'url', vedi
     * fetchUfficiFigli()) andrebbe altrimenti a finire anche nel JSON
     * pubblico, rendendolo non conforme. Allow-list esplicita delle sole
     * chiavi richieste dallo schema, invece di confidare che nessuno ne
     * aggiunga altre in futuro.
     */
    private function sanitizeUfficioPerJsonSchema(array $ufficio)
    {
        return [
            'tipologia' => $ufficio['tipologia'],
            'denominazione' => $ufficio['denominazione'],
            'competenze' => $ufficio['competenze'],
            'nominativo' => $ufficio['nominativo'],
            'qualifica' => $ufficio['qualifica'],
            // array_intersect_key, non l'array intero: OfficeDirectory::parseContattiMatrix()
            // aggiunge sempre una chiave 'denominazione' a 'contatti' (serve
            // a fetchRiferimentiContatti()/art.13-rif, un CSV che legge le
            // colonne per nome esplicito) - ma qui il valore finisce nel JSON
            // via json_encode(), dove "contatti" e' la definizione condivisa
            // "Riferimenti" dello schema ANAC, additionalProperties: false.
            // Senza questo filtro 'denominazione' viola lo schema (#478,
            // verificato con jsonschemavalidator.net sull'export reale).
            'contatti' => array_intersect_key($ufficio['contatti'], array_flip([
                'recapitoTelefonico',
                'postaElettronicaOrdinaria',
                'postaElettronicaCertificata',
            ])),
        ];
    }

    /**
     * @return string|null url assoluto della pagina dell'ufficio (nodo
     *         principale dell'oggetto `organization`), o null se l'oggetto
     *         non ha un nodo pubblicato (caso limite, non dovrebbe succedere
     *         per un ufficio trovato via Solr).
     */
    private function resolveUfficioUrl(\eZContentObject $ufficioObject)
    {
        $node = $ufficioObject->attribute('main_node');
        if (!$node instanceof \eZContentObjectTreeNode) {
            return null;
        }

        return '/' . $node->attribute('url_alias');
    }

    /**
     * @param int $tagId id numerico della radice del ramo tassonomico, gia'
     *        risolto da resolveTagId(TAG_REMOTE_ID_STRUTTURA_POLITICA o
     *        TAG_REMOTE_ID_STRUTTURA_AMMINISTRATIVA)
     * @return \eZContentObject[]
     *
     * Query Solr diretta (stesso pattern di fetchFigliDiOrgano() sotto):
     * subattr_type___tag_ids____si contiene l'id del tag assegnato piu'
     * tutti i suoi antenati, quindi cercare l'id della radice include
     * qualunque discendente - sostituisce lo scan PHP completo della classe
     * organization che faceva prima questa funzione (poteva esaurire la
     * memoria PHP su un sito con molti oggetti, stesso motivo per cui
     * Art31Serializer::fetchDocumentsByKeys() evita lo scan per `document`).
     *
     * Legge tutti i risultati a blocchi (SolrQueryReader): senza un limite
     * esplicito eZ Find ne restituirebbe solo 10, e un ente con piu' di 10
     * elementi li perderebbe in silenzio.
     */
    private function fetchOrganizzazioniByTagPath($tagId)
    {
        return $this->fetchOrganizzazioniByTagIds([(int)$tagId]);
    }

    /**
     * @param int[] $tagIds almeno uno dei tag (o dei loro discendenti, l'indice
     *        contiene anche gli antenati); elenco vuoto => [] senza query.
     */
    private function fetchOrganizzazioniByTagIds(array $tagIds)
    {
        if (empty($tagIds)) {
            return [];
        }
        $query = 'classes [organization] and raw[subattr_type___tag_ids____si] in [' . implode(',', array_map('intval', $tagIds)) . ']';

        return \OpenPABootstrapItalia\Anac\SolrQueryReader::fetchObjects($query);
    }

    /**
     * @return \eZContentObject[] oggetti "Struttura amministrativa" il cui
     *         hold_employment punta a $organo (uffici figli, un livello) -
     *         query Solr mirata invece di uno scan PHP completo della classe
     *         organization: questo metodo viene chiamato una volta per OGNI
     *         nodo nella ricorsione di fetchUfficiFigli(), quindi uno scan
     *         completo qui si moltiplicherebbe per la profondita' reale
     *         della gerarchia (fino a 3 livelli, Area -> Direzione ->
     *         Ufficio, verificato su comune.verona.it). Campi Solr verificati
     *         su dati reali di dev il 2026-09-23: subattr_type___tag_ids____si
     *         contiene l'id del tag assegnato piu' tutti i suoi antenati
     *         (basta cercare la radice "Struttura amministrativa" per
     *         includere qualunque discendente), submeta_hold_employment___id____si
     *         contiene l'id dell'oggetto puntato da hold_employment.
     *
     * Legge tutti i risultati a blocchi (SolrQueryReader): senza un limite
     * esplicito eZ Find ne restituirebbe solo 10, e un ente con piu' di 10
     * elementi li perderebbe in silenzio.
     */
    private function fetchFigliDiOrgano(\eZContentObject $organo)
    {
        $childIds = $this->getChildIdsByParent()[(int)$organo->attribute('id')] ?? [];

        $children = [];
        foreach ($childIds as $childId) {
            $child = \eZContentObject::fetch((int)$childId);
            if ($child instanceof \eZContentObject) {
                $children[] = $child;
            }
        }

        return $children;
    }

    /**
     * @var array<int,int[]>|null id organo/ufficio padre => id dei figli
     *      (strutture amministrative), costruito una sola volta per istanza
     */
    private $childIdsByParent = null;

    /** @var array<int,int> id => posizione di tutte le organization sotto "Struttura amministrativa" (popolato da getChildIdsByParent()) */
    private $amministrativeIds = [];

    /**
     * Costruisce in UNA volta sola la mappa padre => figli, al posto di una
     * ricerca Solr per ogni organo/ufficio visitato (8 ms l'una: con migliaia
     * di uffici, per tre tabelle live, e' il costo che faceva superare i 60
     * secondi alla pagina "Articolazione degli uffici").
     *
     * Due letture, nessun oggetto eZ caricato:
     * 1. una query Solr che restituisce solo gli id delle organizzazioni
     *    "Struttura amministrativa" (stesso filtro per tag della query
     *    precedente, che per ogni organo aggiungeva il vincolo sul padre);
     * 2. una query SQL sulla tabella delle relazioni per l'attributo
     *    hold_employment (padre di ciascuna organizzazione), sulla versione
     *    corrente.
     * Gli oggetti figlio vengono caricati solo per gli uffici realmente
     * visitati (fetchFigliDiOrgano()), come prima. Ordine dei figli: quello
     * restituito da Solr per le strutture amministrative (lo stesso delle
     * vecchie ricerche per singolo organo).
     */
    private function getChildIdsByParent()
    {
        if ($this->childIdsByParent !== null) {
            return $this->childIdsByParent;
        }

        $this->childIdsByParent = [];

        $amministrativeIds = $this->amministrativeIds = array_flip(\OpenPABootstrapItalia\Anac\SolrQueryReader::fetchIds(
            'classes [organization]'
            . ' and raw[subattr_type___tag_ids____si] in [' . self::resolveTagId(self::TAG_REMOTE_ID_STRUTTURA_AMMINISTRATIVA) . ']',
            \OpenPABootstrapItalia\Anac\SolrQueryReader::PAGE_SIZE,
            ['Limitation' => ['accessWord' => 'yes']]
        ));
        if (empty($amministrativeIds)) {
            return $this->childIdsByParent;
        }

        $attributeId = (int)\eZContentClassAttribute::classAttributeIDByIdentifier('organization/hold_employment');
        if ($attributeId <= 0) {
            return $this->childIdsByParent;
        }

        $rows = \eZDB::instance()->arrayQuery(
            'SELECT DISTINCT l.from_contentobject_id AS child, l.to_contentobject_id AS parent'
            . ' FROM ezcontentobject_link l'
            . ' JOIN ezcontentobject o ON o.id = l.from_contentobject_id AND o.current_version = l.from_contentobject_version'
            . ' WHERE l.contentclassattribute_id = ' . $attributeId . ' AND o.status = 1'
            . ' ORDER BY l.from_contentobject_id'
        );
        foreach ((array)$rows as $row) {
            $child = (int)$row['child'];
            if (isset($amministrativeIds[$child])) {
                $this->childIdsByParent[(int)$row['parent']][] = $child;
            }
        }
        // Stesso ordine che davano le ricerche Solr per singolo organo: quello
        // della lista di id letta sopra (posizione in $amministrativeIds).
        foreach ($this->childIdsByParent as &$childIds) {
            usort($childIds, function ($a, $b) use ($amministrativeIds) {
                return $amministrativeIds[$a] <=> $amministrativeIds[$b];
            });
        }
        unset($childIds);

        return $this->childIdsByParent;
    }

    /**
     * Export `art.13-rif` (Riferimenti e contatti, #478 - vedi CLAUDE.md,
     * "Riferimenti e contatti"). Hardcoded come gli altri fetch di questa
     * classe (fetchOrganizzazioniByTagPath()) - non dipende dal campo
     * `fields` di nessuna pagina: la sorgente e' sempre la stessa alberatura
     * organizzativa di fetchOrganiConUffici()/fetchOrganiAmministrativi(),
     * indipendentemente da quale pagina dichiari `schema_pubblicazione:
     * art.13-rif`.
     *
     * Scope ristretto a `organization` (deciso con Marco il 2026-11-11):
     * `online_contact_point` e' una classe generica riusata anche da
     * event/public_service/place/topic/article/homepage/private_organization/
     * public_person - un contatto di un evento o di una scheda servizio non
     * e' "cui il cittadino possa rivolgersi per qualsiasi richiesta inerente
     * ai compiti istituzionali" (art.13 co.1 lett. d, d.lgs. 33/2013). Una
     * query slegata su tutta la classe (la versione precedente di questo
     * metodo) includeva invece qualunque uso, indipendentemente dal
     * collegamento a un ufficio/organo - comportamento scorretto rispetto
     * alla norma, non solo un problema di performance.
     *
     * Legge i contatti di TUTTE le unita' organizzative (ogni `organization`
     * sotto "Struttura politica" e "Struttura amministrativa", a qualunque
     * livello), con una query piatta: non dipende dagli organi di gestione
     * configurati (Art13Settings) ne' dalla gerarchia hold_employment.
     * Prima partiva dalle radici (organi politici e aree di vertice) e
     * scendeva ai discendenti: un ufficio orfano restava fuori.
     *
     * **Deduplicato per id del CONTATTO (`online_contact_point`), non per id
     * di `organization`** - scelta corretta solo dopo aver verificato
     * l'output su dati reali di dev il 2026-11-11: una prima versione
     * deduplicava per organo, ma piu' organi DIVERSI possono condividere lo
     * stesso contatto (es. un placeholder "Contatti Ufficio Segreteria" non
     * ancora personalizzato, riusato da 6 Aree diverse nei dati di dev) - in
     * quel caso deduplicare per organo produceva 6 righe identiche nella
     * tabella live, una per organo, invece di 1. L'obbligo di legge (art.13
     * co.1 lett. d) e' un "elenco di numeri di telefono/caselle email" -
     * l'unita' dell'elenco e' il CONTATTO, non l'organo che lo referenzia:
     * lo stesso numero/indirizzo non va ripetuto una volta per ogni ufficio
     * che lo usa. Copre comunque anche il caso precedente (stesso organo
     * raggiunto da radici duplicate produce sempre lo stesso contatto,
     * quindi lo stesso id) senza bisogno di un secondo controllo per organo.
     *
     * @return array lista di Riferimenti, uno per ogni `online_contact_point`
     *         distinto raggiunto da un'`organization` (radice o discendente)
     *         - nessun filtro sulla completezza (stessa tolleranza gia' usata
     *         per le celle vuote nel CSV di art.13-op/oa, a differenza del
     *         JSON che invece li scarterebbe - ma qui non esiste un JSON per
     *         questo schema, vedi CLAUDE.md)
     */
    public function fetchRiferimentiContatti()
    {
        $riferimenti = [];
        $visitedContactPointIds = [];

        // Tutte le unita' organizzative (strutture politiche e amministrative,
        // a qualunque livello): una query piatta, senza dipendere dagli organi
        // di gestione configurati ne' dalla gerarchia.
        $unita = $this->fetchOrganizzazioniByTagIds([
            self::resolveTagId(self::TAG_REMOTE_ID_STRUTTURA_POLITICA),
            self::resolveTagId(self::TAG_REMOTE_ID_STRUTTURA_AMMINISTRATIVA),
        ]);

        foreach ($unita as $unitaObject) {
            $this->appendRiferimentoSeNuovo($riferimenti, $visitedContactPointIds, $this->officeDirectory()->fetchContatti($unitaObject));
        }

        return $riferimenti;
    }

    private function appendRiferimentoSeNuovo(array &$riferimenti, array &$visitedContactPointIds, array $contatti)
    {
        if (empty($contatti) || isset($visitedContactPointIds[$contatti['id']])) {
            return;
        }
        $visitedContactPointIds[$contatti['id']] = true;
        $riferimenti[] = $contatti;
    }

    public function toCsvRiferimenti(array $riferimenti = null)
    {
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line(['RECAPITO_TELEFONICO', 'POSTA_ELETTRONICA_ORDINARIA', 'POSTA_ELETTRONICA_CERTIFICATA'])];

        foreach (($riferimenti !== null ? $riferimenti : []) as $riferimento) {
            $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line([
                $riferimento['recapitoTelefonico'] ?? '',
                $riferimento['postaElettronicaOrdinaria'] ?? '',
                $riferimento['postaElettronicaCertificata'] ?? '',
            ]);
        }

        return implode("\n", $lines) . "\n";
    }

    /** @var \OpenPABootstrapItalia\Anac\OfficeDirectory|null */
    private $officeDirectory;

    /**
     * Responsabile e recapiti degli uffici: logica condivisa con gli altri
     * schemi che parlano di uffici (art.35), vedi OfficeDirectory. Un'istanza
     * per serializer, cosi' la cache dei responsabili vale per tutto l'export.
     */
    private function officeDirectory()
    {
        if ($this->officeDirectory === null) {
            $this->officeDirectory = new \OpenPABootstrapItalia\Anac\OfficeDirectory();
        }

        return $this->officeDirectory;
    }

    /**
     * strip_tags() da solo incolla senza spazio il testo di paragrafi/righe
     * consecutivi (verificato su dati reali: "...dipendenti.Le funzioni..."
     * da due <p> distinti, "</p><p>" nell'output_text) e lascia intatti
     * eventuali ritorni a capo gia' presenti nell'output (es. da interruzioni
     * di riga dentro un paragrafo) - questi ultimi rompono il CSV se non
     * quotati (bug segnalato da Federica su cms#478). Si inserisce uno spazio
     * ai confini dei tag di blocco/interruzione riga PRIMA di spogliare i
     * tag, poi si comprime qualunque spazio bianco residuo (spazi multipli,
     * ma anche ritorni a capo gia' nell'output) in un singolo spazio: il
     * risultato e' sempre una stringa su una riga sola.
     */
    private function plainText($attribute)
    {
        if (!$attribute instanceof \eZContentObjectAttribute) {
            return '';
        }

        $content = $attribute->content();
        if ($content instanceof \eZXMLText) {
            $html = $content->attribute('output')->attribute('output_text');
            $html = preg_replace('/<\/(p|div|li|h[1-6])>|<br\s*\/?>/i', ' ', $html);

            return trim(preg_replace('/\s+/u', ' ', strip_tags($html)));
        }

        return trim(preg_replace('/\s+/u', ' ', (string)$content));
    }

    /**
     * @param array|null $organi risultato gia' pronto di fetchOrganiConUffici(),
     *        per evitare di ricalcolarlo se il chiamante lo ha gia' fatto
     *        (es. per l'hash di ExportPublisher::publishWithDates())
     */
    /**
     * @param bool $isC1 quale delle due strutture ANAC usare (chiave root
     *        "orgPubblicheAmministrazioni" o "orgSocietaEdEnti") - va passato
     *        esplicitamente dal chiamante, derivato da quale schema e'
     *        davvero agganciato a una pagina reale (schema_pubblicazione:
     *        art.13-op per C1, art.13-oa per C2). Non derivato qui da una
     *        fonte esterna separata: sarebbe una seconda fonte di verita'
     *        che potrebbe disallinearsi da quale pagina e' realmente
     *        configurata (es. un fork mal configurato) - un solo punto
     *        decide, il chiamante lo passa gia' deciso.
     */
    /**
     * @param string|null $organigramma url gia' risolto (vedi fetchOrganigramma())
     *        - passato gia' pronto dal chiamante, non ricalcolato qui, cosi'
     *        puo' entrare nell'hash di ExportPublisher::publishWithDates()
     *        insieme a $organi: un cambiamento del solo organigramma deve
     *        far scattare una nuova pubblicazione tanto quanto un cambiamento
     *        degli organi.
     */
    public function toJson($dataPrimaPubblicazione, $dataUltimaModifica, array $organi = null, $isC1, $organigramma = null)
    {
        // Verificato sui file di esempio scaricati da ANAC il 2026-09-15: NON
        // esiste un campo "ambitoSoggettivo" esplicito in questo JSON (a
        // differenza di quanto suggeriva l'esempio nella issue #478 - un
        // paraphrase impreciso, non il file reale). L'ambito e' espresso
        // solo dalla chiave usata: "orgPubblicheAmministrazioni" (C1) o
        // "orgSocietaEdEnti" (C2). "organigramma" sta dentro questo blocco,
        // non a livello root, e solo per C1.
        $organi = $organi !== null ? $organi : $this->fetchOrganiConUffici();
        if (empty($organi)) {
            // Lo schema richiede "organi" non vuoto (minItems: 1). Per un
            // comune reale, zero organi (nessun Consiglio/Giunta trovato) e'
            // quasi certamente un bug (query rotta, tag organization.type
            // mancante), non uno stato legittimo - blocca invece di
            // pubblicare un file non conforme (decisione con Marco il
            // 2026-09-15, vedi EmptyExportException).
            throw new \OpenPABootstrapItalia\Anac\EmptyExportException(
                'Nessun organo trovato: lo schema ANAC richiede organi non vuoto, export art.13 (JSON) bloccato'
            );
        }
        $organiBlock = ['organi' => $this->filtraUfficiValidiPerJsonSchema($organi)];

        if ($isC1) {
            $key = 'orgPubblicheAmministrazioni';
            if ($organigramma !== null) {
                $organiBlock['organigramma'] = $organigramma;
            }
        } else {
            $key = 'orgSocietaEdEnti';
        }

        $data = [
            '$schema' => \OpenPABootstrapItalia\Anac\AnacSchema::url('art.13'),
            'intestazione' => [
                'amministrazione' => $this->getAmministrazione(),
                'dataPrimaPubblicazione' => $dataPrimaPubblicazione,
                'dataUltimaModifica' => $dataUltimaModifica,
            ],
            $key => $organiBlock,
        ];

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * L'organigramma (art. 13, co. 1, lett. b, d.lgs. 33/2013 - stesso punto
     * normativo di "Articolazione degli uffici", non un obbligo a se stante)
     * e' un documento pubblicato come figlio della stessa pagina "Articolazione
     * degli uffici": nessun tag o attributo dedicato lo identifica, e' il
     * documento stesso a far fede. Se ne esiste piu' di uno (es. una versione
     * aggiornata caricata senza rimuovere la precedente), vince il piu'
     * recente per data di pubblicazione - stesso principio gia' usato per i
     * duplicati di Art31Serializer.
     *
     * @return string|null url assoluto del file organigramma, o null se nessun documento e' stato pubblicato lì
     */
    public function fetchOrganigramma($rootNodeId)
    {
        if ($rootNodeId === null) {
            return null;
        }

        $query = 'classes [document] subtree [' . (int)$rootNodeId . ']';

        $latestObject = null;
        $latestPublicationTime = null;
        foreach (\OpenPABootstrapItalia\Anac\SolrQueryReader::fetchObjects($query) as $object) {
            $dataMap = $object->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
            $publicationTime = isset($dataMap['publication_start_time']) ? (int)$dataMap['publication_start_time']->toString() : 0;
            if ($latestObject === null || $publicationTime > $latestPublicationTime) {
                $latestObject = $object;
                $latestPublicationTime = $publicationTime;
            }
        }

        if ($latestObject === null) {
            return null;
        }

        return \OpenPABootstrapItalia\Anac\DocumentFileResolver::resolveUrl($latestObject);
    }

    public function toCsvOrganiUffici(array $organi = null)
    {
        $headers = [
            'DENOMINAZIONE_ORGANO', 'COMPETENZE_ORGANO',
            'DENOMINAZIONE_UFFICIO_DIRIGENZIALE', 'DENOMINAZIONE_UFFICIO_NON_DIRIGENZIALE',
            'COMPETENZE_UFFICIO', 'NOMINATIVO_DIRIGENTE', 'QUALIFICA_DIRIGENTE',
            'RECAPITO_TELEFONICO', 'POSTA_ELETTRONICA_ORDINARIA', 'POSTA_ELETTRONICA_CERTIFICATA',
        ];
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line($headers)];

        foreach (($organi !== null ? $organi : $this->fetchOrganiConUffici()) as $organo) {
            foreach ($organo['uffici'] as $ufficio) {
                $isDirigenziale = $ufficio['tipologia'] === 'Ufficio dirigenziale';
                $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line([
                    $organo['denominazione'],
                    $organo['competenze'],
                    $isDirigenziale ? $ufficio['denominazione'] : '',
                    $isDirigenziale ? '' : $ufficio['denominazione'],
                    $ufficio['competenze'],
                    $ufficio['nominativo'],
                    $ufficio['qualifica'],
                    $ufficio['contatti']['recapitoTelefonico'] ?? '',
                    $ufficio['contatti']['postaElettronicaOrdinaria'] ?? '',
                    $ufficio['contatti']['postaElettronicaCertificata'] ?? '',
                ]);
            }
        }

        return implode("\n", $lines) . "\n";
    }
}
