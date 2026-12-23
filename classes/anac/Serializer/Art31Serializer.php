<?php

namespace OpenPABootstrapItalia\Anac\Serializer;

/**
 * Export art. 31 (#477): tre coppie CSV+JSON indipendenti, una per
 * sottosezione (OIV, Organi di revisione, Corte dei conti) - nessun JSON
 * "file unico" condiviso (corretto 2026-10-21: un JSON con tutte e tre le
 * sezioni insieme, pubblicato sulla pagina genitore, non e' conforme - la
 * guida online ANAC pubblica tre file di esempio JSON separati, uno per
 * sottosezione, con solo la propria chiave valorizzata - verificato
 * scaricando i tre esempi reali, non deducibile dal solo schema tecnico
 * generico che le dichiara tutte opzionali).
 *
 * Meccanismo di esposizione volutamente NON unificato tra le tre
 * sottosezioni (decisione 2026-09-15, vedi classes/anac/CLAUDE.md): OIV e
 * Organi di revisione sono contenuti editoriali reali (classe `document`,
 * filtrati per tag `document_type` - installer/classes/document.yml,
 * installer/tagtree_csv/documenti.csv, ramo "Documenti di rilievo
 * dell'organismo di controllo"), mentre Corte dei conti e' un dataset
 * tabellare gia' costruito per #475 (stesso pattern di Art4BisSerializer).
 *
 * Struttura JSON verificata scaricando lo schema reale il 2026-09-15:
 * https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/art.31-v1.0.schema.json
 * (vedi classes/anac/CLAUDE.md, "Fonte di verita'") - non dedurla da
 * riassunti della pagina guida.
 */
class Art31Serializer
{
    const SCHEMA_IDENTIFIER_OIV = 'art.31-oiv';
    const SCHEMA_IDENTIFIER_OR = 'art.31-or';
    const SCHEMA_IDENTIFIER_CC = 'art.31-cc';


    const KEY_VALIDAZIONE_PERFORMANCE = 'validazioneRelazioneSullaPerformance';
    const KEY_RELAZIONE_SISTEMA_VALUTAZIONE = 'relazioneSistemaDiValutazione';
    const KEY_ALTRI_ATTI_ORGANISMO = 'altriAttiOrganismoAnalogo';
    const KEY_RELAZIONE_BILANCIO_PREVISIONE = 'relazioneBilancioDiPrevisione';
    const KEY_RELAZIONE_CONTO_CONSUNTIVO = 'relazioneContoConsuntivo';

    const OIV_KEYS = [
        self::KEY_VALIDAZIONE_PERFORMANCE,
        self::KEY_RELAZIONE_SISTEMA_VALUTAZIONE,
        self::KEY_ALTRI_ATTI_ORGANISMO,
    ];

    const OR_KEYS = [
        self::KEY_RELAZIONE_BILANCIO_PREVISIONE,
        self::KEY_RELAZIONE_CONTO_CONSUNTIVO,
    ];

    /** remote_id del tag document_type, ramo "Documenti di rilievo dell'organismo di controllo" (installer/tagtree_csv/documenti.csv) => chiave ANAC. Remote id <= 32 caratteri, convenzione del file. */
    const TAG_REMOTE_ID_TO_KEY = [
        'anac_doctype_valid_relaz_perf' => self::KEY_VALIDAZIONE_PERFORMANCE,
        'anac_doctype_relaz_sist_valut' => self::KEY_RELAZIONE_SISTEMA_VALUTAZIONE,
        'anac_doctype_altri_atti_organ' => self::KEY_ALTRI_ATTI_ORGANISMO,
        'anac_doctype_relaz_bil_previs' => self::KEY_RELAZIONE_BILANCIO_PREVISIONE,
        'anac_doctype_relaz_conto_cons' => self::KEY_RELAZIONE_CONTO_CONSUNTIVO,
    ];

    /**
     * TIPO_DOCUMENTO per il CSV (dalla tabella nella issue #477). Per
     * "altriAttiOrganismoAnalogo" non c'e' una stringa fissa: si usa il
     * titolo del documento stesso (vedi mapDocumentoToCsvRow()).
     */
    const TIPO_DOCUMENTO_CSV = [
        self::KEY_VALIDAZIONE_PERFORMANCE => 'Documento di validazione della Relazione sulla Performance',
        self::KEY_RELAZIONE_SISTEMA_VALUTAZIONE => "Relazione sul funzionamento complessivo del Sistema di valutazione, trasparenza e integrità dei controlli interni",
        self::KEY_RELAZIONE_BILANCIO_PREVISIONE => 'Relazione amministrativa e contabile al bilancio di previsione o budget e alle relative variazioni',
        self::KEY_RELAZIONE_CONTO_CONSUNTIVO => 'Relazioni amministrativa e contabile al conto consuntivo o al bilancio di esercizio',
    ];

