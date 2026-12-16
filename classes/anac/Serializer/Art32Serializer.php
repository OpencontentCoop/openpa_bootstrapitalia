<?php

namespace OpenPABootstrapItalia\Anac\Serializer;

/**
 * art. 32 d.lgs. 33/2013 - Servizi erogati (cms#528, profilo C1; riuso
 * previsto per C2 in cms#570), schema ad adesione volontaria. Quattro file,
 * uno per nodo della sotto-sezione, tutti validi contro lo stesso
 * art.32-v1.0.schema.json (oneOf: ogni file valorizza UN SOLO ramo):
 *
 * - art.32-cs  Carta dei servizi: nessun dataset, URL del file del Documento
 *              piu' recente del nodo (vedi fetchCartaServizi()).
 * - art.32-cc  Costi contabilizzati: dataset `costi_contabilizzati`.
 * - art.32-qs  Servizi in rete: dataset `servizi_in_rete`.
 * - art.32-ca  Class action: dataset `class_action`; nel JSON `classAction`
 *              e' un OGGETTO singolo (la sentenza piu' recente), nel CSV tutte.
 *
 * Verificato sullo schema reale il 2026-12-03: `$schema` obbligatorio,
 * `costiContabilizzati`/`indaginiServiziInRete` con minItems: 1 (dataset vuoto
 * => JSON omesso), anni da 2000 (commons Anno; anche Data accetta solo anni
 * 2xxx-9xxx), Url con pattern ^https?:// e format uri. Ogni toJson*() valida
 * l'output con JsonSchemaValidator prima di restituirlo.
 *
 * Righe con anno (o data sentenza) mancante, non valido o anteriore al 2000:
 * escluse da CSV e JSON e riportate in messaggioRigheEscluse() per il banner
 * del redattore. Le regole su date e anni sono quelle comuni a tutti gli
 * schemi: vedi \OpenPABootstrapItalia\Anac\DateRules.
 */
class Art32Serializer
{
    const SCHEMA_IDENTIFIER_CS = 'art.32-cs';
    const SCHEMA_IDENTIFIER_CC = 'art.32-cc';
    const SCHEMA_IDENTIFIER_QS = 'art.32-qs';
    const SCHEMA_IDENTIFIER_CA = 'art.32-ca';
    const SCHEMA_URL = 'https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/art.32-v1.0.schema.json';
    const SCHEMA_FILENAME = 'art.32-v1.0.schema.json';

    const DATASET_COSTI = 'costi';
    const DATASET_SERVIZI_IN_RETE = 'servizi_in_rete';
    const DATASET_CLASS_ACTION = 'class_action';

    /** @var \eZContentObjectAttribute|null */
    private $costiAttribute;

    /** @var \eZContentObjectAttribute|null */
    private $serviziInReteAttribute;

    /** @var \eZContentObjectAttribute|null */
    private $classActionAttribute;

    /** @var \OpenPABootstrapItalia\Anac\ExcludedRows righe escluse, con ambito = dataset */
    private $excluded;

    /**
     * Tutti nullable: i tre dataset sono installati indipendentemente,
     * ciascuno condizionato all'esistenza della propria pagina (come
     * Art2627Serializer). Il chiamante passa null per il dataset assente.
     */
    public function __construct(
        \eZContentObjectAttribute $costiAttribute = null,
        \eZContentObjectAttribute $serviziInReteAttribute = null,
        \eZContentObjectAttribute $classActionAttribute = null
    ) {
        $this->costiAttribute = $costiAttribute;
        $this->serviziInReteAttribute = $serviziInReteAttribute;
        $this->classActionAttribute = $classActionAttribute;
    }

    private function excluded()
    {
        if ($this->excluded === null) {
            $this->excluded = new \OpenPABootstrapItalia\Anac\ExcludedRows();
        }

        return $this->excluded;
    }

    private function fetchRighe(\eZContentObjectAttribute $attribute = null)
    {
        if ($attribute === null) {
            return [];
        }

        $repository = new \OpendataDatasetSearchableRepository($attribute);
        $total = $repository->countSearchableObjects();

        $rows = [];
        $limit = 200;
        $offset = 0;
        while ($offset < $total) {
            foreach ($repository->fetchSearchableObjectList($limit, $offset) as $searchableObject) {
                $rows[] = $searchableObject->getDataset()->getData();
            }
            $offset += $limit;
        }

        return $rows;
    }

