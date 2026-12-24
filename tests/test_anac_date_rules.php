<?php
/**
 * Test di Anac\DateRules (logica pura, nessun kernel eZ).
 *
 * Run (container):
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_anac_date_rules.php 2>&1); echo "$OUT"'
 */

require __DIR__ . '/../classes/anac/InvalidDateException.php';
require __DIR__ . '/../classes/anac/DateRules.php';

use OpenPABootstrapItalia\Anac\DateRules;
use OpenPABootstrapItalia\Anac\InvalidDateException;

$PASSED = 0;
$FAILED = 0;
function check($label, $expected, $actual)
{
    global $PASSED, $FAILED;
    if ($expected === $actual) {
        $PASSED++;

        return;
    }
    $FAILED++;
    echo "FAIL $label\n  atteso:  " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}

function reasonOf(callable $fn)
{
    try {
        $fn();
    } catch (InvalidDateException $e) {
        return $e->getReason();
    }

    return null;
}

// --- parseData: formati ammessi
check('gg/mm/aaaa', '01/07/2024', DateRules::parseData('01/07/2024'));
check('g/m/aaaa', '01/07/2024', DateRules::parseData('1/7/2024'));
check('g/mm/aaaa', '01/12/2024', DateRules::parseData('1/12/2024'));
check('spazi attorno', '01/07/2024', DateRules::parseData('  1/7/2024 '));
check('29/02/2024 (bisestile)', '29/02/2024', DateRules::parseData('29/02/2024'));
check('anno 2000 ok', '01/01/2000', DateRules::parseData('1/1/2000'));
check('ultimo giorno', '31/12/2099', DateRules::parseData('31/12/2099'));

// --- parseData: valori non ammessi (stesso esito ovunque)
$bad = [
    'vuota' => ['', '   ', null],
    'formato' => ['2024-07-01', '2024-07-01 10:00', '20250610', '45000', '01-07-2024', '01.07.2024', '1/7/24', 'abc', '1/7/2024 10:00', '01/07/2024x', 1719828000, 20250610],
    'inesistente' => ['29/02/2100', '31/02/2025', '31/04/2025', '00/05/2025', '15/13/2025', '15/00/2025'],
    'anno_minimo' => ['31/12/1999', '01/01/0001', '01/01/1000'],
];
foreach ($bad as $reason => $values) {
    foreach ($values as $v) {
        $label = "parseData(" . var_export($v, true) . ")";
        check("$label lancia $reason", $reason, reasonOf(function () use ($v) { DateRules::parseData($v); }));
        check("tryParseData(" . var_export($v, true) . ") null", null, DateRules::tryParseData($v));
    }
}
check('tryParseData valida', '29/02/2024', DateRules::tryParseData('29/02/2024'));

// --- l'eccezione porta valore e messaggio leggibile
try {
    DateRules::parseData('31/02/2025');
} catch (InvalidDateException $e) {
    check('getValue', '31/02/2025', $e->getValue());
    check('messaggio cita il valore', true, strpos($e->getMessage(), '31/02/2025') !== false);
    check('describe non vuoto', true, $e->describe() !== '');
}

// --- parseAnno
check('anno 2025', 2025, DateRules::parseAnno('2025'));
check('anno con spazi', 2025, DateRules::parseAnno(' 2025 '));
check('anno int', 2025, DateRules::parseAnno(2025));
check('anno 2000', 2000, DateRules::parseAnno('2000'));
check('anno 9999', 9999, DateRules::parseAnno('9999'));
foreach (['' => 'vuota', '1999' => 'anno_minimo', '0' => 'formato_anno', '-3' => 'formato_anno', '20255' => 'formato_anno', 'abc' => 'formato_anno', '2025.0' => 'formato_anno', '202' => 'formato_anno', '2025a' => 'formato_anno'] as $v => $reason) {
    $v = (string)$v;
    check("parseAnno('$v') lancia $reason", $reason, reasonOf(function () use ($v) { DateRules::parseAnno($v); }));
    check("tryParseAnno('$v') null", null, DateRules::tryParseAnno($v));
}
check('parseAnno(null) vuota', 'vuota', reasonOf(function () { DateRules::parseAnno(null); }));

// --- fromTimestamp / sortKey
$ts = mktime(12, 0, 0, 7, 1, 2024);
check('fromTimestamp', '01/07/2024', DateRules::fromTimestamp($ts));
check('sortKey', 20240701, DateRules::sortKey('01/07/2024'));
check('sortKey ordina', true, DateRules::sortKey('31/12/2023') < DateRules::sortKey('01/01/2024'));

check('costante anno minimo', 2000, DateRules::ANNO_MINIMO);

echo "\n{$PASSED} controlli ok, {$FAILED} falliti\n";
exit($FAILED > 0 ? 1 : 0);
