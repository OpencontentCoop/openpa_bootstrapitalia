<?php

namespace OpenPABootstrapItalia\Anac\Serializer;

/**
 * art. 39 d.lgs. 33/2013 - Trasparenza dell'attivita' di pianificazione e governo del territorio, schema ad adesione
 * volontaria, solo profilo C1 (cms#531). Schema reale: art.39-v1.0.schema.json (fixture locale in classes/anac/schema).
 *
 * Due sorgenti indipendenti, tre identificativi:
 *
 * - `attiDiGoverno`: righe del dataset `atti_governo_territorio` (classe `dataset`, csv_resource), come
 *   Art2627Serializer. Colonne: tipo_atto, oggetto, data_approvazione, documento (url).
 * - `variantiUrbanistiche`: contenuti `urban_variant` (con le `urban_proposal` e i `document` collegati per
 *   relazione). Una variante e' valida per lo schema solo con delibera di adozione, avviso e delibera di approvazione:
 *   i campi sono obbligatori nel form, quindi non esistono varianti "in corso". Una variante con un documento
 *   collegato senza file (o non pubblico) NON entra nel file e viene segnalata (getErrors()): le altre si
 *   pubblicano comunque.
 *
 * Identificativi: `art.39-piani` (CSV atti), `art.39-varianti` (CSV varianti), `art.39` (JSON con entrambi i
 * blocchi, ciascuno omesso se vuoto - lo schema ha minItems: 1 su entrambi).
 *
 * Ordinamento (Allegato 13: dal piu' recente al piu' risalente): atti per data di approvazione decrescente, varianti
 * per data di adozione decrescente (lo schema non ha una data di approvazione della variante), proposte e atti
 * istruttori per data di pubblicazione del documento decrescente.
 *
 * Logica pura (mapAtto, buildVariante, csv*, buildJson) separata dall'estrazione dei dati da eZ (fetch*,
 * extractVariante): la prima e' testabile senza kernel (tests/test_art39_serializer.php).
 */
class Art39Serializer
{
    const SCHEMA_IDENTIFIER_PIANI = 'art.39-piani';
    const SCHEMA_IDENTIFIER_VARIANTI = 'art.39-varianti';
    const SCHEMA_IDENTIFIER_JSON = 'art.39';
    const SCHEMA_URL = 'https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/art.39-v1.0.schema.json';
    const SCHEMA_FILE = 'art.39-v1.0.schema.json';

    const DATASET_REMOTE_ID = 'atti_governo_territorio';
    const CLASS_VARIANT = 'urban_variant';

    /** anno minimo di commons#/definitions/Data (pattern `([2-9]\d{3})`) */
    const ANNO_MINIMO = 2000;

    /** id dell'ezselection `submission_mode` (classe urban_variant) => valore dell'enum dello schema */
    const MODALITA = [
        1 => 'Trasmissione online (pec)',
        2 => 'A mano e protocollata',
        3 => 'Altro',
    ];

    /** id dell'ezselection `proponent` (classe urban_proposal) => valore dell'enum dello schema ("Societa" senza accento: cosi' lo vuole lo schema) */
    const PROPONENTE = [
        1 => 'Privato cittadino',
        2 => 'Societa',
        3 => 'Impresa',
    ];

    const CSV_HEADER_PIANI = ['TIPO_ATTO', 'OGGETTO', 'DATA_APPROVAZIONE', 'LINK_ATTO'];

    const CSV_HEADER_VARIANTI = [
        'TIPO_ATTO', 'OGGETTO', 'NUMERO', 'DATA_APPROVAZIONE', 'LINK_ATTO',
        'LINK_AVVISO-INVITO_A_PRESENTARE_PROPOSTE', 'MOD_PRESENTAZIONE', 'TERMINE_ULTIMO',
        'SOGGETTO_PROPONENTE', 'OGGETTO_PROPOSTA', 'LINK_PROPOSTA', 'MOTIVAZIONE',
        'LINK_DELIBERA_APPROVAZIONE', 'TIPO_ATTO_ULTERIORE_EVENTUALMENTE_CONNESSO', 'LINK_ATTO_ULTERIORE_EVENTUALMENTE_CONNESSO',
    ];

    /** @var \eZContentObjectAttribute|null */
    private $attiAttribute;

    /** @var string[][] messaggi per il banner del redattore (righe/varianti non pubblicate e motivo), per sorgente */
    private $errors = ['atti' => [], 'varianti' => []];