    public function fetchRigheCosti()
    {
        return $this->fetchRighe($this->costiAttribute);
    }

    public function fetchRigheServiziInRete()
    {
        return $this->fetchRighe($this->serviziInReteAttribute);
    }

    public function fetchRigheClassAction()
    {
        return $this->fetchRighe($this->classActionAttribute);
    }

    // ---------------------------------------------------------------
    // Righe escluse (anno o data sentenza mancante, non valido o < 2000)
    // ---------------------------------------------------------------

    /**
     * @param string $dataset self::DATASET_*
     */
    public function hasRighePubblicabili($dataset)
    {
        return !empty($this->righeMappate($dataset));
    }

    /**
     * Messaggio per il banner del redattore, null se non ci sono righe
     * escluse. Valorizzato dopo aver chiamato i metodi toCsv*()/toJson*()
     * (o hasRighePubblicabili()) del dataset.
     *
     * @param string $dataset self::DATASET_*
     */
    public function messaggioRigheEscluse($dataset)
    {
        return $this->excluded()->message($dataset);
    }

    /**
     * Righe mappate e pubblicabili (anno e date validi secondo DateRules), nell'ordine
     * restituito dal repository - NON ordinate: l'ordinamento serve solo al
     * CSV, mai alla scelta della classAction piu' recente (vedi
     * pickClassActionPiuRecente()).
     */
    private function righeMappate($dataset)
    {
        switch ($dataset) {
            case self::DATASET_COSTI:
                $righe = $this->fetchRigheCosti();
                break;
            case self::DATASET_SERVIZI_IN_RETE:
                $righe = $this->fetchRigheServiziInRete();
                break;
            case self::DATASET_CLASS_ACTION:
                $righe = $this->fetchRigheClassAction();
                break;
            default:
                throw new \InvalidArgumentException("Dataset art.32 sconosciuto: $dataset");
        }

        $mappate = [];
        foreach ($righe as $data) {
            $riga = $this->mapRiga($dataset, $data);
            if ($riga !== null) {
                $mappate[] = $riga;
            }
        }

        return $mappate;
    }

    /**
     * @return array|null null se la riga va esclusa (registrata in excluded())
     */
    private function mapRiga($dataset, array $data)
    {
        if ($dataset === self::DATASET_CLASS_ACTION) {
            $numero = trim((string)($data['numero'] ?? ''));
            try {
                $dataSentenza = \OpenPABootstrapItalia\Anac\DateRules::parseData($data['data_sentenza'] ?? '');
            } catch (\OpenPABootstrapItalia\Anac\InvalidDateException $e) {
                $this->excluded()->add($numero !== '' ? $numero : 'senza numero', $e->forField('la data della sentenza'), $dataset);

                return null;
            }

            // Validato su OGNI riga, non solo sulla sentenza piu' recente che
            // finisce nel JSON: anche il CSV deve contenere solo url conformi
            // a commons Url (pattern ^https?:// + format uri, che
            // justinrainbow/json-schema verifica con FILTER_VALIDATE_URL).
            $urlSentenza = trim((string)($data['url_sentenza'] ?? ''));
            if (!preg_match('#^https?://#i', $urlSentenza) || filter_var($urlSentenza, FILTER_VALIDATE_URL) === false) {
                throw new \OpenPABootstrapItalia\Anac\InvalidVocabolarioException(
                    "Link '{$urlSentenza}' non valido per la class action '{$numero}': serve un indirizzo completo che inizi con https://, senza spazi"
                );
            }

            return [
                'oggetto' => trim((string)($data['oggetto'] ?? '')),
                'numero' => $numero,
                'dataSentenza' => $dataSentenza,
                'urlSentenza' => $urlSentenza,
                'misure' => trim((string)($data['misure'] ?? '')),
                'ordine' => \OpenPABootstrapItalia\Anac\DateRules::sortKey($dataSentenza),
            ];
        }

        $rawAnno = trim((string)($data['anno'] ?? ''));
        $campo = $dataset === self::DATASET_COSTI ? 'servizio' : 'oggetto';
        $descrizione = trim((string)($data[$campo] ?? ''));
        try {
            $anno = \OpenPABootstrapItalia\Anac\DateRules::parseAnno($rawAnno);
        } catch (\OpenPABootstrapItalia\Anac\InvalidDateException $e) {
            $this->excluded()->add(
                ($descrizione !== '' ? $descrizione : 'senza ' . $campo) . ' (' . ($rawAnno !== '' ? $rawAnno : 'senza anno') . ')',
                $e->forField("l'anno"),
                $dataset
            );

            return null;
        }

        if ($dataset === self::DATASET_COSTI) {
            return ['anno' => $anno, 'servizio' => $descrizione, 'costi' => trim((string)($data['costi'] ?? ''))];
        }

        return ['anno' => $anno, 'oggetto' => $descrizione];
    }