    /**
     * Vocabolario reale (schema JSON, definizione OggettoRilievoCorteDeiConti):
     * "Attivita'" con l'apostrofo, non "Attività" con l'accento - verificato
     * anche sulla tabella campi della guida online, coincide.
     */
    const OGGETTO_AMMESSI = ["Organizzazione", "Attivita'", 'Entrambe'];

    private $amministrazione;

    /** @var \eZContentObjectAttribute|null attributo csv_resource del dataset "Rilievi della Corte dei conti" (remote_id corte_dei_conti) */
    private $corteDeiContiAttribute;

    /**
     * Nullable: non serve per fetchDocumentsByKeys()/getAttiOrganiDi...()/
     * toCsvOiv()/toCsvOr() (OIV/Organi di revisione, classe document) - solo
     * per fetchRilieviGrezzi()/getRilieviCorteDeiConti()/toCsvCc() (Corte dei
     * conti, dataset). Un chiamante che usa il serializer solo per OIV/
     * Organi di revisione (es. il rendering live, PageArt31DocumentiProvider)
     * non deve risolvere/passare un attributo che non gli serve.
     */
    /** @var array|null rilievi mappati (memo per CSV e JSON) */
    private $rilieviMappati;

    /** @var \OpenPABootstrapItalia\Anac\ExcludedRows|null */
    private $excluded;

    public function __construct(\eZContentObjectAttribute $corteDeiContiAttribute = null, array $amministrazione = null)
    {
        $this->corteDeiContiAttribute = $corteDeiContiAttribute;
        $this->amministrazione = $amministrazione;
    }

    /**
     * Lazy: non serve per fetchDocumentsByKeys()/getAttiOrganiDi.../
     * getRilieviCorteDeiConti() (dati grezzi), solo per buildJson() -
     * calcolarlo sempre eager romperebbe con MissingCodiceFiscaleException
     * anche usando il serializer solo per leggere i dati grezzi.
     */
    private function getAmministrazione()
    {
        if ($this->amministrazione === null) {
            $this->amministrazione = \OpenPABootstrapItalia\Anac\IntestazioneProvider::getAmministrazione();
        }

        return $this->amministrazione;
    }

    // ==================== OIV / Organi di revisione (classe document) ====================

    /**
     * @param string[] $keys sottoinsieme di OIV_KEYS o OR_KEYS
     * @return \eZContentObject[][] chiave ANAC => lista di document object con quel document_type
     *
     * Query Solr mirata sul campo eztags indicizzato per `document_type`
     * (`subattr_document_type___tag_ids____si`, convenzione di naming di
     * ezfSolrDocumentFieldeZTags::generateSubattributeFieldName), NON uno
     * scan PHP di tutta la classe `document`. Un sito reale puo'
     * avere decine di migliaia di documenti: uno scan completo
     * (`fetchSameClassList` + `dataMap()` per ognuno) esaurisce la memoria
     * PHP e manda in crash l'intero cron - verificato in produzione (QA
     * Bugliano, Fatal error: Allowed memory size exhausted) prima di questo
     * fix. La query filtra lato Solr sui soli id di tag richiesti: il costo
     * cresce con quanti documenti sono TAGGATI, non con quanti documenti
     * esistono sul sito.
     *
     * Query sempre hardcoded qui, come Art13Serializer::fetchRiferimentiContatti()
     * per art.13-rif - non dipende mai dal campo `fields` di nessuna pagina
     * (deciso da Marco il 2026-10-30, corregge una decisione precedente del
     * 2026-09-22 che condivideva la query con la "rappresentazione" della
     * pagina: quella scelta limitava la ricerca al solo sottoalbero della
     * pagina stessa quando il `fields` non specificava `parent:`, escludendo
     * i documenti OIV/Organi di revisione pubblicati altrove sul sito -
     * stesso principio di art.13-rif, un documento con questo tag va trovato
     * ovunque sia, non solo sotto la pagina che lo esporta). Subtree
     * `[NodeSettings]RootNode`, come fetchRiferimentiContatti().
     */
    public function fetchDocumentsByKeys(array $keys)
    {
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = [];
        }

