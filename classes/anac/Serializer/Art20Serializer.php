<?php

namespace OpenPABootstrapItalia\Anac\Serializer;

/**
 * art.20 - Performance e premi (cms#486), schema ad adesione volontaria,
 * SOLO C1 (il profilo co.2 ha un dubbio aperto sul perimetro soggettivo,
 * nessuna variante ridotta nello schema reale - vedi issue, "Note aperte").
 * Due dataset content object distinti (classe dataset, csv_resource) - nessun
 * attributo nuovo sul content model, stesso pattern di Art12Serializer/
 * Art36Serializer.
 *
 * A differenza di tutti gli altri schemi ANAC gia' implementati, il JSON
 * rappresenta UNA SOLA annualita' per blocco (oggetto singolo, non array -
 * verificato scaricando art.20-v1.0.schema.json il 2026-11-13,
 * PremiStanziati/TrattamentoAccessorio), mentre il dataset/CSV restano
 * multi-riga (una riga per anno, come richiesto dall'issue). Risolto con lo
 * stesso principio gia' in uso in Art31Serializer per OIV/Organi di
 * revisione ("il documento piu' recente per chiave nel JSON, tutti nel
 * CSV"): qui la chiave di raggruppamento e' l'anno (co.1) o anno+tipologia
 * (co.2), non un document_type.
 */
class Art20Serializer
{
    const SCHEMA_IDENTIFIER_CSV_PREMI = 'art.20-premi';
    const SCHEMA_IDENTIFIER_JSON_CO1 = 'art.20';
    const SCHEMA_IDENTIFIER_CSV_DIRIG = 'art.20-dirig';
    const SCHEMA_IDENTIFIER_CSV_NON_DIRIG = 'art.20-non-dirig';
    const SCHEMA_IDENTIFIER_JSON_CO2 = 'art.20-c2';
    const SCHEMA_URL = 'https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/art.20-v1.0.schema.json';

    /** @var \eZContentObjectAttribute */
    private $ammontarePremiAttribute;

    /** @var \eZContentObjectAttribute */
    private $datiPremiAttribute;

