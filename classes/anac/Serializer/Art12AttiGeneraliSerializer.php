<?php

namespace OpenPABootstrapItalia\Anac\Serializer;

use OpenPABootstrapItalia\Anac\CsvLineBuilder;
use OpenPABootstrapItalia\Anac\InvalidVocabolarioException;

/**
 * art.12 co.1 e 2 - Atti generali (cms#484), schema `art.12-pa` (profilo C1, ad adesione volontaria).
 *
 * Questa classe tratta i tre blocchi che arrivano da un dataset bloccato: riferimenti normativi, atti
 * amministrativi generali, statuti e leggi regionali. Gli altri tre blocchi (codice di comportamento, documenti di
 * programmazione, atti degli organismi indipendenti di valutazione) li produce Art12DocumentiSerializer; lo
 * scadenzario (co.1-bis) e' un file a parte, vedi Art12Serializer.
 *
 * Le funzioni di mapping e di CSV sono statiche e pure (nessun accesso a eZ), cosi' si provano senza kernel.
 * Una riga non valida (link non http/https, tipo fuori vocabolario, campo obbligatorio vuoto, data inesistente)
 * fa fallire l'export con InvalidVocabolarioException e un messaggio che dice quale valore e quale campo: stesso
 * criterio di Art12Serializer, meglio non pubblicare che pubblicare un file non valido per ANAC.
 *
 * Schema reale (verificato su art.12-v1.0.schema.json, non sulla pagina guida): ogni blocco e' un array con
 * minItems 1, quindi un blocco senza righe non si emette.
 */
class Art12AttiGeneraliSerializer
{
    const SCHEMA_IDENTIFIER_CSV_RIF = 'art.12-rif';
    const SCHEMA_IDENTIFIER_CSV_ATTI_GEN = 'art.12-atti-gen';
    const SCHEMA_IDENTIFIER_CSV_STATUTI = 'art.12-statuti';
    const SCHEMA_IDENTIFIER_CSV_AS = 'art.12-as';
    const SCHEMA_IDENTIFIER_JSON = 'art.12-pa';

    /** remote_id dei tre dataset (installati dal modulo trasparenza-additional-anac-schemes). */
    const DATASET_RIFERIMENTI = 'riferimenti_normativi';
    const DATASET_ATTI_GENERALI = 'atti_amministrativi_generali';
    const DATASET_STATUTI = 'statuti_leggi_regionali';

    /** Ambito soggettivo: per i Comuni e' sempre "Pubbliche amministrazioni" (nessun dato, file costante). */
    const AMBITO_SOGGETTIVO = 'Pubbliche amministrazioni';
    const SCHEMA_URL = 'https://guida-servizi.anticorruzione.it/help/trasparenza/schemi/json/art.12-v1.0.schema.json';

    const TIPI_ATTO_GENERALE = [
        'Direttiva', 'Atto di indirizzo', 'Circolare', 'Programma', 'Istruzione',
        'Decreto', 'Determinazione', 'Nota', 'Provvedimento', 'Altro',
    ];

    const TIPI_STATUTO = ['Statuto', 'Legge regionale', 'Atto organizzativo'];

