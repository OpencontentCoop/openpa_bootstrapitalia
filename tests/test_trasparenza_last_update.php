<?php
/**
 * Test di TrasparenzaLastUpdate::resolve() (logica pura, nessun kernel eZ).
 * Run: php tests/test_trasparenza_last_update.php
 */

require __DIR__ . '/../classes/TrasparenzaLastUpdate.php';

$passed = 0;
$failed = 0;
function check($label, $expected, $actual)
{
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
        return;
    }
    $failed++;
    echo "FAIL $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}

check('pagina 100, figli 200 -> 200', 200, TrasparenzaLastUpdate::resolve(100, 200));
check('pagina 300, figli 200 -> 300', 300, TrasparenzaLastUpdate::resolve(300, 200));
check('pagina 0, figli 200 -> 200', 200, TrasparenzaLastUpdate::resolve(0, 200));
check('pagina 100, figli 0 -> 100', 100, TrasparenzaLastUpdate::resolve(100, 0));
check('nessun valore -> 0', 0, TrasparenzaLastUpdate::resolve(0, 0));
check('valore negativo -> 0', 0, TrasparenzaLastUpdate::resolve(-5, 0));
check('tabella live piu\' recente', 400, TrasparenzaLastUpdate::resolve(100, 200, [150, 400]));
check('tabella live a 0 o negativa ignorata', 200, TrasparenzaLastUpdate::resolve(100, 200, [0, -1]));
check('tabella live vuota', 200, TrasparenzaLastUpdate::resolve(100, 200, []));
check('export piu\' recente', 500, TrasparenzaLastUpdate::resolve(100, 200, [], [500]));
check('export a 0 ignorato', 200, TrasparenzaLastUpdate::resolve(100, 200, [150], [0]));
check('il tipo restituito e\' sempre int', true, is_int(TrasparenzaLastUpdate::resolve(0, 0)));

// --- exportTimestamp(): data e ora dell'ultima pubblicazione di un export
date_default_timezone_set('Europe/Rome');
$now = mktime(12, 0, 0, 12, 22, 2026);
check('data e ora', mktime(9, 30, 0, 12, 20, 2026), TrasparenzaLastUpdate::exportTimestamp('20/12/2026', '09:30', $now));
check('senza ora: fine giornata (mai per difetto)', mktime(23, 59, 59, 12, 20, 2026), TrasparenzaLastUpdate::exportTimestamp('20/12/2026', null, $now));
check('ora vuota come assente', mktime(23, 59, 59, 12, 20, 2026), TrasparenzaLastUpdate::exportTimestamp('20/12/2026', '', $now));
check('senza ora, oggi: non supera adesso', $now, TrasparenzaLastUpdate::exportTimestamp('22/12/2026', null, $now));
check('data assente', 0, TrasparenzaLastUpdate::exportTimestamp(null, '09:30', $now));
check('data vuota', 0, TrasparenzaLastUpdate::exportTimestamp('', null, $now));
check('data non valida', 0, TrasparenzaLastUpdate::exportTimestamp('31/02/2026', null, $now));
check('testo qualunque', 0, TrasparenzaLastUpdate::exportTimestamp('ieri', null, $now));
check('ora non valida: fine giornata', mktime(23, 59, 59, 12, 20, 2026), TrasparenzaLastUpdate::exportTimestamp('20/12/2026', '25:99', $now));

check('tracking corrotto (array al posto della data): 0, nessun errore', 0, TrasparenzaLastUpdate::exportTimestamp(['20/12/2026'], null, $now));
check('tracking corrotto (ora come array): fine giornata', mktime(23, 59, 59, 12, 20, 2026), TrasparenzaLastUpdate::exportTimestamp('20/12/2026', ['09:30'], $now));

echo "\n$passed controlli ok, $failed falliti\n";
exit($failed === 0 ? 0 : 1);