    /** @var array[]|null cache delle righe del dataset gia' mappate */
    private $attiCache;

    /** @var array[]|null cache delle varianti gia' estratte e costruite */
    private $variantiCache;

    public function __construct(\eZContentObjectAttribute $attiAttribute = null)
    {
        $this->attiAttribute = $attiAttribute;
    }

    /**
     * @param string|null $source 'atti' | 'varianti' | null (entrambe)
     * @return string[] elenco dei problemi trovati (valorizzato dopo aver letto atti/varianti)
     */
    public function getErrors($source = null)
    {
        if ($source !== null) {
            return $this->errors[$source];
        }

        return array_merge($this->errors['atti'], $this->errors['varianti']);
    }

    // ---------------------------------------------------------------
    // Logica pura
    // ---------------------------------------------------------------

    /**
     * Data del dataset: timestamp numerico oppure stringa gg/mm/aaaa.
     */
    public static function normalizeData($raw)
    {
        if (is_numeric($raw) && (int)$raw > 0) {
            return date('d/m/Y', (int)$raw);
        }

        return trim((string)$raw);
    }

    /**
     * @return bool true se $data e' gg/mm/aaaa, esiste davvero e ha anno >= ANNO_MINIMO (commons#/definitions/Data)
     */
    public static function isDataValida($data)
    {
        if (!preg_match('#^(0[1-9]|[12][0-9]|3[01])/(0[1-9]|1[0-2])/([2-9]\d{3})$#', (string)$data, $m)) {
            return false;
        }

        return checkdate((int)$m[2], (int)$m[1], (int)$m[3]) && (int)$m[3] >= self::ANNO_MINIMO;
    }

    /**
     * @return bool true se l'url inizia con http:// o https:// (commons#/definitions/Url)
     */
    public static function isUrlValido($url)
    {
        return (bool)preg_match('#^https?://\S+$#', (string)$url);
    }

    /**
     * Timestamp di una data gg/mm/aaaa (0 se non valida), per ordinare.
     */
    public static function dataTimestamp($data)
    {
        $parts = explode('/', (string)$data);
        if (count($parts) !== 3) {
            return 0;
        }

        return mktime(0, 0, 0, (int)$parts[1], (int)$parts[0], (int)$parts[2]);
    }

    /**
     * Mappa e valida una riga del dataset `atti_governo_territorio`.
     *
     * @return array [riga mappata|null, messaggio d'errore|null]
     */
    public static function mapAtto(array $data)
    {
        $atto = [
            'tipoAtto' => trim((string)($data['tipo_atto'] ?? '')),
            'oggetto' => trim((string)($data['oggetto'] ?? '')),
            'dataApprovazione' => self::normalizeData($data['data_approvazione'] ?? ''),
            'urlDocumento' => trim((string)($data['documento'] ?? '')),
        ];

        $problemi = [];
        if ($atto['tipoAtto'] === '') {
            $problemi[] = 'tipo di atto mancante';
        }
        if ($atto['oggetto'] === '') {
            $problemi[] = 'oggetto mancante';
        }
        if (!self::isDataValida($atto['dataApprovazione'])) {
            $problemi[] = "data di approvazione non valida ('{$atto['dataApprovazione']}', serve gg/mm/aaaa dal " . self::ANNO_MINIMO . ')';
        }
        if (!self::isUrlValido($atto['urlDocumento'])) {
            $problemi[] = "link al documento non valido ('{$atto['urlDocumento']}', deve iniziare con http:// o https://)";
        }

        if (!empty($problemi)) {
            $nome = $atto['oggetto'] !== '' ? $atto['oggetto'] : ($atto['tipoAtto'] !== '' ? $atto['tipoAtto'] : '(senza oggetto)');

            return [null, "Atto di governo del territorio «{$nome}»: " . implode('; ', $problemi) . '. Riga non pubblicata nell\'export ANAC'];
        }

        return [$atto, null];
    }

    /**
     * @param array[] $atti righe gia' mappate da mapAtto()
     * @return array[] ordinate per data di approvazione decrescente (a parita', ordine di inserimento)
     */
    public static function sortAtti(array $atti)
    {
        $indexed = [];
        foreach (array_values($atti) as $i => $atto) {
            $indexed[] = [$i, $atto];
        }
        usort($indexed, function ($a, $b) {
            $cmp = self::dataTimestamp($b[1]['dataApprovazione']) <=> self::dataTimestamp($a[1]['dataApprovazione']);

            return $cmp !== 0 ? $cmp : $a[0] <=> $b[0];
        });

        return array_map(function ($pair) {
            return $pair[1];
        }, $indexed);
    }

