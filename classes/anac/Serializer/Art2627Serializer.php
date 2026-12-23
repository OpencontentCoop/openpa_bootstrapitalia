<?php

namespace OpenPABootstrapItalia\Anac\Serializer;

/**
 * artt. 26-27 d.lgs. 33/2013 - Sovvenzioni, contributi, sussidi, vantaggi
 * economici (cms#527), schema ad adesione volontaria, profilo C1. Due
 * dataset content object distinti (classe dataset, csv_resource) - stesso
 * pattern di Art20Serializer/Art4BisSerializer, un solo serializzatore per
 * entrambe le sotto-sezioni (stessa famiglia logica, come Art20Serializer
 * per co.1/co.2).
 *
 * Due identificativi JSON distinti CON NOMI FILE distinti (non uno nudo
 * "art.26-27" condiviso) - verificato scaricando sia il JSON Schema reale
 * (art.26-27-v1.0.schema.json, vincolo oneOf: un file contiene o
 * criteriModalita o attiDiConcessione, mai entrambi) sia la pagina della
 * Guida Online (link di esempio "art.26-27-criteri-...json" e
 * "art.26-27-atti-...json", nomi distinti) il 2026-11-19.
 */
class Art2627Serializer
{
    const SCHEMA_IDENTIFIER_CRITERI = 'art.26-27-criteri';
    const SCHEMA_IDENTIFIER_ATTI_CONCESSIONE = 'art.26-27-atti-concessione';
    const SCHEMA_IDENTIFIER_ATTO_REVOCA = 'art.26-27-atto-revoca';
    const SCHEMA_IDENTIFIER_ATTI = 'art.26-27-atti';

    /** @var \eZContentObjectAttribute|null */
    private $criteriAttribute;

    /** @var \eZContentObjectAttribute|null */
    private $attiAttribute;

    /**
     * Entrambi gli argomenti sono nullable: a differenza di Art20Serializer
     * (dove i due dataset della stessa famiglia sono sempre installati
     * insieme), "Criteri e modalità" e "Atti di concessione" sono
     * installati in modo indipendente, ciascuno condizionato all'esistenza
     * della propria pagina (content_exists(), vedi
     * installer/modules/trasparenza-additional-anac-schemes/installer.yml)
     * - uno dei due dataset può quindi mancare su un sito senza impedire
     * all'altro di funzionare. Il chiamante (publishArt2627(),
     * cronjobs/anac_export.php) passa null per l'attributo del dataset che
     * non esiste su questo sito, e chiama solo i metodi del lato
     * corrispondente.
     */
    public function __construct(
        \eZContentObjectAttribute $criteriAttribute = null,
        \eZContentObjectAttribute $attiAttribute = null
    ) {
        $this->criteriAttribute = $criteriAttribute;
        $this->attiAttribute = $attiAttribute;
    }

    private function fetchRighe(\eZContentObjectAttribute $attribute)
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

    /** @var \OpenPABootstrapItalia\Anac\ExcludedRows righe escluse, con ambito = dataset ('criteri' | 'atti') */
    private $excluded;

    private function excluded()
    {
        if ($this->excluded === null) {
            $this->excluded = new \OpenPABootstrapItalia\Anac\ExcludedRows();
        }

        return $this->excluded;
    }

    /**
     * Le righe con un anno non valido (anteriore al 2000, come una norma del 1990 usata come atto normativo; oppure
     * testo o numero a piu' o meno di 4 cifre) non possono stare nell'export ANAC: vengono escluse (il resto del
     * dataset si pubblica) e segnalate al redattore. La pagina pubblica non e' toccata. Regole: DateRules::parseAnno().
     *
     * @param string $dataset 'criteri' | 'atti'
     * @param array $anni campo (con articolo, per il messaggio) => anno della riga: int, null se il campo e' vuoto
     *        (la riga senza anno e' poi esclusa dal controllo di schema: ANAC lo richiede) oppure InvalidDateException (vedi normalizeAnno()).
     */
    private function annoValido($dataset, $numero, array $anni)
    {
        foreach ($anni as $campo => $anno) {
            if ($anno instanceof \OpenPABootstrapItalia\Anac\InvalidDateException) {
                $this->excluded()->add(
                    ($numero !== '' ? $numero : 'senza numero') . ' (' . $anno->getValue() . ')',
                    $anno->forField($campo),
                    $dataset
                );

                return false;
            }
        }

        return true;
    }

