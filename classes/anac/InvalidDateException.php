<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Data o anno non valido per un export ANAC. Porta il valore letto e il motivo, cosi' il serializer puo' escludere
 * la riga e il banner dire al redattore cosa correggere.
 */
class InvalidDateException extends \Exception
{
    const VUOTA = 'vuota';
    const FORMATO = 'formato';
    const FORMATO_ANNO = 'formato_anno';
    const INESISTENTE = 'inesistente';
    const ANNO_MINIMO = 'anno_minimo';

    private $reason;

    private $value;

    /**
     * @param string $reason una delle costanti della classe
     * @param string $value valore letto dal dato (gia' convertito a testo)
     */
    public function __construct($reason, $value)
    {
        $this->reason = $reason;
        $this->value = (string)$value;
        parent::__construct(
            $reason === self::VUOTA ? 'valore mancante' : "'{$this->value}' " . $this->describe()
        );
    }

    public function getReason()
    {
        return $this->reason;
    }

    public function getValue()
    {
        return $this->value;
    }

    /**
     * Motivo completo per una riga esclusa, con il nome del campo.
     * Es. forField('la data di adozione') => "la data di adozione '31/02/2025' non esiste nel calendario",
     * oppure "manca la data di adozione".
     *
     * @param string $fieldLabel nome del campo con articolo (es. "la data di adozione", "l'anno")
     * @return string
     */
    public function forField($fieldLabel)
    {
        if ($this->reason === self::VUOTA) {
            return 'manca ' . $fieldLabel;
        }

        return "$fieldLabel '{$this->value}' " . $this->describe();
    }

    /**
     * Motivo in italiano semplice, senza il valore: per l'elenco delle righe escluse nel banner.
     *
     * @return string
     */
    public function describe()
    {
        switch ($this->reason) {
            case self::VUOTA:
                return 'manca';
            case self::INESISTENTE:
                return 'non esiste nel calendario';
            case self::ANNO_MINIMO:
                return 'è anteriore al ' . DateRules::ANNO_MINIMO . ' (minimo previsto dallo schema ANAC)';
            case self::FORMATO_ANNO:
                return 'non è un anno valido (servono quattro cifre, per esempio 2024)';
            default:
                return 'non è scritto nel formato gg/mm/aaaa';
        }
    }
}