    /**
     * Costruisce la variante nella forma del JSON a partire dai dati grezzi gia' estratti.
     *
     * @param array $v [
     *     'tipoAtto', 'oggetto',
     *     'adozione' => ['numero', 'data' (gg/mm/aaaa), 'url'],
     *     'avviso' => ['url', 'modalitaId', 'termine' (gg/mm/aaaa)],
     *     'proposte' => [['proponenteId', 'oggetto', 'url', 'ts']],
     *     'approvazione' => ['motivazione', 'url'],
     *     'atti' => [['tipoAtto', 'oggetto', 'url', 'ts']],
     * ]
     * @return array nella forma VarianteUrbanistica dello schema (proposte e attiIstruttori omessi se vuoti)
     * @throws \InvalidArgumentException se un valore non e' ammesso dallo schema
     */
    public static function buildVariante(array $v)
    {
        if (!isset(self::MODALITA[(int)$v['avviso']['modalitaId']])) {
            throw new \InvalidArgumentException('modalità di presentazione dell\'avviso non valida');
        }
        foreach ([['adozione', 'data'], ['avviso', 'termine']] as $campo) {
            if (!self::isDataValida($v[$campo[0]][$campo[1]])) {
                throw new \InvalidArgumentException("data non valida in '{$campo[0]}' ('{$v[$campo[0]][$campo[1]]}')");
            }
        }

        $variante = [
            'tipoAtto' => trim($v['tipoAtto']),
            'oggetto' => trim($v['oggetto']),
            'deliberaAdozione' => [
                'numero' => trim($v['adozione']['numero']),
                'dataApprovazione' => $v['adozione']['data'],
                'urlDocumento' => $v['adozione']['url'],
            ],
            'avviso' => [
                'urlDocumento' => $v['avviso']['url'],
                'modalita' => self::MODALITA[(int)$v['avviso']['modalitaId']],
                'termine' => $v['avviso']['termine'],
            ],
        ];

        $proposte = self::sortByTsDesc($v['proposte'] ?? []);
        if (!empty($proposte)) {
            $variante['proposte'] = array_map(function ($p) {
                if (!isset(self::PROPONENTE[(int)$p['proponenteId']])) {
                    throw new \InvalidArgumentException('soggetto proponente non valido');
                }

                return [
                    'proponente' => self::PROPONENTE[(int)$p['proponenteId']],
                    'oggetto' => trim($p['oggetto']),
                    'urlDocumento' => $p['url'],
                ];
            }, $proposte);
        }

        $variante['deliberaApprovazione'] = [
            'motivazione' => trim($v['approvazione']['motivazione']),
            'urlDocumento' => $v['approvazione']['url'],
        ];

        $atti = self::sortByTsDesc($v['atti'] ?? []);
        if (!empty($atti)) {
            $variante['attiIstruttori'] = array_map(function ($a) {
                return [
                    'tipoAtto' => trim($a['tipoAtto']),
                    'oggetto' => trim($a['oggetto']),
                    'urlDocumento' => $a['url'],
                ];
            }, $atti);
        }

        return $variante;
    }

    private static function sortByTsDesc(array $items)
    {
        $indexed = [];
        foreach (array_values($items) as $i => $item) {
            $indexed[] = [$i, $item];
        }
        usort($indexed, function ($a, $b) {
            $cmp = (int)($b[1]['ts'] ?? 0) <=> (int)($a[1]['ts'] ?? 0);

            return $cmp !== 0 ? $cmp : $a[0] <=> $b[0];
        });

        return array_map(function ($pair) {
            return $pair[1];
        }, $indexed);
    }