    /**
     * Anno di un atto: null se il campo e' vuoto (NON 0: un anno vuoto resta
     * vuoto, non diventa un valore inventato che lo schema ANAC rifiuterebbe).
     * Nel CSV e' una cella vuota, nel JSON la chiave `anno` e' omessa
     * (vedi senzaAnnoVuoto()). Un valore non valido torna come InvalidDateException,
     * che annoValido() usa per escludere la riga: non arriva mai al file.
     *
     * @return int|null|\OpenPABootstrapItalia\Anac\InvalidDateException
     */
    private static function normalizeAnno($value)
    {
        if (trim((string)$value) === '') {
            return null;
        }
        try {
            return \OpenPABootstrapItalia\Anac\DateRules::parseAnno($value);
        } catch (\OpenPABootstrapItalia\Anac\InvalidDateException $e) {
            return $e;
        }
    }

    /**
     * Per il JSON: toglie la chiave `anno` se vuota, non la scrive mai come null/0.
     */
    private static function senzaAnnoVuoto(array $atto)
    {
        if (array_key_exists('anno', $atto) && $atto['anno'] === null) {
            unset($atto['anno']);
        }

        return $atto;
    }

    private function righeCriteriMappate()
    {
        $righe = [];
        foreach ($this->fetchRigheCriteri() as $data) {
            $riga = $this->mapRigaCriteri($data);
            if (!$this->annoValido('criteri', $riga['numeroAttoNormativo'], ["l'anno dell'atto normativo" => $riga['annoAttoNormativo'], "l'anno dell'atto attuativo" => $riga['annoAttoAttuativo']])) {
                continue;
            }
            $motivo = \OpenPABootstrapItalia\Anac\AnacSchema::rowProblem(self::SCHEMA_IDENTIFIER_CRITERI, 'Atto', self::senzaAnnoVuoto([
                    'numero' => $riga['numeroAttoNormativo'],
                    'anno' => $riga['annoAttoNormativo'],
                    'link' => $riga['linkAttoNormativo'],
                ]));
            if ($motivo === null && $riga['numeroAttoAttuativo'] !== null) {
                $motivo = \OpenPABootstrapItalia\Anac\AnacSchema::rowProblem(self::SCHEMA_IDENTIFIER_CRITERI, 'Atto', self::senzaAnnoVuoto([
                    'numero' => $riga['numeroAttoAttuativo'],
                    'anno' => $riga['annoAttoAttuativo'],
                    'link' => $riga['linkAttoAttuativo'],
                ]));
                if ($motivo !== null) {
                    $motivo = 'atto attuativo: ' . $motivo;
                }
            }
            if ($motivo !== null) {
                $this->excluded()->add($riga['numeroAttoNormativo'], $motivo, 'criteri');
                continue;
            }
            $righe[] = $riga;
        }

        return $righe;
    }