        $tagIds = [];
        foreach (self::TAG_REMOTE_ID_TO_KEY as $remoteId => $key) {
            if (!in_array($key, $keys, true)) {
                continue;
            }
            $tag = \eZTagsObject::fetchByRemoteID($remoteId);
            if ($tag instanceof \eZTagsObject) {
                $tagIds[] = (int)$tag->attribute('id');
            }
        }

        if (empty($tagIds)) {
            return $result;
        }

        $rootNodeId = (int)\eZINI::instance('content.ini')->variable('NodeSettings', 'RootNode');
        $query = 'classes [document] and raw[subattr_document_type___tag_ids____si] in [' . implode(',', $tagIds) . '] and subtree [' . $rootNodeId . ']';
        // Lettura completa a blocchi (senza il limite di 10 risultati di
        // default di eZ Find): vedi SolrQueryReader.
        foreach (\OpenPABootstrapItalia\Anac\SolrQueryReader::fetchObjects($query) as $object) {
            $dataMap = $object->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
            if (!isset($dataMap['document_type'])) {
                continue;
            }

            /** @var \eZTags $tags */
            $tags = $dataMap['document_type']->content();
            if (!$tags instanceof \eZTags) {
                continue;
            }

            foreach ($tags->attribute('tags') as $tag) {
                $remoteId = $tag->attribute('remote_id');
                if (!isset(self::TAG_REMOTE_ID_TO_KEY[$remoteId])) {
                    continue;
                }
                $key = self::TAG_REMOTE_ID_TO_KEY[$remoteId];
                if (in_array($key, $keys, true)) {
                    $result[$key][] = $object;
                }
                break;
            }
        }

