<?php
/**
 * Selezione delle righe da inserire in BootstrapItaliaInstallerUtils::seedDatasetRows (cms#484): idempotente per
 * link, nessun kernel eZ. Run: php tests/test_seed_dataset_rows.php
 */

require __DIR__ . '/../classes/BootstrapItaliaInstallerUtils.php';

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

$tuel = ['riferimento' => 'Decreto legislativo 18 agosto 2000, n. 267', 'link' => 'https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2000-08-18;267'];
$tupi = ['riferimento' => 'Decreto legislativo 30 marzo 2001, n. 165', 'link' => 'https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2001-03-30;165'];
$seed = [$tuel, $tupi];

check('dataset vuoto: entrambe', [$tuel, $tupi], BootstrapItaliaInstallerUtils::missingRows([], $seed));
check('una gia presente: solo l\'altra', [$tupi], BootstrapItaliaInstallerUtils::missingRows([['riferimento' => 'altro titolo', 'link' => $tuel['link']]], $seed));
check('entrambe presenti: nessuna', [], BootstrapItaliaInstallerUtils::missingRows([$tuel, $tupi], $seed));
check(
    'stesso link con spazi e maiuscole diverse conta come presente',
    [$tupi],
    BootstrapItaliaInstallerUtils::missingRows([['link' => '  ' . strtoupper($tuel['link']) . ' ']], $seed)
);
check('righe esistenti senza link non bloccano nulla', [$tuel, $tupi], BootstrapItaliaInstallerUtils::missingRows([['riferimento' => 'x'], ['link' => null]], $seed));
check('altre righe del redattore non interferiscono', [$tuel, $tupi], BootstrapItaliaInstallerUtils::missingRows([['riferimento' => 'LR 10/2014', 'link' => 'https://regione.example/lr10']], $seed));
check('seed con la stessa riga due volte: una sola', [$tuel], BootstrapItaliaInstallerUtils::missingRows([], [$tuel, $tuel]));
check('seed vuoto: nessuna', [], BootstrapItaliaInstallerUtils::missingRows([$tuel], []));

echo "\n$passed controlli ok, $failed falliti\n";
exit($failed === 0 ? 0 : 1);
