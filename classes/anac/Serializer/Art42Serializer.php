<?php

namespace OpenPABootstrapItalia\Anac\Serializer;

/**
 * art. 42 d.lgs. 33/2013 - Interventi straordinari e di emergenza (cms#530,
 * profilo C1), schema ad adesione volontaria. Un solo file CSV+JSON
 * (`art.42`), una riga per provvedimento del dataset
 * `provvedimenti_straordinari`.
 *
 * Verificato sullo schema reale il 2026-12-03 (art.42-v1.0.schema.json):
 * `provvedimenti` con minItems: 1 (nessuna riga pubblicabile => toJson()
 * restituisce null e il cron non pubblica nulla, nemmeno il CSV: vedi
 * publishArt42()), additionalProperties: false su root e provvedimento,
 * date commons Data (gg/mm/aaaa, anni 2xxx-9xxx), importi commons Importo,
 * provvedimento commons Url (^https?:// + format uri). toJson() valida
 * l'output con JsonSchemaValidator prima di restituirlo.
 *
 * Ordine dei campi: quello ANAC (non quello del dataset, dove la data di
 * adozione e' la prima colonna per la tabella). Righe ordinate per data di
 * adozione decrescente, a parita' nell'ordine del repository.
 *
 * Opzionali vuoti: cella CSV vuota, chiave JSON omessa (mai "" ne' null).
 *
 * Righe con un campo obbligatorio vuoto o una data non valida (formato,
 * giorno inesistente, anteriore al 2000: regole comuni di
 * \OpenPABootstrapItalia\Anac\DateRules): escluse da CSV e JSON e riportate
 * in messaggioRigheEscluse() per il banner del redattore. Un importo o un link
 * non valido fanno invece fallire l'export (InvalidVocabolarioException con il
 * numero del provvedimento).
 */
class Art42Serializer
{
    const SCHEMA_IDENTIFIER = 'art.42';
    const SCHEMA_URL = 'https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/art.42-v1.0.schema.json';
    const SCHEMA_FILENAME = 'art.42-v1.0.schema.json';

    /**
     * Colonna CSV => [campo del dataset, chiave JSON, obbligatorio, tipo].
     * L'ordine e' quello ANAC, sia per il CSV sia per le chiavi JSON.
     */
    const CAMPI = [
        'NORMATIVA' => ['normativa', 'normativa', true, 'testo'],
        'SOGGETTO_PROPONENTE' => ['soggetto_proponente', 'proponente', true, 'testo'],
        'SOGGETTO_CHE_ADOTTA' => ['soggetto_che_adotta', 'responsabile', false, 'testo'],
        'TIPOLOGIA' => ['tipologia', 'tipologia', true, 'testo'],
        'OGGETTO' => ['oggetto', 'oggetto', true, 'testo'],
        'NUMERO' => ['numero', 'numero', true, 'testo'],
        'DATA' => ['data_adozione', 'dataAdozione', true, 'data'],
        'NORME_DEROGATE' => ['norme_derogate', 'normeDerogate', false, 'testo'],
        'MOTIVI_DEROGA' => ['motivi_deroga', 'motivazioniDeroga', false, 'testo'],
        'PROVVEDIMENTO' => ['provvedimento', 'provvedimento', true, 'url'],
        'TERMINE_INIZIALE' => ['termine_iniziale', 'termineIniziale', true, 'data'],
        'TERMINE_FINALE' => ['termine_finale', 'termineFinale', true, 'data'],
        'PROROGA_TERMINE' => ['proroga_termine', 'proroga', false, 'data'],
        'COSTI_PREVISTI' => ['costi_previsti', 'costiPrevisti', true, 'importo'],
        'COSTI_SOSTENUTI' => ['costi_sostenuti', 'costiSostenuti', false, 'importo'],
    ];

    /** Etichette dei campi data e importo per i messaggi al redattore */
    const ETICHETTE = [
        'data_adozione' => 'data di adozione',
        'termine_iniziale' => 'termine iniziale',
        'termine_finale' => 'termine finale',
        'proroga_termine' => 'proroga del termine',
        'costi_previsti' => 'costi previsti',
        'costi_sostenuti' => 'costi sostenuti',
    ];

    /** commons Importo (stesso pattern dello schema ANAC) */
    const PATTERN_IMPORTO = '/^-?(\d{1,3}(\.\d{3})*)+(,\d{2})$/';

    /** @var \eZContentObjectAttribute|null */
    private $attribute;

    /** @var \OpenPABootstrapItalia\Anac\ExcludedRows righe escluse: una per riga, anche se hanno la stessa etichetta */
    private $excluded;

    /** @var array|null righe mappate, ordinate (memo per CSV e JSON) */
    private $righe;

    public function __construct(\eZContentObjectAttribute $attribute = null)
    {
        $this->attribute = $attribute;
    }

