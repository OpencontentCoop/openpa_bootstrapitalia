<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Regole uniche per date e anni degli export ANAC (commons-v1.0: `Data` e `Anno`).
 * Logica pura, senza kernel eZ.
 *
 * - Data in ingresso: `g/m/aaaa` o `gg/mm/aaaa` (quello che salvano i campi "date" dei dataset). Niente date ISO,
 *   timestamp o numeri di sole cifre: "20250610" diventerebbe una data del 1970.
 * - Data in uscita: sempre `GG/MM/AAAA`.
 * - La data deve esistere (`checkdate`: lo schema ANAC controlla solo la forma, "31/02/2025" passerebbe) e avere
 *   anno >= ANNO_MINIMO (il pattern di ANAC accetta solo anni da 2000).
 * - Anno: intero di 4 cifre da ANNO_MINIMO a ANNO_MASSIMO.
 *
 * Una riga con un valore non valido si esclude dall'export e si segnala al redattore (vedi ExcludedRows): chi
 * chiama prende InvalidDateException, oppure usa tryParse*() e controlla null.
 */
class DateRules
{
    /** commons#/definitions/Anno minimum, e anno minimo di commons#/definitions/Data */
    const ANNO_MINIMO = 2000;

    /** commons#/definitions/Anno maximum */
    const ANNO_MASSIMO = 9999;

    /**
     * @param mixed $raw
     * @return string GG/MM/AAAA
     * @throws InvalidDateException
     */
    public static function parseData($raw)
    {
        $value = self::toText($raw);
        if ($value === '') {
            throw new InvalidDateException(InvalidDateException::VUOTA, '');
        }
        if (!preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $m)) {
            throw new InvalidDateException(InvalidDateException::FORMATO, $value);
        }
        list(, $giorno, $mese, $anno) = $m;
        if (!checkdate((int)$mese, (int)$giorno, (int)$anno)) {
            throw new InvalidDateException(InvalidDateException::INESISTENTE, $value);
        }
        if ((int)$anno < self::ANNO_MINIMO) {
            throw new InvalidDateException(InvalidDateException::ANNO_MINIMO, $value);
        }

        return sprintf('%02d/%02d/%04d', (int)$giorno, (int)$mese, (int)$anno);
    }

    /**
     * @param mixed $raw
     * @return string|null null se la data non e' valida
     */
    public static function tryParseData($raw)
    {
        try {
            return self::parseData($raw);
        } catch (InvalidDateException $e) {
            return null;
        }
    }

    /**
     * @param mixed $raw
     * @return int
     * @throws InvalidDateException
     */
    public static function parseAnno($raw)
    {
        $value = self::toText($raw);
        if ($value === '') {
            throw new InvalidDateException(InvalidDateException::VUOTA, '');
        }
        if (!preg_match('/^\d{4}$/', $value)) {
            throw new InvalidDateException(InvalidDateException::FORMATO_ANNO, $value);
        }
        $anno = (int)$value;
        if ($anno < self::ANNO_MINIMO) {
            throw new InvalidDateException(InvalidDateException::ANNO_MINIMO, $value);
        }

        return $anno;
    }

    /**
     * @param mixed $raw
     * @return int|null null se l'anno non e' valido
     */
    public static function tryParseAnno($raw)
    {
        try {
            return self::parseAnno($raw);
        } catch (InvalidDateException $e) {
            return null;
        }
    }

    /**
     * Per gli attributi di contenuto (ezdate, ezdatetime, publication_start_time...), che sono timestamp.
     *
     * @param int $timestamp
     * @return string GG/MM/AAAA
     */
    public static function fromTimestamp($timestamp)
    {
        return date('d/m/Y', (int)$timestamp);
    }

    /**
     * Chiave per ordinare date GG/MM/AAAA gia' normalizzate: aaaammgg.
     *
     * @param string $data
     * @return int
     */
    public static function sortKey($data)
    {
        return (int)(substr($data, 6, 4) . substr($data, 3, 2) . substr($data, 0, 2));
    }

    private static function toText($raw)
    {
        if ($raw === null || is_array($raw) || is_object($raw)) {
            return '';
        }

        return trim((string)$raw);
    }
}