    public function __construct(
        \eZContentObjectAttribute $ammontarePremiAttribute,
        \eZContentObjectAttribute $datiPremiAttribute
    ) {
        $this->ammontarePremiAttribute = $ammontarePremiAttribute;
        $this->datiPremiAttribute = $datiPremiAttribute;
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

    /**
     * A parita' di anno piu' alto, vince l'ultima riga nell'ordine
     * restituito dal repository - nessuna richiesta esplicita di
     * deduplicazione nell'issue, comportamento accettato (vedi spec).
     *
     * @param array $righe righe gia' mappate, ciascuna con chiave 'anno' (int)
     * @return array|null la riga con 'anno' piu' alto, null se $righe e' vuoto
     */
    public function pickRigaPiuRecente(array $righe)
    {
        $scelta = null;
        foreach ($righe as $riga) {
            if ($scelta === null || $riga['anno'] >= $scelta['anno']) {
                $scelta = $riga;
            }
        }

        return $scelta;
    }

    /**
     * Le righe del dataset arrivano in ordine di inserimento, non per anno:
     * il CSV deve uscire ordinato per anno crescente (requisito esplicito
     * cms#486, stesso principio gia' in uso in
     * Art12Serializer::fetchRigheOrdinate()). Usato SOLO per l'output CSV,
     * mai per pickRigaPiuRecente(): un ordinamento qui prima del pick
     * romperebbe il criterio di parita' gia' testato ("vince l'ultima riga
     * nell'ordine restituito dal repository") - PHP 7.4 usort() non e'
     * stabile, quindi l'indice originale e' usato come tie-break esplicito
     * per mantenere comunque deterministico l'ordine a parita' di anno.
     *
     * @param array $righe righe gia' mappate, ciascuna con chiave 'anno' (int)
     */
    private function ordinaPerAnno(array $righe)
    {
        $indicizzate = array_values($righe);
        $indici = array_keys($indicizzate);

        array_multisort(
            array_column($indicizzate, 'anno'), SORT_ASC, SORT_NUMERIC,
            $indici, SORT_ASC, SORT_NUMERIC,
            $indicizzate
        );

        return $indicizzate;
    }

    // ---------------------------------------------------------------
    // Righe mappate e righe escluse (anno non valido, DateRules::parseAnno)
    // ---------------------------------------------------------------

    /** @var array ambito ('premi' | 'dati') => righe mappate (memo: CSV e JSON lavorano sullo stesso insieme) */
    private $righeMemo = [];

    /** @var \OpenPABootstrapItalia\Anac\ExcludedRows|null righe escluse, con ambito = 'premi' | 'dati' */
    private $excluded;

    private function excluded()
    {
        if ($this->excluded === null) {
            $this->excluded = new \OpenPABootstrapItalia\Anac\ExcludedRows();
        }

        return $this->excluded;
    }

    /**
     * Una riga con l'anno non valido (assente, testo, anteriore al 2000) non entra nei file e si segnala con
     * messaggioRigheEscluse(); un valore fuori vocabolario (tipologia) fa invece fallire lo schema.
     */
    private function righeMappate($scope, array $grezze, $mapMethod, callable $label)
    {
        if (isset($this->righeMemo[$scope])) {
            return $this->righeMemo[$scope];
        }

        $mappate = [];
        foreach ($grezze as $raw) {
            try {
                $mappate[] = $this->$mapMethod($raw);
            } catch (\OpenPABootstrapItalia\Anac\InvalidDateException $e) {
                $this->excluded()->add($label($raw), $e->forField("l'anno"), $scope);
            }
        }

        return $this->righeMemo[$scope] = $mappate;
    }

    private function righeAmmontarePremi()
    {
        return $this->righeMappate('premi', $this->fetchRigheAmmontarePremi(), 'mapRigaAmmontarePremi', function ($raw) {
            return 'premi stanziati ' . trim((string)(isset($raw['premi_stanziati']) ? $raw['premi_stanziati'] : ''));
        });
    }

    private function righeDatiPremi()
    {
        return $this->righeMappate('dati', $this->fetchRigheDatiPremi(), 'mapRigaDatiPremi', function ($raw) {
            return trim((string)(isset($raw['tipologia_personale']) ? $raw['tipologia_personale'] : ''))
                . ' (premio stanziato ' . trim((string)(isset($raw['premio_stanziato']) ? $raw['premio_stanziato'] : '')) . ')';
        });
    }

    /**
     * Messaggio per il banner del redattore, null se non ci sono righe escluse.
     *
     * @param string $scope 'premi' (co.1, ammontare complessivo) | 'dati' (co.2, dati relativi ai premi)
     */
    public function messaggioRigheEscluse($scope)
    {
        $scope === 'premi' ? $this->righeAmmontarePremi() : $this->righeDatiPremi();

        return $this->excluded()->message($scope);
    }

    // ---------------------------------------------------------------
    // co.1 - Ammontare complessivo dei premi
    // ---------------------------------------------------------------

    public function fetchRigheAmmontarePremi()
    {
        return $this->fetchRighe($this->ammontarePremiAttribute);
    }

    public function mapRigaAmmontarePremi(array $data)
    {
        return [
            'anno' => \OpenPABootstrapItalia\Anac\DateRules::parseAnno(isset($data['anno']) ? $data['anno'] : ''),
            'premiStanziati' => trim((string)$data['premi_stanziati']),
            'premiErogati' => trim((string)$data['premi_erogati']),
        ];
    }

    public function toCsvPremi()
    {
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line(['ANNO', 'PREMI_STANZIATI', 'PREMI_EROGATI'])];

        $righe = $this->ordinaPerAnno($this->righeAmmontarePremi());
        foreach ($righe as $riga) {
            $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line([
                $riga['anno'], $riga['premiStanziati'], $riga['premiErogati'],
            ]);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @return array|null la riga con anno piu' alto, null se il dataset non
     *         ha righe - il chiamante (publishArt20(), Task 7) deve allora
     *         omettere del tutto co.1 (nessuno stato vuoto valido nello
     *         schema reale: ammontareComplessivoPremiStanziati e' required
     *         nella prima alternativa del oneOf, vedi toJsonCo1()).
     */
    public function getAmmontarePremiPiuRecente()
    {
        return $this->pickRigaPiuRecente($this->righeAmmontarePremi());
    }

    /**
     * $ammontarePremi deve essere il valore (non-null) di
     * getAmmontarePremiPiuRecente() - a differenza di Art12Serializer::toJsonPa1Bis(),
     * QUI non esiste nessuno stato "vuoto" valido da rappresentare.
     */
    public function toJsonCo1($dataPrimaPubblicazione, $dataUltimaModifica, array $ammontarePremi)
    {
        $data = [
            '$schema' => self::SCHEMA_URL,
            'intestazione' => [
                'amministrazione' => \OpenPABootstrapItalia\Anac\IntestazioneProvider::getAmministrazione(),
                'dataPrimaPubblicazione' => $dataPrimaPubblicazione,
                'dataUltimaModifica' => $dataUltimaModifica,
            ],
            'ammontareComplessivoPremiStanziati' => [
                'anno' => $ammontarePremi['anno'],
                'premiStanziati' => $ammontarePremi['premiStanziati'],
                'premiErogati' => $ammontarePremi['premiErogati'],
            ],
        ];

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    const TIPOLOGIA_DIRIGENZIALE = 'Dirigenziale';
    const TIPOLOGIA_NON_DIRIGENZIALE = 'Non dirigenziale';

    // ---------------------------------------------------------------
    // co.2 - Dati relativi ai premi
    // ---------------------------------------------------------------

    public function fetchRigheDatiPremi()
    {
        return $this->fetchRighe($this->datiPremiAttribute);
    }

    public function mapRigaDatiPremi(array $data)
    {
        // prima l'anno: una riga con l'anno non valido si esclude, anche se ha altri problemi
        $anno = \OpenPABootstrapItalia\Anac\DateRules::parseAnno(isset($data['anno']) ? $data['anno'] : '');

        return [
            'tipologia' => $this->normalizeTipologia($data['tipologia_personale']),
            'anno' => $anno,
            'criteriUtilizzati' => trim((string)$data['criteri']),
            'premioComplessivoStanziato' => trim((string)$data['premio_stanziato']),
            'premioComplessivoErogato' => trim((string)$data['premio_erogato']),
            'premioMediamentePercepito' => trim((string)$data['premio_mediamente_percepito']),
            'gradoDifferenziazione' => trim((string)$data['grado_di_differenziazione']),
        ];
    }

    private function normalizeTipologia($raw)
    {
        $normalized = mb_strtolower(trim((string)$raw), 'UTF-8');

        foreach ([self::TIPOLOGIA_DIRIGENZIALE, self::TIPOLOGIA_NON_DIRIGENZIALE] as $valoreCanonico) {
            if ($normalized === mb_strtolower($valoreCanonico, 'UTF-8')) {
                return $valoreCanonico;
            }
        }

        throw new \OpenPABootstrapItalia\Anac\InvalidVocabolarioException(
            "Valore '{$raw}' non ammesso per il campo 'tipologia_personale' (vocabolario ANAC schema art.20, dati relativi ai premi)"
        );
    }

    private function righePerTipologia($tipologia)
    {
        return array_values(array_filter(
            $this->righeDatiPremi(),
            function ($riga) use ($tipologia) {
                return $riga['tipologia'] === $tipologia;
            }
        ));
    }

    private function toCsvTipologia($tipologia)
    {
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line([
            'ANNO', 'CRITERI', 'PREMIO_STANZIATO', 'PREMIO_EROGATO', 'PREMIO_MEDIAMENTE_PERCEPITO', 'GRADO_DI_DIFFERENZIAZIONE',
        ])];

        foreach ($this->ordinaPerAnno($this->righePerTipologia($tipologia)) as $riga) {
            $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line([
                $riga['anno'], $riga['criteriUtilizzati'], $riga['premioComplessivoStanziato'],
                $riga['premioComplessivoErogato'], $riga['premioMediamentePercepito'], $riga['gradoDifferenziazione'],
            ]);
        }

        return implode("\n", $lines) . "\n";
    }

    public function toCsvDirig()
    {
        return $this->toCsvTipologia(self::TIPOLOGIA_DIRIGENZIALE);
    }

    public function toCsvNonDirig()
    {
        return $this->toCsvTipologia(self::TIPOLOGIA_NON_DIRIGENZIALE);
    }

    /**
     * @return array|null la riga piu' recente di questa tipologia, null se
     *         non esiste nessuna riga - il chiamante (publishArt20(), Task 7)
     *         deve allora omettere sia il CSV sia la chiave JSON di questa
     *         tipologia (richiesta esplicita issue, "ove previsti dai CCNL").
     */
    public function getDirigPiuRecente()
    {
        return $this->pickRigaPiuRecente($this->righePerTipologia(self::TIPOLOGIA_DIRIGENZIALE));
    }

    public function getNonDirigPiuRecente()
    {
        return $this->pickRigaPiuRecente($this->righePerTipologia(self::TIPOLOGIA_NON_DIRIGENZIALE));
    }

    private function buildTrattamentoAccessorio(array $riga)
    {
        return [
            'anno' => $riga['anno'],
            'criteriUtilizzati' => $riga['criteriUtilizzati'],
            'premioComplessivoStanziato' => $riga['premioComplessivoStanziato'],
            'premioComplessivoErogato' => $riga['premioComplessivoErogato'],
            'premioMediamentePercepito' => $riga['premioMediamentePercepito'],
            'gradoDifferenziazione' => $riga['gradoDifferenziazione'],
        ];
    }

    /**
     * $dirig/$nonDirig: valore di getDirigPiuRecente()/getNonDirigPiuRecente(),
     * entrambi possono essere null ma non insieme - il chiamante
     * (publishArt20(), Task 7) non deve invocare questo metodo se sono
     * entrambi null (nessuno stato "entrambi assenti" valido da pubblicare,
     * stesso principio di toJsonCo1()). Lo schema reale richiede solo
     * $schema+intestazione: nessuno dei due blocchi tipologia e' required,
     * per questo qui si aggiunge la chiave solo se il valore non e' null,
     * invece di valorizzarla sempre.
     */
    public function toJsonCo2($dataPrimaPubblicazione, $dataUltimaModifica, array $dirig = null, array $nonDirig = null)
    {
        $data = [
            '$schema' => self::SCHEMA_URL,
            'intestazione' => [
                'amministrazione' => \OpenPABootstrapItalia\Anac\IntestazioneProvider::getAmministrazione(),
                'dataPrimaPubblicazione' => $dataPrimaPubblicazione,
                'dataUltimaModifica' => $dataUltimaModifica,
            ],
        ];

        if ($dirig !== null) {
            $data['trattamentoAccessorioPersonaleDirigenziale'] = $this->buildTrattamentoAccessorio($dirig);
        }
        if ($nonDirig !== null) {
            $data['trattamentoAccessorioPersonaleNonDirigenziale'] = $this->buildTrattamentoAccessorio($nonDirig);
        }

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