    /**
     * Righe grezze del dataset (getData()), paginate a 200.
     *
     * @return array
     */
    public function fetchRighe()
    {
        if ($this->attribute === null) {
            return [];
        }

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

    public function hasRighePubblicabili()
    {
        return !empty($this->righe());
    }

    /**
     * Messaggio per il banner del redattore, null se non ci sono righe
     * escluse.
     */
    public function messaggioRigheEscluse()
    {
        $this->righe();

        return $this->excluded()->message();
    }

    private function excluded()
    {
        if ($this->excluded === null) {
            $this->excluded = new \OpenPABootstrapItalia\Anac\ExcludedRows('provvedimento', 'provvedimenti', false, false);
        }

        return $this->excluded;
    }

    /**
     * Righe mappate (colonna CSV => valore) e pubblicabili, calcolate una
     * sola volta per istanza: hasRighePubblicabili(), toCsv() e toJson()
     * lavorano sullo stesso insieme anche se il dataset cambia nel mentre
     * (altrimenti il cron potrebbe pubblicare un CSV senza JSON). Ordinate per
     * data di adozione decrescente con l'indice originale come tie-break
     * (usort di PHP 7.4 non e' stabile).
     */
    private function righe()
    {
        if ($this->righe !== null) {
            return $this->righe;
        }

        $mappate = [];
        $chiavi = [];
        foreach ($this->fetchRighe() as $data) {
            $riga = $this->mapRiga($data);
            if ($riga !== null) {
                $mappate[] = $riga;
                $chiavi[] = \OpenPABootstrapItalia\Anac\DateRules::sortKey($riga['DATA']);
            }
        }
        if (!empty($mappate)) {
            $indici = array_keys($mappate);
            array_multisort(
                $chiavi, SORT_DESC, SORT_NUMERIC,
                $indici, SORT_ASC, SORT_NUMERIC,
                $mappate
            );
        }

        return $this->righe = $mappate;
    }

    /**
     * Due passate (D21): prima gli obbligatori vuoti su TUTTA la riga
     * (esclusione e banner), poi i formati (eccezione). Cosi' una riga gia'
     * incompleta non fa fallire l'export per una data illeggibile.
     *
     * @return array|null null se la riga va esclusa (registrata in excluded())
     */
    private function mapRiga(array $data)
    {
        $numero = trim((string)($data['numero'] ?? ''));
        $etichetta = function ($dataAdozione) use ($numero) {
            return ($numero !== '' ? $numero : 'senza numero') . ' (' . ($dataAdozione ?: 'senza data') . ')';
        };
        $nomeCampo = function ($campo) {
            return isset(self::ETICHETTE[$campo]) ? self::ETICHETTE[$campo] : str_replace('_', ' ', $campo);
        };

        $riga = [];
        foreach (self::CAMPI as $colonna => list($campo, , $obbligatorio)) {
            $riga[$colonna] = trim((string)($data[$campo] ?? ''));
            if ($riga[$colonna] === '' && $obbligatorio) {
                $this->excluded()->add(
                    $etichetta(trim((string)($data['data_adozione'] ?? ''))),
                    'manca il campo ' . $nomeCampo($campo)
                );

                return null;
            }
        }

        foreach (self::CAMPI as $colonna => list($campo, , , $tipo)) {
            if ($riga[$colonna] === '') {
                continue;
            }
            if ($tipo === 'data') {
                try {
                    $riga[$colonna] = \OpenPABootstrapItalia\Anac\DateRules::parseData($riga[$colonna]);
                } catch (\OpenPABootstrapItalia\Anac\InvalidDateException $e) {
                    $this->excluded()->add(
                        $etichetta(trim((string)($data['data_adozione'] ?? ''))),
                        $e->forField('il campo ' . $nomeCampo($campo))
                    );

                    return null;
                }
            } elseif ($tipo === 'importo' && !preg_match(self::PATTERN_IMPORTO, $riga[$colonna])) {
                // Il tipo "amount" del dataset normalizza su form, API e import:
                // qui arriva solo un dato scritto saltando il normalizer. Errore
                // con numero e campo, invece di quello generico del validator.
                throw new \OpenPABootstrapItalia\Anac\InvalidVocabolarioException(
                    "Importo '{$riga[$colonna]}' non valido nel campo " . self::ETICHETTE[$campo] . " del provvedimento '{$numero}': formato atteso 1.234,56"
                );
            }
        }

        // Validato su ogni riga: anche il CSV deve contenere solo url conformi
        // a commons Url (pattern ^https?:// case-sensitive + format uri, che
        // justinrainbow/json-schema verifica con FILTER_VALIDATE_URL).
        $url = $riga['PROVVEDIMENTO'];
        if (!preg_match('#^https?://#', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new \OpenPABootstrapItalia\Anac\InvalidVocabolarioException(
                "Link '{$url}' non valido per il provvedimento '{$numero}': serve un indirizzo completo che inizi con https:// (minuscolo), senza spazi"
            );
        }

        return $riga;
    }

    public function toCsv()
    {
        $lines = [\OpenPABootstrapItalia\Anac\CsvLineBuilder::line(array_keys(self::CAMPI))];
        foreach ($this->righe() as $riga) {
            $lines[] = \OpenPABootstrapItalia\Anac\CsvLineBuilder::line(array_values($riga));
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @return string|null null se nessuna riga pubblicabile (minItems: 1)
     */
    public function toJson($dataPrimaPubblicazione, $dataUltimaModifica)
    {
        $righe = $this->righe();
        if (empty($righe)) {
            return null;
        }

        $provvedimenti = [];
        foreach ($righe as $riga) {
            $provvedimento = [];
            foreach (self::CAMPI as $colonna => list(, $chiave)) {
                if ($riga[$colonna] !== '') {
                    $provvedimento[$chiave] = $riga[$colonna];
                }
            }
            $provvedimenti[] = $provvedimento;
        }

        $json = json_encode([
            '$schema' => self::SCHEMA_URL,
            'intestazione' => [
                'amministrazione' => \OpenPABootstrapItalia\Anac\IntestazioneProvider::getAmministrazione(),
                'dataPrimaPubblicazione' => $dataPrimaPubblicazione,
                'dataUltimaModifica' => $dataUltimaModifica,
            ],
            'provvedimenti' => $provvedimenti,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        \OpenPABootstrapItalia\Anac\JsonSchemaValidator::validate(self::SCHEMA_FILENAME, $json);

        return $json;
    }
}
