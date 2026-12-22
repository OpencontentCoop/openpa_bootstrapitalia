<?php

/**
 * Data "Ultimo aggiornamento" di una pagina di trasparenza: logica pura,
 * nessuna dipendenza dal kernel eZ (testabile da solo).
 *
 * La data e' la piu' recente tra le fonti che la pagina mostra; sbagliare per
 * eccesso e' accettato, per difetto no. Le fonti sono scelte da chi chiama
 * (vedi ObjectHandlerServiceContentTrasparenza::getLastUpdate()).
 */
class TrasparenzaLastUpdate
{
    /**
     * @param int $objectModified data di modifica dell'oggetto pagina
     * @param int $childrenModified data scelta con la regola delle sottopagine
     * @param int[] $liveModified date delle tabelle live attive sulla pagina
     * @param int[] $exportModified date di pubblicazione degli export della pagina
     * @return int timestamp, 0 se nessuna fonte ha un valore positivo
     */
    public static function resolve(
        int $objectModified,
        int $childrenModified,
        array $liveModified = [],
        array $exportModified = []
    ): int {
        $values = array_merge([$objectModified, $childrenModified], $liveModified, $exportModified);
        $latest = 0;
        foreach ($values as $value) {
            $value = (int)$value;
            if ($value > $latest) {
                $latest = $value;
            }
        }

        return $latest;
    }

    /**
     * Data e ora di pubblicazione di un export ('gg/mm/aaaa', 'hh:mm') come
     * timestamp. Senza ora valida si usa la fine della giornata (meglio per
     * eccesso che per difetto), ma mai oltre $now.
     *
     * @param mixed $date stringa 'gg/mm/aaaa' (qualunque altro tipo vale come assente)
     * @param mixed $time stringa 'hh:mm' (qualunque altro tipo vale come assente)
     * @return int 0 se la data manca o non e' valida
     */
    public static function exportTimestamp($date, $time, int $now): int
    {
        // Un tracking corrotto (valori non testuali) non deve rompere la pagina pubblica.
        if (!is_string($date)) {
            return 0;
        }
        $time = is_string($time) ? $time : '';
        $date = trim($date);
        if ($date === '' || !preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $date, $d)) {
            return 0;
        }
        if (!checkdate((int)$d[2], (int)$d[1], (int)$d[3])) {
            return 0;
        }
        $hour = 23;
        $minute = 59;
        $second = 59;
        if (preg_match('#^(\d{1,2}):(\d{2})$#', trim($time), $t) && (int)$t[1] <= 23 && (int)$t[2] <= 59) {
            $hour = (int)$t[1];
            $minute = (int)$t[2];
            $second = 0;
        }
        $timestamp = mktime($hour, $minute, $second, (int)$d[2], (int)$d[1], (int)$d[3]);

        return $timestamp === false ? 0 : min($timestamp, $now);
    }
}
