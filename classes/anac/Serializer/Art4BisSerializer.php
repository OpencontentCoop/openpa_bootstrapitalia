<?php

namespace OpenPABootstrapItalia\Anac\Serializer;

class Art4BisSerializer
{
    const SCHEMA_IDENTIFIER = 'art.4-bis';

    const SCHEMA_URL = 'https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/art.4-bis-v1.0.schema.json';

    /**
     * Vocabolario controllato dallo schema JSON ufficiale scaricabile
     * (guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/art.4-bis-v1.0.schema.json,
     * verificato il 2026-09-15 scaricando il file, non un riassunto della
     * pagina guida). "categoria" e' un "const" nello schema: minuscolo,
     * esattamente "uscite correnti"/"uscite in conto capitale" - un
     * tentativo precedente li aveva capitalizzati basandosi su un riassunto
     * automatico impreciso della pagina guida, sbagliando: l'esempio
     * originale nella issue (minuscolo) era quello corretto.
     */
    const CATEGORIA_USCITE_CORRENTI = 'uscite correnti';
    const CATEGORIA_USCITE_CONTO_CAPITALE = 'uscite in conto capitale';

    const TIPOLOGIE_PER_CATEGORIA = [
        self::CATEGORIA_USCITE_CORRENTI => [
            'Acquisto di beni e di servizi',
            'Contributi in conto esercizio',
            'Interessi passivi',
            'Altre spese per attività finanziarie',
            'Altre spese correnti',
        ],
        self::CATEGORIA_USCITE_CONTO_CAPITALE => [
            'Investimenti in beni materiali',
            'Investimenti in beni immateriali',
            'Investimenti in attività finanziarie',
            'Contributi in conto capitale',
            'Altre spese in conto capitale',
        ],
    ];

    const BENEFICIARI_AMMESSI = [
        'Persona fisica',
        'Altro soggetto pubblico e privato',
        'Soggetto estero',
    ];

    /** @var \eZContentObjectAttribute */
    private $attribute;

    private $amministrazione;

    /**
     * @param \eZContentObjectAttribute $attribute attributo csv_resource del dataset "Dati sui pagamenti"
     * @param array|null $amministrazione override di ['codiceFiscale' => ..., 'denominazione' => ...],
     *        default: risolto da IntestazioneProvider (usato nei test)
     */
    public function __construct(\eZContentObjectAttribute $attribute, array $amministrazione = null)
    {
        $this->attribute = $attribute;
        $this->amministrazione = $amministrazione;
    }

    /**
     * Lazy: non serve nel costruttore, solo quando si costruisce davvero
     * l'intestazione (getIntestazione()) - calcolarlo sempre eager
     * romperebbe con MissingCodiceFiscaleException anche istanziando il
     * serializer per usi che non arrivano mai a costruire il JSON.
     */
    private function getAmministrazione()
    {
        if ($this->amministrazione === null) {
            $this->amministrazione = \OpenPABootstrapItalia\Anac\IntestazioneProvider::getAmministrazione();
        }

        return $this->amministrazione;
    }

    public function getCsvHeaders()
    {
        return ['ANNO', 'TRIMESTRE', 'CATEGORIA_DI_SPESA', 'TIPOLOGIA_DI_SPESA', 'IMPORTO', 'BENEFICIARIO'];
    }

    /**
     * Le date NON sono uno stato dell'oggetto: arrivano da ExportPublisher::publish(),
     * che le risolve confrontando il dato con l'ultima pubblicazione (vedi
     * ExportPublisher::publish() e CLAUDE.md). Passarle a toJson() invece che al
     * costruttore evita di doverle conoscere prima ancora di sapere se il dato e'
     * davvero cambiato.
     */
    public function getIntestazione($dataPrimaPubblicazione, $dataUltimaModifica)
    {
        return [
            'amministrazione' => $this->getAmministrazione(),
            'dataPrimaPubblicazione' => $dataPrimaPubblicazione,
            'dataUltimaModifica' => $dataUltimaModifica,
        ];
    }