    private function righeAttiMappate()
    {
        $righe = [];
        foreach ($this->fetchRigheAtti() as $data) {
            try {
                $riga = $this->mapRigaAtti($data);
            } catch (\OpenPABootstrapItalia\Anac\InvalidTelefonoException $e) {
                $this->excluded()->add(trim((string)$data['numero']), $e->getMessage(), 'atti');
                continue;
            } catch (\OpenPABootstrapItalia\Anac\InvalidImportoException $e) {
                $this->excluded()->add(trim((string)$data['numero']), $e->getMessage(), 'atti');
                continue;
            }
            if (!$this->annoValido('atti', $riga['numero'], ["l'anno" => $riga['anno'], "l'anno dell'atto di revoca" => $riga['revoca'] !== null ? $riga['revoca']['anno'] : null])) {
                continue;
            }
            $motivo = \OpenPABootstrapItalia\Anac\AnacSchema::rowProblem(self::SCHEMA_IDENTIFIER_ATTI, 'AttoDiConcessione', self::attoJson($riga));
            if ($motivo !== null) {
                $this->excluded()->add($riga['numero'], $motivo, 'atti');
                continue;
            }
            $righe[] = $riga;
        }

        return $righe;
    }

    /**
     * @return bool true se almeno una riga degli atti di concessione e' pubblicabile
     *         (il JSON "atti" va omesso se non ce ne sono, vedi toJsonAtti())
     */
    public function hasRigheAttiPubblicabili()
    {
        return !empty($this->righeAttiMappate());
    }

    /**
     * @param string $dataset 'criteri' | 'atti'
     * @return array[] righe escluse finora da questo serializer per il dataset
     *         (valorizzato solo dopo aver chiamato i metodi toCsv*()/toJson*())
     */
    public function getRigheEscluse($dataset)
    {
        return $this->excluded()->rows($dataset);
    }

    /**
     * Messaggio per il banner del redattore, null se non ci sono righe escluse.
     */
    public function messaggioRigheEscluse($dataset)
    {
        return $this->excluded()->message($dataset);
    }

    // ---------------------------------------------------------------
    // art. 26 co. 1 - Criteri e modalità
    // ---------------------------------------------------------------

    public function fetchRigheCriteri()
    {
        return $this->fetchRighe($this->criteriAttribute);
    }

    /**
     * Field identifier del dataset "Criteri e modalità di concessione" -
     * verificati sull'oggetto reale (buglianoqa, id 40403) il 2026-11-19,
     * non ipotizzati dalla sola issue.
     *
     * numeroAttoAttuativo/annoAttoAttuativo/linkAttoAttuativo sono null se
     * il campo numero_atto_attuativo e' vuoto - una riga senza atto
     * attuativo (issue: "un atto normativo senza atti attuativi") non ha
     * nessuno dei tre valorizzato.
     */
    public function mapRigaCriteri(array $data)
    {
        $numeroAttuativo = trim((string)($data['numero_atto_attuativo'] ?? ''));

        return [
            'numeroAttoNormativo' => trim((string)$data['numero_atto_normativo']),
            'annoAttoNormativo' => self::normalizeAnno($data['anno_atto_normativo']),
            'linkAttoNormativo' => trim((string)$data['link_atto_normativo']),
            'numeroAttoAttuativo' => $numeroAttuativo !== '' ? $numeroAttuativo : null,
            'annoAttoAttuativo' => $numeroAttuativo !== '' ? self::normalizeAnno($data['anno_atto_attuativo']) : null,
            'linkAttoAttuativo' => $numeroAttuativo !== '' ? trim((string)$data['link_atto_attuativo']) : null,
        ];
    }

