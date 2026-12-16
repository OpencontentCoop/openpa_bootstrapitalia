<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Righe di un dataset escluse da un export ANAC perche' hanno una data, un anno o un campo obbligatorio non
 * validi, e messaggio unico per il banner dei redattori.
 *
 * La stessa riga si segnala una volta sola anche se la leggono sia il CSV sia il JSON (chiave = ambito + etichetta + motivo;
 * righe con la stessa etichetta ma motivo diverso restano distinte). L'ambito serve quando un serializer gestisce piu' dataset (art.32).
 */
class ExcludedRows
{
    /** Righe elencate nel messaggio; le altre si contano ("e altre N") */
    const MAX_LISTED = 10;

    private $singular;

    private $plural;

    private $feminine;

    private $mergeSameLabel;

    /** @var array chiave "<ambito>|<etichetta>" => ['scope' => , 'label' => , 'reason' => ] */
    private $rows = [];

    /**
     * @param string $singular sostantivo al singolare, minuscolo (es. 'riga', 'provvedimento')
     * @param string $plural sostantivo al plurale (es. 'righe', 'provvedimenti')
     * @param bool $feminine genere del sostantivo, per concordare "pubblicata/o" e "visibile/i"
     * @param bool $mergeSameLabel true (default): stessa etichetta, stesso motivo e stesso ambito = stessa riga, serve
     *        quando CSV e JSON rileggono il dataset e segnalano due volte la stessa riga. false: ogni add() e' una
     *        riga, per i serializer che leggono le righe una volta sola e possono avere due righe con la stessa etichetta
     */
    public function __construct($singular = 'riga', $plural = 'righe', $feminine = true, $mergeSameLabel = true)
    {
        $this->mergeSameLabel = (bool)$mergeSameLabel;
        $this->singular = $singular;
        $this->plural = $plural;
        $this->feminine = (bool)$feminine;
    }

    /**
     * @param string $label come il redattore riconosce la riga (es. numero dell'atto, anno)
     * @param string $reason cosa non va, in italiano semplice (es. InvalidDateException::describe())
     * @param string $scope dataset o parte dello schema, se il serializer ne gestisce piu' di uno
     */
    public function add($label, $reason, $scope = '')
    {
        $key = $this->mergeSameLabel ? $scope . '|' . $label . '|' . $reason : count($this->rows);
        if (!isset($this->rows[$key])) {
            $this->rows[$key] = ['scope' => $scope, 'label' => $label, 'reason' => $reason];
        }
    }

    /**
     * @param string|null $scope null = tutti gli ambiti
     * @return int
     */
    public function count($scope = null)
    {
        return count($this->filter($scope));
    }

    /**
     * @param string|null $scope
     * @return bool
     */
    public function isEmpty($scope = null)
    {
        return $this->count($scope) === 0;
    }

    /**
     * @param string|null $scope
     * @return array[] ogni elemento: ['scope' => , 'label' => , 'reason' => ]
     */
    public function rows($scope = null)
    {
        return array_values($this->filter($scope));
    }

    /**
     * Messaggio per il banner, null se non ci sono righe escluse.
     *
     * @param string|null $scope
     * @return string|null
     */
    public function message($scope = null)
    {
        $rows = array_values($this->filter($scope));
        $total = count($rows);
        if ($total === 0) {
            return null;
        }

        $listed = [];
        foreach (array_slice($rows, 0, self::MAX_LISTED) as $row) {
            $listed[] = $row['label'] . ': ' . $row['reason'];
        }
        $elenco = implode('; ', $listed);
        if ($total > self::MAX_LISTED) {
            $elenco .= '; e altre ' . ($total - self::MAX_LISTED);
        }

        if ($total === 1) {
            $soggetto = ($this->feminine ? 'Una ' : 'Un ') . $this->singular;
            $verbo = $this->feminine ? 'non è stata pubblicata' : 'non è stato pubblicato';

            return "$soggetto $verbo nell'export ANAC. $elenco. Resta visibile nella pagina.";
        }
        $verbo = $this->feminine ? 'non sono state pubblicate' : 'non sono stati pubblicati';

        return "$total {$this->plural} $verbo nell'export ANAC. $elenco. Restano visibili nella pagina.";
    }

    private function filter($scope)
    {
        if ($scope === null) {
            return $this->rows;
        }

        return array_filter($this->rows, function ($row) use ($scope) {
            return $row['scope'] === $scope;
        });
    }
}