    /**
     * Righe di un dataset (campo csv_resource), nell'ordine restituito dal motore di ricerca. Stessa lettura paginata a 200 di
     * Art12Serializer::fetchRigheGrezze(), che qui non si riusa perche' e' legata al suo attributo.
     *
     * @param \eZContentObjectAttribute|null $csvResource null (dataset non installato) = nessuna riga
     * @return array[] elenco dei dati grezzi di ogni riga
     */
    public static function fetchRighe(\eZContentObjectAttribute $csvResource = null)
    {
        if ($csvResource === null) {
            return [];
        }

        $repository = new \OpendataDatasetSearchableRepository($csvResource);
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
     * @param array $data riga del dataset: riferimento, link
     * @return array riferimento, link
     * @throws InvalidVocabolarioException
     */
    public static function mapRiferimento(array $data)
    {
        return [
            'riferimento' => self::required($data, 'riferimento'),
            'link' => self::url($data, 'link'),
        ];
    }

    /**
     * @param array $data riga del dataset: tipo_atto, denominazione, data, link
     * @return array tipoAtto, denominazione, data, link
     * @throws InvalidVocabolarioException
     * @throws \OpenPABootstrapItalia\Anac\InvalidDateException data non valida: riga da escludere
     */
    public static function mapAttoGenerale(array $data)
    {
        // prima la data: una riga con la data non valida si esclude, anche se ha altri problemi
        $dataAtto = self::data($data, 'data');

        return [
            'tipoAtto' => self::vocabolario($data, 'tipo_atto', self::TIPI_ATTO_GENERALE, 'atti amministrativi generali'),
            'denominazione' => self::required($data, 'denominazione'),
            'data' => $dataAtto,
            'link' => self::url($data, 'link'),
        ];
    }

    /**
     * @param array $data riga del dataset: tipo_atto, numero, data, link
     * @return array tipoAtto, numero, data, link
     * @throws InvalidVocabolarioException
     * @throws \OpenPABootstrapItalia\Anac\InvalidDateException data non valida: riga da escludere
     */
    public static function mapStatuto(array $data)
    {
        // prima la data: una riga con la data non valida si esclude, anche se ha altri problemi
        $dataStatuto = self::data($data, 'data');

        return [
            'tipoAtto' => self::vocabolario($data, 'tipo_atto', self::TIPI_STATUTO, 'statuti'),
            'numero' => self::required($data, 'numero'),
            'data' => $dataStatuto,
            'link' => self::url($data, 'link'),
        ];
    }

    /** @param array[] $mapped righe gia' passate da mapRiferimento() */
    public static function toCsvRif(array $mapped)
    {
        return self::csv(['RIFERIMENTO_NORMATIVO', 'LINK'], $mapped, ['riferimento', 'link']);
    }

    /** @param array[] $mapped righe gia' passate da mapAttoGenerale() */
    public static function toCsvAttiGen(array $mapped)
    {
        return self::csv(['TIPO_ATTO', 'DENOMINAZIONE', 'DATA', 'LINK'], $mapped, ['tipoAtto', 'denominazione', 'data', 'link']);
    }

    /** @param array[] $mapped righe gia' passate da mapStatuto() */
    public static function toCsvStatuti(array $mapped)
    {
        return self::csv(['TIPO_ATTO', 'NUMERO', 'DATA', 'LINK'], $mapped, ['tipoAtto', 'numero', 'data', 'link']);
    }

    /**
     * Ordine dei blocchi nel JSON, come nello schema (SchemaPubblicheAmministrazioni, prima alternativa del oneOf).
     */
    const BLOCCHI_JSON = [
        'riferimentiNormativi',
        'attiGenerali',
        'codiceDisciplinare',
        'documentiProgrammazione',
        'attiOrganismiIndipendentiDiValutazione',
        'statuti',
    ];

    /**
     * JSON `art.12-pa`. I blocchi vuoti o assenti non compaiono (ogni array ha minItems 1 nello schema); senza
     * nessun blocco `attiPubblicheAmministrazioni` e' un oggetto vuoto, che lo schema ammette: serve `stdClass`,
     * un array PHP vuoto verrebbe scritto `[]` e non sarebbe valido (stesso criterio di Art12Serializer::toJsonPa1Bis).
     * Lo scadenzario non e' qui: lo schema lo vuole in un file a parte (`art.12-pa-1bis`).
     *
     * @param string $dataPrimaPubblicazione gg/mm/aaaa
     * @param string $dataUltimaModifica gg/mm/aaaa
     * @param array $blocchi chiavi opzionali di BLOCCHI_JSON: array di righe mappate (mapRiferimento, mapAttoGenerale,
     *        mapProgrammazione, mapStatuto), per codiceDisciplinare l'array di selectCodice(), per
     *        attiOrganismiIndipendentiDiValutazione la stringa URL; altre chiavi si ignorano
     * @param array|null $amministrazione null = IntestazioneProvider::getAmministrazione() (serve eZ)
     * @return string
     */
    public static function toJsonPa($dataPrimaPubblicazione, $dataUltimaModifica, array $blocchi, array $amministrazione = null)
    {
        $atti = [];
        foreach (self::BLOCCHI_JSON as $key) {
            if (!isset($blocchi[$key])) {
                continue;
            }
            $value = $blocchi[$key];
            if ($value === [] || $value === '' || $value === null) {
                continue;
            }
            $atti[$key] = $value;
        }

        $data = [
            '$schema' => self::SCHEMA_URL,
            'intestazione' => [
                'amministrazione' => $amministrazione !== null
                    ? $amministrazione
                    : \OpenPABootstrapItalia\Anac\IntestazioneProvider::getAmministrazione(),
                'dataPrimaPubblicazione' => $dataPrimaPubblicazione,
                'dataUltimaModifica' => $dataUltimaModifica,
            ],
            'attiPubblicheAmministrazioni' => empty($atti) ? new \stdClass() : $atti,
        ];

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** `art.12-as`: file costante, come Art29Serializer::toCsvAs(). */
    public static function toCsvAmbitoSoggettivo()
    {
        return CsvLineBuilder::line(['AMBITO_SOGGETTIVO']) . "\n" . CsvLineBuilder::line([self::AMBITO_SOGGETTIVO]) . "\n";
    }

    private static function csv(array $header, array $rows, array $keys)
    {
        $lines = [CsvLineBuilder::line($header)];
        foreach ($rows as $row) {
            $lines[] = CsvLineBuilder::line(array_map(function ($key) use ($row) {
                return $row[$key];
            }, $keys));
        }

        return implode("\n", $lines) . "\n";
    }

    private static function required(array $data, $field)
    {
        $value = trim((string)(isset($data[$field]) ? $data[$field] : ''));
        if ($value === '') {
            throw new InvalidVocabolarioException(
                "Il campo '{$field}' e' obbligatorio nello schema ANAC art.12 e la riga lo ha vuoto"
            );
        }

        return $value;
    }

    private static function url(array $data, $field)
    {
        $value = trim((string)(isset($data[$field]) ? $data[$field] : ''));
        if (!preg_match('/^https?:\/\/\S+$/', $value)) {
            throw new InvalidVocabolarioException(
                "Valore '{$value}' non valido per il campo '{$field}': deve essere un URL completo con http:// o https:// "
                . "(schema ANAC art.12, definizione commons 'Url')"
            );
        }

        return $value;
    }

    private static function vocabolario(array $data, $field, array $ammessi, $blocco)
    {
        $raw = (string)(isset($data[$field]) ? $data[$field] : '');
        $normalized = mb_strtolower(trim($raw), 'UTF-8');
        foreach ($ammessi as $valoreCanonico) {
            if ($normalized === mb_strtolower($valoreCanonico, 'UTF-8')) {
                return $valoreCanonico;
            }
        }

        throw new InvalidVocabolarioException(
            "Valore '{$raw}' non ammesso per il campo '{$field}' (vocabolario ANAC schema art.12, {$blocco}): "
            . implode(', ', $ammessi)
        );
    }

    /**
     * Data in formato gg/mm/aaaa, con le regole comuni di \OpenPABootstrapItalia\Anac\DateRules (g/m/aaaa o
     * gg/mm/aaaa, data esistente, anno dal 2000). La riga con una data non valida non e' un errore dell'intero
     * schema: chi chiama la esclude e la segnala al redattore.
     *
     * @throws \OpenPABootstrapItalia\Anac\InvalidDateException
     */
    private static function data(array $data, $field)
    {
        return \OpenPABootstrapItalia\Anac\DateRules::parseData(isset($data[$field]) ? $data[$field] : '');
    }
}