    /**
     * Raggruppa le righe (gia' mappate con mapRigaCriteri()) per atto
     * normativo (chiave: numero+anno+link, la stessa tripla si ripete su
     * ogni riga del CSV per lo stesso atto - vedi issue #527): righe con la
     * stessa tripla confluiscono in un unico blocco con 'attiAmministrativi'
     * come array, nell'ordine di prima comparsa. Un atto normativo le cui
     * righe non hanno mai un atto attuativo produce un gruppo con
     * 'attiAmministrativi' = null (da omettere nel JSON, mai [] vuoto - lo
     * schema reale non ha minItems su questo array annidato ma l'esempio
     * ANAC lo omette per coerenza con l'assenza del dato).
     *
     * @param array $righeMappate righe gia' passate per mapRigaCriteri()
     * @return array lista di ['attoNormativo' => ['numero','anno','link'], 'attiAmministrativi' => array|null]
     */
    public function raggruppaPerAttoNormativo(array $righeMappate)
    {
        $gruppi = [];
        $ordine = [];

        foreach ($righeMappate as $riga) {
            $chiave = $riga['numeroAttoNormativo'] . '|' . $riga['annoAttoNormativo'] . '|' . $riga['linkAttoNormativo'];

            if (!isset($gruppi[$chiave])) {
                $gruppi[$chiave] = [
                    'attoNormativo' => self::senzaAnnoVuoto([
                        'numero' => $riga['numeroAttoNormativo'],
                        'anno' => $riga['annoAttoNormativo'],
                        'link' => $riga['linkAttoNormativo'],
                    ]),
                    'attiAmministrativi' => null,
                ];
                $ordine[] = $chiave;
            }

            if ($riga['numeroAttoAttuativo'] !== null) {
                if ($gruppi[$chiave]['attiAmministrativi'] === null) {
                    $gruppi[$chiave]['attiAmministrativi'] = [];
                }
                $gruppi[$chiave]['attiAmministrativi'][] = self::senzaAnnoVuoto([
                    'numero' => $riga['numeroAttoAttuativo'],
                    'anno' => $riga['annoAttoAttuativo'],
                    'link' => $riga['linkAttoAttuativo'],
                ]);
            }
        }

        return array_map(function ($chiave) use ($gruppi) {
            return $gruppi[$chiave];
        }, $ordine);
    }

    /**
     * CSV: una riga per riga di dataset (NON raggruppato - l'atto normativo
     * si ripete, forma richiesta dal CSV ANAC, diversa dalla forma JSON).
     */
    public function toCsvCriteri()
    {
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line([
            'NUM_ATTO_NORMATIVO', 'ANNO_ATTO_NORMATIVO', 'LINK_ATTO_NORMATIVO',
            'NUM_ATTO_AMMINISTRATIVO_ATTUATIVO', 'ANNO_ATTO_AMMINISTRATIVO_ATTUATIVO', 'LINK_ATTO_AMMINISTRATIVO_ATTUATIVO',
        ])];