    /**
     * @return array righe grezze del dataset, una per pagamento, chiavi = identifier di campo
     */
    public function fetchRows()
    {
        $repository = new \OpendataDatasetSearchableRepository($this->attribute);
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

    /** @var array|null righe mappate (memo: CSV e JSON lavorano sullo stesso insieme) */
    private $itemsMemo;

    /** @var \OpenPABootstrapItalia\Anac\ExcludedRows|null */
    private $excluded;

    private function excluded()
    {
        if ($this->excluded === null) {
            $this->excluded = new \OpenPABootstrapItalia\Anac\ExcludedRows();
        }

        return $this->excluded;
    }

    /**
     * Righe mappate. Una riga con l'anno non valido (assente, testo, anteriore al 2000) non entra nei file e si
     * segnala con messaggioRigheEscluse(); un importo o un valore fuori vocabolario fanno invece fallire lo schema.
     *
     * @return array[]
     */
    private function items()
    {
        if ($this->itemsMemo !== null) {
            return $this->itemsMemo;
        }

        $items = [];
        foreach ($this->fetchRows() as $raw) {
            try {
                $items[] = $this->mapItem($raw);
            } catch (\OpenPABootstrapItalia\Anac\InvalidDateException $e) {
                $beneficiario = trim((string)(isset($raw['beneficiario']) ? $raw['beneficiario'] : ''));
                $trimestre = trim((string)(isset($raw['trimestre']) ? $raw['trimestre'] : ''));
                $this->excluded()->add(
                    ($beneficiario !== '' ? $beneficiario : 'senza beneficiario') . ($trimestre !== '' ? ", trimestre $trimestre" : ''),
                    $e->forField("l'anno")
                );
            }
        }

        return $this->itemsMemo = $items;
    }

    /**
     * Messaggio per il banner del redattore (righe con l'anno non valido, escluse dai file), null se non ce ne sono.
     */
    public function messaggioRigheEscluse()
    {
        $this->items();

        return $this->excluded()->message();
    }

    /**
     * @throws \OpenPABootstrapItalia\Anac\InvalidDateException anno non valido: la riga si esclude (vedi items())
     */
    public function mapItem(array $data)
    {
        // prima l'anno: una riga con l'anno non valido si esclude, anche se ha altri problemi
        $anno = \OpenPABootstrapItalia\Anac\DateRules::parseAnno(isset($data['anno']) ? $data['anno'] : '');

        $riga = " (riga: anno " . (isset($data['anno']) ? $data['anno'] : '?')
            . ", trimestre " . (isset($data['trimestre']) ? $data['trimestre'] : '?')
            . ", beneficiario '" . (isset($data['beneficiario']) ? $data['beneficiario'] : '') . "')";

        try {
            $categoria = $this->normalizeCategoria($data['categoria_di_spesa']);
            $tipologia = $this->normalizeTipologia($data['tipologia_di_spesa'], $categoria);
            $beneficiario = $this->normalizeBeneficiario($data['beneficiario']);
        } catch (\OpenPABootstrapItalia\Anac\InvalidVocabolarioException $e) {
            // il messaggio indica la riga, cosi' il redattore la trova nel dataset
            throw new \OpenPABootstrapItalia\Anac\InvalidVocabolarioException($e->getMessage() . $riga, 0, $e);
        }

        try {
            $importo = $this->normalizeImporto($data['importo']);
        } catch (\OpenPABootstrapItalia\Anac\InvalidImportoException $e) {
            throw new \OpenPABootstrapItalia\Anac\InvalidImportoException($e->getMessage() . $riga, 0, $e);
        }

        return [
            'anno' => $anno,
            'trimestre' => (int)$data['trimestre'],
            'categoria' => $categoria,
            'tipologia' => $tipologia,
            'importo' => $importo,
            'beneficiario' => $beneficiario,
        ];
    }

    /**
     * Il campo e' testo libero lato redattore: nel dataset reale (Bugliano) contiene
     * ancora il simbolo di valuta ("€ 1.464,00"), che lo schema ANAC non ammette.
     * Normalizza sempre al formato ANAC n.nnn,dd (punto delle migliaia, virgola
     * decimale, due decimali) - vedi ImportoNormalizer per le forme ammesse.
     * Un importo non interpretabile in modo univoco ("100.000.00", "abc", vuoto)
     * fa fallire l'export con InvalidImportoException invece di pubblicare un
     * valore sbagliato.
     *
     * @throws \OpenPABootstrapItalia\Anac\InvalidImportoException
     */
    public function normalizeImporto($raw)
    {
        return \OpenPABootstrapItalia\Anac\ImportoNormalizer::normalize($raw);
    }

    public function normalizeCategoria($raw)
    {
        return $this->matchVocabolario($raw, [self::CATEGORIA_USCITE_CORRENTI, self::CATEGORIA_USCITE_CONTO_CAPITALE], 'categoria_di_spesa');
    }

    public function normalizeTipologia($raw, $categoriaCanonica)
    {
        $ammesse = isset(self::TIPOLOGIE_PER_CATEGORIA[$categoriaCanonica]) ? self::TIPOLOGIE_PER_CATEGORIA[$categoriaCanonica] : [];
        $trovata = $this->findInVocabolario($raw, $ammesse);
        if ($trovata !== null) {
            return $trovata;
        }

        // Una tipologia valida ma con la categoria sbagliata e' l'errore piu'
        // frequente (lo schema ANAC vincola la tipologia alla categoria): si
        // dice con quale categoria e' ammessa, invece di un generico "non ammesso".
        $valore = trim(preg_replace('/\s+/', ' ', (string)$raw));
        foreach (self::TIPOLOGIE_PER_CATEGORIA as $altraCategoria => $tipologie) {
            if ($altraCategoria !== $categoriaCanonica && $this->findInVocabolario($raw, $tipologie) !== null) {
                $canonica = $this->findInVocabolario($raw, $tipologie);
                throw new \OpenPABootstrapItalia\Anac\InvalidVocabolarioException(
                    "La tipologia «{$canonica}» è ammessa solo con la categoria «{$altraCategoria}», ma la riga ha «{$categoriaCanonica}». "
                    . "Correggi la categoria oppure scegli una tipologia ammessa per «{$categoriaCanonica}»: " . implode('; ', $ammesse)
                );
            }
        }

        throw new \OpenPABootstrapItalia\Anac\InvalidVocabolarioException(
            "«{$valore}» non è una tipologia ammessa per la categoria «{$categoriaCanonica}». Valori ammessi: " . implode('; ', $ammesse)
        );
    }

    public function normalizeBeneficiario($raw)
    {
        return $this->matchVocabolario($raw, self::BENEFICIARI_AMMESSI, 'beneficiario');
    }

    /**
     * Confronto case/spazi-insensitive contro il vocabolario ANAC: il redattore
     * scrive testo libero, ma l'export deve riportare esattamente le stringhe
     * canoniche. Se non c'e' corrispondenza, fallisce esplicitamente invece di
     * pubblicare un valore non conforme (stesso principio di
     * MissingCodiceFiscaleException).
     */
    private function matchVocabolario($raw, array $ammessi, $campo)
    {
        $trovato = $this->findInVocabolario($raw, $ammessi);
        if ($trovato !== null) {
            return $trovato;
        }

        $valore = trim(preg_replace('/\s+/', ' ', (string)$raw));
        throw new \OpenPABootstrapItalia\Anac\InvalidVocabolarioException(
            "«{$valore}» non è un valore ammesso per «{$campo}» (vocabolario ANAC schema art.4-bis). Valori ammessi: " . implode('; ', $ammessi)
        );
    }

    /**
     * @return string|null valore canonico, null se non c'e' corrispondenza
     */
    private function findInVocabolario($raw, array $ammessi)
    {
        $normalized = trim(preg_replace('/\s+/', ' ', (string)$raw));
        foreach ($ammessi as $valoreCanonico) {
            if (mb_strtolower($normalized, 'UTF-8') === mb_strtolower($valoreCanonico, 'UTF-8')) {
                return $valoreCanonico;
            }
        }

        return null;
    }

    public function mapToCsvRow(array $item)
    {
        return [
            $item['anno'],
            $item['trimestre'],
            $item['categoria'],
            $item['tipologia'],
            $item['importo'],
            $item['beneficiario'],
        ];
    }

    public function toCsv()
    {
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line($this->getCsvHeaders())];

        foreach ($this->items() as $item) {
            $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line($this->mapToCsvRow($item));
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @throws \OpenPABootstrapItalia\Anac\EmptyExportException se il dataset non ha righe: lo
     *         schema JSON richiede `datiSuiPagamenti` non vuoto (`minItems: 1`), un file con
     *         array vuoto sarebbe pubblicato ma non conforme - blocca la pubblicazione invece
     *         (decisione con Marco il 2026-09-15, vedi EmptyExportException)
     */
    public function toJson($dataPrimaPubblicazione, $dataUltimaModifica)
    {
        $items = $this->items();
        if (empty($items)) {
            throw new \OpenPABootstrapItalia\Anac\EmptyExportException(
                "Il dataset 'Dati sui pagamenti' non ha righe pubblicabili: lo schema ANAC richiede datiSuiPagamenti non vuoto, export art.4-bis bloccato"
            );
        }

        $data = [
            '$schema' => self::SCHEMA_URL,
            'intestazione' => $this->getIntestazione($dataPrimaPubblicazione, $dataUltimaModifica),
            'datiSuiPagamenti' => array_map(
                function ($item) {
                    return [
                        'anno' => $item['anno'],
                        'trimestre' => $item['trimestre'],
                        'categoria' => $item['categoria'],
                        'tipologia' => $item['tipologia'],
                        'importo' => $item['importo'],
                        'beneficiario' => $item['beneficiario'],
                    ];
                },
                $items
            ),
        ];

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