    /**
     * @param array[] $atti righe gia' mappate e ordinate
     */
    public static function csvPiani(array $atti)
    {
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line(self::CSV_HEADER_PIANI)];
        foreach ($atti as $a) {
            $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line([$a['tipoAtto'], $a['oggetto'], $a['dataApprovazione'], $a['urlDocumento']]);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * Una riga per proposta, con i dati della variante ripetuti; l'atto istruttorio i-esimo sulla riga i-esima,
     * righe in piu' se gli atti superano le proposte. Una variante senza proposte ne' atti produce una riga sola.
     *
     * @param array[] $varianti varianti nella forma VarianteUrbanistica (buildVariante())
     */
    public static function csvVarianti(array $varianti)
    {
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line(self::CSV_HEADER_VARIANTI)];
        foreach ($varianti as $v) {
            $proposte = isset($v['proposte']) ? $v['proposte'] : [];
            $atti = isset($v['attiIstruttori']) ? $v['attiIstruttori'] : [];
            $righe = max(count($proposte), count($atti), 1);
            for ($i = 0; $i < $righe; $i++) {
                $p = isset($proposte[$i]) ? $proposte[$i] : null;
                $a = isset($atti[$i]) ? $atti[$i] : null;
                $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line([
                    $v['tipoAtto'], $v['oggetto'],
                    $v['deliberaAdozione']['numero'], $v['deliberaAdozione']['dataApprovazione'], $v['deliberaAdozione']['urlDocumento'],
                    $v['avviso']['urlDocumento'], $v['avviso']['modalita'], $v['avviso']['termine'],
                    $p ? $p['proponente'] : '', $p ? $p['oggetto'] : '', $p ? $p['urlDocumento'] : '',
                    $v['deliberaApprovazione']['motivazione'], $v['deliberaApprovazione']['urlDocumento'],
                    $a ? $a['tipoAtto'] : '', $a ? $a['urlDocumento'] : '',
                ]);
            }
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param array[] $atti righe mappate e ordinate
     * @param array[] $varianti varianti nella forma VarianteUrbanistica, gia' ordinate
     * @param array $amministrazione ['codiceFiscale', 'denominazione'] (IntestazioneProvider::getAmministrazione())
     * @return string|null null se non c'e' nessun dato (lo schema ha minItems: 1 su entrambi i blocchi)
     * @throws \OpenPABootstrapItalia\Anac\InvalidAnacSchemaException se il JSON non e' conforme
     */
    public static function buildJson(array $atti, array $varianti, array $amministrazione, $dataPrimaPubblicazione, $dataUltimaModifica)
    {
        if (empty($atti) && empty($varianti)) {
            return null;
        }

        $data = [
            '$schema' => self::SCHEMA_URL,
            'intestazione' => [
                'amministrazione' => $amministrazione,
                'dataPrimaPubblicazione' => $dataPrimaPubblicazione,
                'dataUltimaModifica' => $dataUltimaModifica,
            ],
        ];
        if (!empty($atti)) {
            $data['attiDiGoverno'] = array_values($atti);
        }
        if (!empty($varianti)) {
            $data['variantiUrbanistiche'] = array_values($varianti);
        }

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        \OpenPABootstrapItalia\Anac\JsonSchemaValidator::validate(self::SCHEMA_FILE, $json);

        return $json;
    }

    // ---------------------------------------------------------------
    // Estrazione dei dati da eZ
    // ---------------------------------------------------------------

    /**
     * Atti di governo del territorio: righe del dataset, mappate, valide e ordinate dal piu' recente.
     * Le righe non valide non entrano nel file e finiscono in getErrors().
     *
     * @return array[]
     */
    public function fetchAtti()
    {
        if ($this->attiCache !== null) {
            return $this->attiCache;
        }
        $atti = [];
        if ($this->attiAttribute !== null) {
            foreach ($this->fetchRigheDataset($this->attiAttribute) as $riga) {
                list($atto, $errore) = self::mapAtto($riga);
                if ($atto !== null) {
                    $atti[] = $atto;
                } else {
                    $this->errors['atti'][] = $errore;
                }
            }
        }

        return $this->attiCache = self::sortAtti($atti);
    }

    private function fetchRigheDataset(\eZContentObjectAttribute $attribute)
    {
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

    /**
     * Varianti urbanistiche pubbliche e valide, ordinate per data di adozione decrescente, nella forma
     * VarianteUrbanistica. Una variante con un problema (documento senza file o non pubblico, valore non valido)
     * non entra nel file e finisce in getErrors().
     *
     * @return array[]
     */
    public function fetchVarianti()
    {
        if ($this->variantiCache !== null) {
            return $this->variantiCache;
        }

        $costruite = [];
        $nodes = \eZContentObjectTreeNode::subTreeByNodeID([
            'ClassFilterType' => 'include',
            'ClassFilterArray' => [self::CLASS_VARIANT],
            'Limitation' => [],
            'IgnoreVisibility' => true,
            'AsObject' => true,
            'SortBy' => ['node_id', true],
        ], 1);
        foreach ((array)$nodes as $node) {
            $object = $node->object();
            if (!$object instanceof \eZContentObject
                || (int)$node->attribute('node_id') !== (int)$object->attribute('main_node_id')
                || (int)$object->attribute('status') !== \eZContentObject::STATUS_PUBLISHED
                || !\OpenPABootstrapItalia\Anac\DatasetVisibility::isPublic($object)) {
                continue;
            }
            $nome = trim((string)$object->attribute('name'));
            try {
                $raw = $this->extractVariante($object);
                $costruite[] = [
                    'adozioneTs' => self::dataTimestamp($raw['adozione']['data']),
                    'variante' => self::buildVariante($raw),
                ];
            } catch (\InvalidArgumentException $e) {
                $this->errors['varianti'][] = "Variante urbanistica «{$nome}»: " . $e->getMessage() . '. Variante non pubblicata nell\'export ANAC';
            }
        }

        usort($costruite, function ($a, $b) {
            return $b['adozioneTs'] <=> $a['adozioneTs'];
        });

        return $this->variantiCache = array_map(function ($c) {
            return $c['variante'];
        }, $costruite);
    }

    /**
     * @return array dati grezzi della variante, nella forma attesa da buildVariante()
     * @throws \InvalidArgumentException con il motivo, se manca qualcosa o un documento non e' pubblicabile
     */
    public function extractVariante(\eZContentObject $object)
    {
        $dataMap = $object->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);

        $text = function ($identifier) use ($dataMap) {
            return isset($dataMap[$identifier]) ? trim((string)$dataMap[$identifier]->toString()) : '';
        };
        $date = function ($identifier) use ($dataMap) {
            if (!isset($dataMap[$identifier]) || (int)$dataMap[$identifier]->attribute('data_int') <= 0) {
                return '';
            }

            return date('d/m/Y', (int)$dataMap[$identifier]->attribute('data_int'));
        };
        $selected = function ($identifier) use ($dataMap) {
            if (!isset($dataMap[$identifier])) {
                return 0;
            }
            $content = $dataMap[$identifier]->content();

            return is_array($content) && !empty($content) ? (int)reset($content) : 0;
        };

        foreach (['act_type' => 'tipologia di atto', 'subject' => 'oggetto', 'adoption_number' => 'numero della delibera di adozione', 'approval_reason' => 'motivazione della scelta'] as $identifier => $label) {
            if ($text($identifier) === '') {
                throw new \InvalidArgumentException("manca {$label}");
            }
        }

        $adozioneDoc = $this->singleDocument($dataMap, 'adoption_document', 'delibera di adozione');
        $avvisoDoc = $this->singleDocument($dataMap, 'notice_document', 'avviso');
        $approvazioneDoc = $this->singleDocument($dataMap, 'approval_document', 'delibera di approvazione definitiva');

        $proposte = [];
        foreach ($this->relatedObjects($dataMap, 'proposals') as $proposal) {
            $pMap = $proposal->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
            $pNome = trim((string)$proposal->attribute('name'));
            if (!\OpenPABootstrapItalia\Anac\DatasetVisibility::isPublic($proposal)) {
                throw new \InvalidArgumentException("la proposta «{$pNome}» non è pubblica");
            }
            $pDocument = $this->singleDocument($pMap, 'document', "documento della proposta «{$pNome}»");
            $proponenteContent = isset($pMap['proponent']) ? $pMap['proponent']->content() : [];
            $proposte[] = [
                'proponenteId' => is_array($proponenteContent) && !empty($proponenteContent) ? (int)reset($proponenteContent) : 0,
                'oggetto' => isset($pMap['subject']) ? trim((string)$pMap['subject']->toString()) : '',
                'url' => $pDocument['url'],
                'ts' => $pDocument['ts'],
            ];
        }

        $atti = [];
        foreach ($this->relatedObjects($dataMap, 'preparatory_acts') as $doc) {
            $info = $this->documentInfo($doc, 'atto istruttorio');
            $atti[] = [
                'tipoAtto' => $info['type'] !== '' ? $info['type'] : 'Atto istruttorio',
                'oggetto' => $info['name'],
                'url' => $info['url'],
                'ts' => $info['ts'],
            ];
        }

        return [
            'tipoAtto' => $text('act_type'),
            'oggetto' => $text('subject'),
            'adozione' => ['numero' => $text('adoption_number'), 'data' => $date('adoption_date'), 'url' => $adozioneDoc['url']],
            'avviso' => ['url' => $avvisoDoc['url'], 'modalitaId' => $selected('submission_mode'), 'termine' => $date('submission_deadline')],
            'proposte' => $proposte,
            'approvazione' => ['motivazione' => $text('approval_reason'), 'url' => $approvazioneDoc['url']],
            'atti' => $atti,
        ];
    }

    /**
     * @return \eZContentObject[] oggetti collegati dall'attributo relazione, nell'ordine di priorita'
     */
    private function relatedObjects(array $dataMap, $identifier)
    {
        if (!isset($dataMap[$identifier])) {
            return [];
        }
        $content = $dataMap[$identifier]->content();
        $objects = [];
        if (is_array($content) && isset($content['relation_list'])) {
            foreach ($content['relation_list'] as $relation) {
                $related = \eZContentObject::fetch((int)$relation['contentobject_id']);
                if ($related instanceof \eZContentObject) {
                    $objects[] = $related;
                }
            }
        }

        return $objects;
    }

    private function singleDocument(array $dataMap, $identifier, $label)
    {
        $objects = $this->relatedObjects($dataMap, $identifier);
        if (empty($objects)) {
            throw new \InvalidArgumentException("manca il documento: {$label}");
        }

        return $this->documentInfo($objects[0], $label);
    }

    /**
     * @return array ['name', 'url', 'type' (document_type), 'ts' (publication_start_time)]
     * @throws \InvalidArgumentException se il documento non e' pubblico o non ha un file allegato
     */
    private function documentInfo(\eZContentObject $document, $label)
    {
        $name = trim((string)$document->attribute('name'));
        if (!\OpenPABootstrapItalia\Anac\DatasetVisibility::isPublic($document)) {
            throw new \InvalidArgumentException("il documento «{$name}» ({$label}) non è pubblico");
        }
        $url = \OpenPABootstrapItalia\Anac\DocumentFileResolver::resolveUrl($document);
        if ($url === null || !self::isUrlValido($url)) {
            throw new \InvalidArgumentException("il documento «{$name}» ({$label}) non ha un file allegato");
        }

        $dataMap = $document->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
        $type = '';
        if (isset($dataMap['document_type'])) {
            $tags = $dataMap['document_type']->content();
            if ($tags instanceof \eZTags) {
                foreach ($tags->attribute('tags') as $tag) {
                    $type = trim((string)$tag->attribute('keyword'));
                    break;
                }
            }
        }
        $ts = isset($dataMap['publication_start_time']) ? (int)$dataMap['publication_start_time']->toString() : 0;

        return ['name' => $name, 'url' => $url, 'type' => $type, 'ts' => $ts];
    }

    // ---------------------------------------------------------------
    // Output
    // ---------------------------------------------------------------

    public function toCsvPiani()
    {
        return self::csvPiani($this->fetchAtti());
    }

    public function toCsvVarianti()
    {
        return self::csvVarianti($this->fetchVarianti());
    }

    /**
     * @return string|null null se non c'e' nessun atto ne' nessuna variante (il JSON va omesso)
     */
    public function toJson($dataPrimaPubblicazione, $dataUltimaModifica)
    {
        return self::buildJson(
            $this->fetchAtti(),
            $this->fetchVarianti(),
            \OpenPABootstrapItalia\Anac\IntestazioneProvider::getAmministrazione(),
            $dataPrimaPubblicazione,
            $dataUltimaModifica
        );
    }

    /**
     * Quante varianti pubbliche esistono, senza caricare documenti e proposte (controllo leggero per la pagina:
     * non valida le varianti, a differenza di fetchVarianti()).
     *
     * @return int
     */
    public static function countVariantiPubbliche()
    {
        $count = 0;
        $nodes = \eZContentObjectTreeNode::subTreeByNodeID([
            'ClassFilterType' => 'include',
            'ClassFilterArray' => [self::CLASS_VARIANT],
            'Limitation' => [],
            'IgnoreVisibility' => true,
            'AsObject' => true,
        ], 1);
        foreach ((array)$nodes as $node) {
            $object = $node->object();
            if ($object instanceof \eZContentObject
                && (int)$node->attribute('node_id') === (int)$object->attribute('main_node_id')
                && (int)$object->attribute('status') === \eZContentObject::STATUS_PUBLISHED
                && \OpenPABootstrapItalia\Anac\DatasetVisibility::isPublic($object)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return bool true se c'e' almeno un dato pubblicabile (atti o varianti)
     */
    public function hasData()
    {
        return !empty($this->fetchAtti()) || !empty($this->fetchVarianti());
    }
}