    /**
     * Ordinamento crescente su $campo con l'indice originale come
     * tie-break: PHP 7.4 usort() non e' stabile (stesso pattern di
     * Art20Serializer::ordinaPerAnno()).
     */
    private static function ordinaPer(array $righe, $campo)
    {
        $indicizzate = array_values($righe);
        if (empty($indicizzate)) {
            return [];
        }
        $indici = array_keys($indicizzate);

        array_multisort(
            array_column($indicizzate, $campo), SORT_ASC, SORT_NUMERIC,
            $indici, SORT_ASC, SORT_NUMERIC,
            $indicizzate
        );

        return $indicizzate;
    }

    private function buildJson(array $ramo, $dataPrimaPubblicazione, $dataUltimaModifica)
    {
        $data = array_merge([
            '$schema' => self::SCHEMA_URL,
            'intestazione' => [
                'amministrazione' => \OpenPABootstrapItalia\Anac\IntestazioneProvider::getAmministrazione(),
                'dataPrimaPubblicazione' => $dataPrimaPubblicazione,
                'dataUltimaModifica' => $dataUltimaModifica,
            ],
        ], $ramo);

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        \OpenPABootstrapItalia\Anac\JsonSchemaValidator::validate(self::SCHEMA_FILENAME, $json);

        return $json;
    }

    private static function csv(array $intestazione, array $righe)
    {
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line($intestazione)];
        foreach ($righe as $riga) {
            $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line($riga);
        }