        foreach ($this->righeCriteriMappate() as $riga) {
            $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line([
                $riga['numeroAttoNormativo'], $riga['annoAttoNormativo'], $riga['linkAttoNormativo'],
                $riga['numeroAttoAttuativo'] ?? '', $riga['annoAttoAttuativo'] ?? '', $riga['linkAttoAttuativo'] ?? '',
            ]);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @return string|null null se il dataset e' vuoto - il chiamante
     *         (publishArt2627() in cronjobs/anac_export.php, Task 10) deve
     *         allora omettere del tutto il JSON (schema reale:
     *         criteriModalita ha minItems: 1, nessuno stato vuoto valido).
     */
    public function toJsonCriteri($dataPrimaPubblicazione, $dataUltimaModifica)
    {
        $righeMappate = $this->righeCriteriMappate();
        $gruppi = $this->raggruppaPerAttoNormativo($righeMappate);

        if (empty($gruppi)) {
            return null;
        }

        $criteriModalita = array_map(function ($gruppo) {
            $atto = ['attoNormativo' => $gruppo['attoNormativo']];
            if ($gruppo['attiAmministrativi'] !== null) {
                $atto['attiAmministrativi'] = $gruppo['attiAmministrativi'];
            }

            return $atto;
        }, $gruppi);

        $data = [
            '$schema' => \OpenPABootstrapItalia\Anac\AnacSchema::url('art.26-27'),
            'intestazione' => [
                'amministrazione' => \OpenPABootstrapItalia\Anac\IntestazioneProvider::getAmministrazione(),
                'dataPrimaPubblicazione' => $dataPrimaPubblicazione,
                'dataUltimaModifica' => $dataUltimaModifica,
            ],
            'criteriModalita' => $criteriModalita,
        ];

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    // ---------------------------------------------------------------
    // artt. 26 co. 2 e 27 - Atti di concessione
    // ---------------------------------------------------------------

    public function fetchRigheAtti()
    {
        return $this->fetchRighe($this->attiAttribute);
    }

    /**
     * @return bool true se la riga ha un atto di revoca (numero_atto_revoca
     *         valorizzato). **Non valida nessun altro campo**: serve a chi deve
     *         solo sapere SE esiste una revoca (es. la pagina di trasparenza,
     *         per decidere se mostrare il link all'export) senza poter
     *         fallire per un dato sbagliato in un altro campo - mapRigaAtti()
     *         invece valida telefono e importo e lancia un'eccezione, giusto
     *         per il cron (export bloccato, errore nel banner) ma non per il
     *         rendering di una pagina pubblica (una riga con un telefono
     *         sbagliato mandava in errore 500 l'intera pagina).
     */
    public function hasRevoca(array $data)
    {
        return trim((string)($data['numero_atto_revoca'] ?? '')) !== '';
    }

    /**
     * Field identifier del dataset "Atti di concessione" - verificati
     * sull'oggetto reale (buglianoqa, id 40402) il 2026-11-19.
     *
     * 'revoca' e' null se numero_atto_revoca e' vuoto (nessuna validazione
     * incrociata sulla completezza di numero/anno/motivazione - decisione
     * esplicita di Marco il 2026-11-19, la guida alla compilazione del
     * campo lo richiama solo testualmente).
     *
     * @throws \OpenPABootstrapItalia\Anac\InvalidTelefonoException se
     *         telefono_resp_proc non rispetta il pattern ANAC per numeri
     *         italiani - blocca l'intero export (stesso principio di
     *         InvalidVocabolarioException/InvalidImportoException), mai un
     *         valore pubblicato che lo schema rifiuterebbe.
     */
    public function mapRigaAtti(array $data)
    {
        $numeroRevoca = trim((string)($data['numero_atto_revoca'] ?? ''));

        return [
            'numero' => trim((string)$data['numero']),
            'anno' => self::normalizeAnno($data['anno']),
            'beneficiario' => trim((string)$data['beneficiario']),
            'importo' => \OpenPABootstrapItalia\Anac\ImportoNormalizer::normalize($data['importo']),
            'norma' => trim((string)$data['identificativo_norma']),
            'responsabile' => [
                'nominativo' => trim((string)$data['nominativo_resp_proc']),
                'qualifica' => trim((string)$data['qualifica_resp_proc']),
                'ufficio' => trim((string)$data['ufficio_resp_proc']),
                'telefono' => \OpenPABootstrapItalia\Anac\TelefonoNormalizer::normalize($data['telefono_resp_proc']),
                'peo' => trim((string)($data['peo'] ?? '')) !== '' ? trim((string)$data['peo']) : null,
                'pec' => trim((string)($data['pec'] ?? '')) !== '' ? trim((string)$data['pec']) : null,
            ],
            'modalita' => trim((string)$data['modalita_individuazione']),
            'linkProgetto' => trim((string)($data['link_progetto'] ?? '')) !== '' ? trim((string)$data['link_progetto']) : null,
            'revoca' => $numeroRevoca !== '' ? [
                'numero' => $numeroRevoca,
                'anno' => self::normalizeAnno($data['anno_atto_revoca']),
                'motivazione' => trim((string)$data['motivazione_revoca']),
            ] : null,
        ];
    }

    public function toCsvAttiConcessione()
    {
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line([
            'NUMERO', 'ANNO', 'BENEFICIARIO', 'IMPORTO', 'IDENTIFICATIVO_NORMA',
            'NOMINATIVO_RESP_PROC', 'QUALIFICA_RESP_PROC', 'UFFICIO_RESP_PROC', 'TELEFONO_UFFICIO_RESP_PROC',
            'PEO', 'PEC', 'MODALITA_INDIVIDUAZIONE_BENEFICIARIO', 'LINK_INFO_PROGETTO',
        ])];

        foreach ($this->righeAttiMappate() as $riga) {
            $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line([
                $riga['numero'], $riga['anno'], $riga['beneficiario'], $riga['importo'], $riga['norma'],
                $riga['responsabile']['nominativo'], $riga['responsabile']['qualifica'], $riga['responsabile']['ufficio'],
                $riga['responsabile']['telefono'], $riga['responsabile']['peo'] ?? '', $riga['responsabile']['pec'] ?? '',
                $riga['modalita'], $riga['linkProgetto'] ?? '',
            ]);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * Una riga per ciascun record con revoca valorizzata (issue #527: "il
     * CSV ha solo NUMERO;ANNO;MOTIVAZIONE e non contiene alcun riferimento
     * alla concessione revocata") - i tre campi sono quelli della REVOCA,
     * non dell'atto di concessione a cui appartiene il record.
     */
    public function toCsvAttoRevoca()
    {
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line(['NUMERO', 'ANNO', 'MOTIVAZIONE'])];

        foreach ($this->righeAttiMappate() as $riga) {
            if ($riga['revoca'] === null) {
                continue;
            }
            $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line([
                $riga['revoca']['numero'], $riga['revoca']['anno'], $riga['revoca']['motivazione'],
            ]);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @return string|null null se il dataset e' vuoto - il chiamante
     *         (publishArt2627() in cronjobs/anac_export.php, Task 10) deve
     *         allora omettere del tutto il JSON (schema reale:
     *         attiDiConcessione ha minItems: 1).
     */
    public function toJsonAtti($dataPrimaPubblicazione, $dataUltimaModifica)
    {
        $righe = $this->righeAttiMappate();

        if (empty($righe)) {
            return null;
        }

        $attiDiConcessione = array_map([self::class, 'attoJson'], $righe);

        $data = [
            '$schema' => \OpenPABootstrapItalia\Anac\AnacSchema::url('art.26-27'),
            'intestazione' => [
                'amministrazione' => \OpenPABootstrapItalia\Anac\IntestazioneProvider::getAmministrazione(),
                'dataPrimaPubblicazione' => $dataPrimaPubblicazione,
                'dataUltimaModifica' => $dataUltimaModifica,
            ],
            'attiDiConcessione' => $attiDiConcessione,
        ];

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Un atto di concessione nella forma del JSON ANAC (usato anche per controllare la singola riga).
     */
    private static function attoJson(array $riga)
    {
        $atto = self::senzaAnnoVuoto([
            'numero' => $riga['numero'],
            'anno' => $riga['anno'],
            'beneficiario' => $riga['beneficiario'],
            'importo' => $riga['importo'],
            'norma' => $riga['norma'],
            'responsabile' => array_filter([
                'nominativo' => $riga['responsabile']['nominativo'],
                'qualifica' => $riga['responsabile']['qualifica'],
                'ufficio' => $riga['responsabile']['ufficio'],
                'contatti' => array_filter([
                    'recapitoTelefonico' => $riga['responsabile']['telefono'],
                    'postaElettronicaOrdinaria' => $riga['responsabile']['peo'],
                    'postaElettronicaCertificata' => $riga['responsabile']['pec'],
                ], function ($v) {
                    return $v !== null;
                }),
            ], function ($v) {
                return $v !== null;
            }),
            'modalita' => $riga['modalita'],
        ]);
        if ($riga['linkProgetto'] !== null) {
            $atto['linkProgetto'] = $riga['linkProgetto'];
        }
        if ($riga['revoca'] !== null) {
            $atto['attoDiRevoca'] = self::senzaAnnoVuoto($riga['revoca']);
        }

        return $atto;
    }
}