        return $result;
    }

    /**
     * Pubblico (non solo uso interno): PageArt31DocumentiProvider lo riusa
     * per il rendering live, stessa risoluzione url gia' usata da
     * toCsvDocumenti()/buildDatiIdentificativiBlock() - un solo punto
     * decide come risolvere l'url di un documento, qualunque sia la
     * presentazione (CSV, JSON, tabella live).
     *
     * @return string|null url assoluta https del file allegato, o null se il documento non ha un file
     */
    public function fetchDocumentUrl(\eZContentObject $object)
    {
        return \OpenPABootstrapItalia\Anac\DocumentFileResolver::resolveUrl($object);
    }

    /**
     * Pubblico per lo stesso motivo di fetchDocumentUrl() sopra.
     *
     * @return string|null data di pubblicazione in formato gg/mm/aaaa, o null se non impostata
     */
    public function fetchPublicationDate(\eZContentObject $object)
    {
        $dataMap = $object->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE);
        if (!isset($dataMap['publication_start_time'])) {
            return null;
        }
        $timestamp = (int)$dataMap['publication_start_time']->toString();

        return $timestamp > 0 ? date('d/m/Y', $timestamp) : null;
    }

    /**
     * "Il documento piu' recente per chiave" - decisione 2026-09-15 (vedi
     * classes/anac/CLAUDE.md): se piu' documenti hanno lo stesso tag
     * document_type (ramo "Documenti di rilievo dell'organismo di
     * controllo"), nel JSON si tiene solo il piu' recente per data di
     * pubblicazione. Lo storico non si perde: resta nei file datati
     * immutabili di ExportPublisher.
     *
     * @param array|null $documentsByKey risultato gia' calcolato di fetchDocumentsByKeys($keys), per evitare
     *        di ripetere lo scan della classe document quando lo stesso set serve sia per il CSV che per il JSON
     *        (vedi cronjobs/anac_export.php)
     * @return array chiave ANAC => ['dataPubblicazione' => ..., 'documento' => ...] (solo le chiavi con almeno un documento valido)
     */
    private function buildDatiIdentificativiBlock(array $keys, array $documentsByKey = null)
    {
        $documentsByKey = $documentsByKey !== null ? $documentsByKey : $this->fetchDocumentsByKeys($keys);
        $block = [];

        foreach ($keys as $key) {
            $latest = null;
            $latestTimestamp = -1;
            foreach ($documentsByKey[$key] as $object) {
                $timestamp = (int)$object->fetchDataMap(false, \SchemaPubblicazioneLookup::EXPORT_LANGUAGE)['publication_start_time']->toString();
                if ($timestamp > $latestTimestamp) {
                    $latestTimestamp = $timestamp;
                    $latest = $object;
                }
            }

            if ($latest === null) {
                continue;
            }

            $url = $this->fetchDocumentUrl($latest);
            $date = $this->fetchPublicationDate($latest);
            if ($url === null || $date === null) {
                // dati incompleti (nessun file allegato o nessuna data di
                // pubblicazione): omesso, non pubblicato come non valido -
                // stesso principio di Art13Serializer.
                continue;
            }

            $block[$key] = [
                'dataPubblicazione' => $date,
                'documento' => $url,
            ];
        }

        return $block;
    }

    public function getAttiOrganiDiValutazione(array $documentsByKey = null)
    {
        return $this->buildDatiIdentificativiBlock(self::OIV_KEYS, $documentsByKey);
    }

    /**
     * Lo schema ANAC richiede la relazione al bilancio di previsione: senza, il JSON non si puo' scrivere
     * (il CSV si pubblica con quello che c'e').
     *
     * @param array $attiOr risultato di getAttiOrganiDiRevisione()
     * @return string|null avviso per il redattore
     */
    public function messaggioOrSenzaJson(array $attiOr)
    {
        if (empty($attiOr) || isset($attiOr[self::KEY_RELAZIONE_BILANCIO_PREVISIONE])) {
            return null;
        }

        return "Il file JSON degli organi di revisione non e' stato pubblicato: manca la relazione al bilancio di previsione"
            . " (o il suo file o la data di pubblicazione), richiesta dallo schema ANAC. Il CSV e' pubblicato.";
    }

    public function getAttiOrganiDiRevisione(array $documentsByKey = null)
    {
        return $this->buildDatiIdentificativiBlock(self::OR_KEYS, $documentsByKey);
    }

    private function toCsvDocumenti(array $keys, array $documentsByKey = null)
    {
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line(['TIPO_DOCUMENTO', 'DATA_PUBBLICAZIONE', 'DOCUMENTO'])];

        $documentsByKey = $documentsByKey !== null ? $documentsByKey : $this->fetchDocumentsByKeys($keys);
        foreach ($keys as $key) {
            foreach ($documentsByKey[$key] as $object) {
                $url = $this->fetchDocumentUrl($object);
                $date = $this->fetchPublicationDate($object);
                if ($url === null || $date === null) {
                    continue;
                }
                $tipoDocumento = isset(self::TIPO_DOCUMENTO_CSV[$key]) ? self::TIPO_DOCUMENTO_CSV[$key] : trim($object->attribute('name'));
                $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line([$tipoDocumento, $date, $url]);
            }
        }

        return implode("\n", $lines) . "\n";
    }

    public function toCsvOiv(array $documentsByKey = null)
    {
        return $this->toCsvDocumenti(self::OIV_KEYS, $documentsByKey);
    }

    public function toCsvOr(array $documentsByKey = null)
    {
        return $this->toCsvDocumenti(self::OR_KEYS, $documentsByKey);
    }

    // ==================== Corte dei conti (dataset) ====================

    /**
     * @return array righe grezze del dataset "Rilievi della Corte dei conti"
     */
    public function fetchRilieviGrezzi()
    {
        $repository = new \OpendataDatasetSearchableRepository($this->corteDeiContiAttribute);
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

    public function mapRilievo(array $data)
    {
        return [
            'dataPubblicazione' => \OpenPABootstrapItalia\Anac\DateRules::parseData(isset($data['data_di_pubblicazione']) ? $data['data_di_pubblicazione'] : ''),
            'oggetto' => $this->normalizeOggetto($data['oggetto']),
            'documento' => trim($data['documento']),
        ];
    }

    /**
     * Rilievi mappati, calcolati una sola volta (CSV e JSON lavorano sullo stesso insieme). Un rilievo con la data di
     * pubblicazione non valida (DateRules) non entra nei file e si segnala con messaggioRigheEscluse(); un oggetto
     * fuori vocabolario fa invece fallire lo schema.
     *
     * @return array[]
     */
    private function rilievi()
    {
        if ($this->rilieviMappati !== null) {
            return $this->rilieviMappati;
        }

        $mappati = [];
        foreach ($this->fetchRilieviGrezzi() as $raw) {
            try {
                $mappati[] = $this->mapRilievo($raw);
            } catch (\OpenPABootstrapItalia\Anac\InvalidDateException $e) {
                $oggetto = trim((string)(isset($raw['oggetto']) ? $raw['oggetto'] : ''));
                $this->excluded()->add($oggetto !== '' ? $oggetto : 'senza oggetto', $e->forField('la data di pubblicazione'));
            }
        }

        return $this->rilieviMappati = $mappati;
    }

    /**
     * Messaggio per il banner del redattore, null se non ci sono rilievi esclusi.
     */
    public function messaggioRigheEscluse()
    {
        $this->rilievi();

        return $this->excluded()->message();
    }

    private function excluded()
    {
        if ($this->excluded === null) {
            $this->excluded = new \OpenPABootstrapItalia\Anac\ExcludedRows('voce', 'voci');
        }

        return $this->excluded;
    }

    /**
     * Confronto tollerante ad accento vs apostrofo ("Attività" scritta dal
     * redattore vs "Attivita'" richiesta dallo schema) - normalizza entrambi
     * i lati rimuovendo accenti e apostrofi prima di confrontare, ma
     * restituisce sempre la stringa canonica esatta dello schema.
     */
    private function normalizeOggetto($raw)
    {
        $normalized = $this->stripAccentiEApostrofi(mb_strtolower(trim((string)$raw), 'UTF-8'));

        foreach (self::OGGETTO_AMMESSI as $valoreCanonico) {
            if ($normalized === $this->stripAccentiEApostrofi(mb_strtolower($valoreCanonico, 'UTF-8'))) {
                return $valoreCanonico;
            }
        }

        throw new \OpenPABootstrapItalia\Anac\InvalidVocabolarioException(
            "Valore '{$raw}' non ammesso per il campo 'oggetto' (vocabolario ANAC schema art.31, rilievi Corte dei conti)"
        );
    }

    private function stripAccentiEApostrofi($s)
    {
        return str_replace(["à", "'", ' '], ['a', '', ''], $s);
    }

    public function toCsvCc()
    {
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line(['DATA_PUBBLICAZIONE', 'OGGETTO', 'DOCUMENTO'])];

        foreach ($this->rilievi() as $item) {
            $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line([$item['dataPubblicazione'], $item['oggetto'], $item['documento']]);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @return array|null null se non ci sono rilievi (il blocco JSON va omesso, non un array vuoto - vedi toJson())
     */
    public function getRilieviCorteDeiConti()
    {
        $rilievi = array_map(function ($item) {
            return [
                'dataPubblicazione' => $item['dataPubblicazione'],
                'oggetto' => $item['oggetto'],
                'documento' => $item['documento'],
            ];
        }, $this->rilievi());

        return empty($rilievi) ? null : $rilievi;
    }

    // ==================== JSON, uno per sottosezione ====================

    /**
     * @return string JSON con la sola chiave "attiOrganiDiValutazione" -
     *         va chiamato solo se $attiOrganiDiValutazione non e' vuoto (il
     *         chiamante decide se pubblicare, vedi cronjobs/anac_export.php)
     */
    public function toJsonOiv($dataPrimaPubblicazione, $dataUltimaModifica, array $attiOrganiDiValutazione)
    {
        return $this->buildJson($dataPrimaPubblicazione, $dataUltimaModifica, 'attiOrganiDiValutazione', $attiOrganiDiValutazione);
    }

    /**
     * @return string JSON con la sola chiave "attiOrganiDiRevisione"
     */
    public function toJsonOr($dataPrimaPubblicazione, $dataUltimaModifica, array $attiOrganiDiRevisione)
    {
        return $this->buildJson($dataPrimaPubblicazione, $dataUltimaModifica, 'attiOrganiDiRevisione', $attiOrganiDiRevisione);
    }

    /**
     * @param array $rilievi lista gia' calcolata da getRilieviCorteDeiConti()
     * @return string JSON con la sola chiave "attiOrganiDiControllo"
     */
    public function toJsonCc($dataPrimaPubblicazione, $dataUltimaModifica, array $rilievi)
    {
        return $this->buildJson($dataPrimaPubblicazione, $dataUltimaModifica, 'attiOrganiDiControllo', ['rilieviCorteDeiConti' => $rilievi]);
    }

    private function buildJson($dataPrimaPubblicazione, $dataUltimaModifica, $key, array $value)
    {
        $data = [
            '$schema' => \OpenPABootstrapItalia\Anac\AnacSchema::url('art.31'),
            'intestazione' => [
                'amministrazione' => $this->getAmministrazione(),
                'dataPrimaPubblicazione' => $dataPrimaPubblicazione,
                'dataUltimaModifica' => $dataUltimaModifica,
            ],
            $key => $value,
        ];

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