        return implode("\n", $lines) . "\n";
    }

    // ---------------------------------------------------------------
    // art.32-cc - Costi contabilizzati
    // ---------------------------------------------------------------

    public function toCsvCosti()
    {
        return self::csv(['ANNO', 'SERVIZIO', 'COSTI'], array_map(function ($r) {
            return [$r['anno'], $r['servizio'], $r['costi']];
        }, self::ordinaPer($this->righeMappate(self::DATASET_COSTI), 'anno')));
    }

    /**
     * @return string|null null se nessuna riga pubblicabile (minItems: 1)
     */
    public function toJsonCosti($dataPrimaPubblicazione, $dataUltimaModifica)
    {
        $righe = self::ordinaPer($this->righeMappate(self::DATASET_COSTI), 'anno');
        if (empty($righe)) {
            return null;
        }

        return $this->buildJson(['costiContabilizzati' => $righe], $dataPrimaPubblicazione, $dataUltimaModifica);
    }

    // ---------------------------------------------------------------
    // art.32-qs - Servizi in rete
    // ---------------------------------------------------------------

    public function toCsvServiziInRete()
    {
        return self::csv(['ANNO', 'OGGETTO'], array_map(function ($r) {
            return [$r['anno'], $r['oggetto']];
        }, self::ordinaPer($this->righeMappate(self::DATASET_SERVIZI_IN_RETE), 'anno')));
    }

    /**
     * @return string|null null se nessuna riga pubblicabile (minItems: 1)
     */
    public function toJsonServiziInRete($dataPrimaPubblicazione, $dataUltimaModifica)
    {
        $righe = self::ordinaPer($this->righeMappate(self::DATASET_SERVIZI_IN_RETE), 'anno');
        if (empty($righe)) {
            return null;
        }

        return $this->buildJson(['indaginiServiziInRete' => $righe], $dataPrimaPubblicazione, $dataUltimaModifica);
    }

    // ---------------------------------------------------------------
    // art.32-ca - Class action
    // ---------------------------------------------------------------

    public function toCsvClassAction()
    {
        return self::csv(['OGGETTO', 'NUMERO_SENTENZA', 'DATA_SENTENZA', 'LINK', 'MISURE'], array_map(function ($r) {
            return [$r['oggetto'], $r['numero'], $r['dataSentenza'], $r['urlSentenza'], $r['misure']];
        }, self::ordinaPer($this->righeMappate(self::DATASET_CLASS_ACTION), 'ordine')));
    }

    /**
     * Lo schema ammette UNA sola classAction (oggetto, non array): la
     * sentenza con data piu' recente, a parita' l'ultima nell'ordine del
     * repository (precedente Art20Serializer::pickRigaPiuRecente(), cms#486).
     * Il CSV le riporta tutte.
     *
     * @return string|null null se nessuna riga pubblicabile
     */
    public function toJsonClassAction($dataPrimaPubblicazione, $dataUltimaModifica)
    {
        $scelta = self::pickClassActionPiuRecente($this->righeMappate(self::DATASET_CLASS_ACTION));
        if ($scelta === null) {
            return null;
        }

        $classAction = [
            'oggetto' => $scelta['oggetto'],
            'numero' => $scelta['numero'],
            'dataSentenza' => $scelta['dataSentenza'],
            'urlSentenza' => $scelta['urlSentenza'],
        ];
        if ($scelta['misure'] !== '') {
            $classAction['misure'] = $scelta['misure'];
        }

        return $this->buildJson(['classAction' => $classAction], $dataPrimaPubblicazione, $dataUltimaModifica);
    }

    /**
     * @param array $righe righe mappate NELL'ORDINE DEL REPOSITORY (non ordinate)
     */
    private static function pickClassActionPiuRecente(array $righe)
    {
        $scelta = null;
        foreach ($righe as $riga) {
            if ($scelta === null || $riga['ordine'] >= $scelta['ordine']) {
                $scelta = $riga;
            }
        }

        return $scelta;
    }

    // ---------------------------------------------------------------
    // art.32-cs - Carta dei servizi e standard di qualita'
    // ---------------------------------------------------------------

    /**
     * Documento piu' recente sotto il nodo della carta dei servizi (stessa
     * query di Art13Serializer::fetchOrganigramma(): classe document nel
     * subtree, publication_start_time piu' alto). A parita' di
     * publication_start_time (ezdate, granularita' giorno: caso normale) vince
     * il published piu' alto, poi l'id piu' alto ("il piu' recente inserito"),
     * cosi' la scelta non dipende dall'ordine di rilevanza di Solr.
     *
     * @return array|null ['url' => string, 'fingerprint' => string]; null se nessun documento
     * @throws \OpenPABootstrapItalia\Anac\InvalidVocabolarioException se il documento scelto non ha file, allegati ne' link, o se il suo url non e' un indirizzo http(s) valido (il messaggio nomina il documento)
     */
    public function fetchCartaServizi($rootNodeId)
    {
        if ($rootNodeId === null) {
            return null;
        }

        $query = 'classes [document] subtree [' . (int)$rootNodeId . ']';

        $latest = null;
        $latestKey = null;
        foreach (\OpenPABootstrapItalia\Anac\SolrQueryReader::fetchObjects($query) as $object) {
            $dataMap = $object->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
            $key = [
                isset($dataMap['publication_start_time']) ? (int)$dataMap['publication_start_time']->toString() : 0,
                (int)$object->attribute('published'),
                (int)$object->attribute('id'),
            ];
            if ($latest === null || $key > $latestKey) {
                $latest = $object;
                $latestKey = $key;
            }
        }

        if ($latest === null) {
            return null;
        }

        $resolved = \OpenPABootstrapItalia\Anac\DocumentFileResolver::resolveUrlAndFingerprint($latest);
        if ($resolved === null) {
            throw new \OpenPABootstrapItalia\Anac\InvalidVocabolarioException(
                "Il documento '" . $latest->attribute('name') . "' (carta dei servizi) non ha file, allegati ne' link esterno"
            );
        }

        // Stesso controllo dell'url della class action: senza, un link come
        // "www.ente.it/carta.pdf" lo rifiuterebbe solo la validazione dello
        // schema del JSON, con un messaggio che non dice quale Documento
        // correggere.
        $url = trim((string)$resolved['url']);
        if (!preg_match('#^https?://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new \OpenPABootstrapItalia\Anac\InvalidVocabolarioException(
                "Link '{$url}' non valido nel documento '" . $latest->attribute('name') . "' (carta dei servizi): serve un indirizzo completo che inizi con https://, senza spazi"
            );
        }

        return $resolved;
    }

    public function toCsvCarta($url)
    {
        return self::csv(['LINK'], [[$url]]);
    }

    public function toJsonCarta($url, $dataPrimaPubblicazione, $dataUltimaModifica)
    {
        return $this->buildJson(['urlCartaServiziStandardQualita' => $url], $dataPrimaPubblicazione, $dataUltimaModifica);
    }
}
