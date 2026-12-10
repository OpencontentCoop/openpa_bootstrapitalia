<?php
/**
 * Test delle funzioni pure di BootstrapItaliaInstallerUtils usate dalla patch dei dataset ANAC gia' distribuiti
 * (shouldClearDefaultPeriod, enableDatasetApi): nessun kernel eZ.
 * Run: php tests/test_anac_dataset_legacy_defaults.php
 */

require __DIR__ . '/../classes/BootstrapItaliaInstallerUtils.php';

date_default_timezone_set('Europe/Rome');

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

$t = function ($s) {
    return strtotime($s);
};

// shouldClearDefaultPeriod: vero solo se inizio e fine sono valorizzati e cadono nello stesso giorno
check('stesso istante (caso reale, ita-IT)', true, BootstrapItaliaInstallerUtils::shouldClearDefaultPeriod($t('2026-09-28 15:28:45'), $t('2026-09-28 15:28:45')));
check('stessa mezzanotte (caso reale, ger-DE)', true, BootstrapItaliaInstallerUtils::shouldClearDefaultPeriod($t('2026-09-28 00:00:00'), $t('2026-09-28 00:00:00')));
check('stesso giorno, orari diversi', true, BootstrapItaliaInstallerUtils::shouldClearDefaultPeriod($t('2026-09-28 00:00:00'), $t('2026-09-28 23:59:59')));
check('giorni diversi: periodo vero, resta', false, BootstrapItaliaInstallerUtils::shouldClearDefaultPeriod($t('2025-01-01 00:00:00'), $t('2025-12-31 00:00:00')));
check('giorni consecutivi: resta', false, BootstrapItaliaInstallerUtils::shouldClearDefaultPeriod($t('2026-09-28 10:00:00'), $t('2026-09-29 10:00:00')));
check('solo inizio', false, BootstrapItaliaInstallerUtils::shouldClearDefaultPeriod($t('2026-09-28 10:00:00'), null));
check('solo fine', false, BootstrapItaliaInstallerUtils::shouldClearDefaultPeriod(null, $t('2026-09-28 10:00:00')));
check('entrambe null', false, BootstrapItaliaInstallerUtils::shouldClearDefaultPeriod(null, null));
check('entrambe zero (campo vuoto)', false, BootstrapItaliaInstallerUtils::shouldClearDefaultPeriod(0, 0));
check('inizio zero, fine valorizzata', false, BootstrapItaliaInstallerUtils::shouldClearDefaultPeriod(0, $t('2026-09-28 10:00:00')));

// enableDatasetApi: cambia solo apiEnabled
$definition = [
    'apiEnabled' => false,
    'extraUsers' => [12, 34],
    'itemName' => 'item',
    'views' => ['table', 'chart'],
    'fields' => [['identifier' => 'anno', 'type' => 'string']],
];
$expected = $definition;
$expected['apiEnabled'] = true;
check('apiEnabled da false a true, resto identico', $expected, BootstrapItaliaInstallerUtils::enableDatasetApi($definition));
check('gia true: invariata', $expected, BootstrapItaliaInstallerUtils::enableDatasetApi($expected));
$withString = $definition;
$withString['apiEnabled'] = 'false';
check('apiEnabled stringa "false" diventa true booleano', $expected, BootstrapItaliaInstallerUtils::enableDatasetApi($withString));
$withoutKey = $definition;
unset($withoutKey['apiEnabled']);
check('chiave assente: aggiunta a true', array_merge($withoutKey, ['apiEnabled' => true]), BootstrapItaliaInstallerUtils::enableDatasetApi($withoutKey));
check('extraUsers null resta null', ['apiEnabled' => true, 'extraUsers' => null], BootstrapItaliaInstallerUtils::enableDatasetApi(['apiEnabled' => false, 'extraUsers' => null]));

// setDatasetItemName: solo il nome generico "item" viene sostituito
check('item generico sostituito', ['itemName' => 'Pagamento', 'views' => ['table']], BootstrapItaliaInstallerUtils::setDatasetItemName(['itemName' => 'item', 'views' => ['table']], 'Pagamento'));
check('nome scelto dall\'ente resta', ['itemName' => 'Mandato'], BootstrapItaliaInstallerUtils::setDatasetItemName(['itemName' => 'Mandato'], 'Pagamento'));
check('nome vuoto: invariata', ['itemName' => 'item'], BootstrapItaliaInstallerUtils::setDatasetItemName(['itemName' => 'item'], ''));
check('chiave assente: aggiunta', ['itemName' => 'Rilievo'], BootstrapItaliaInstallerUtils::setDatasetItemName([], 'Rilievo'));

// isZeroDate: 0 e' la data 1970 (da riparare), NULL e' il campo vuoto corretto
check('0 intero', true, BootstrapItaliaInstallerUtils::isZeroDate(0));
check('"0" stringa (dal database)', true, BootstrapItaliaInstallerUtils::isZeroDate('0'));
check('NULL: campo vuoto corretto', false, BootstrapItaliaInstallerUtils::isZeroDate(null));
check('stringa vuota', false, BootstrapItaliaInstallerUtils::isZeroDate(''));
check('data valida', false, BootstrapItaliaInstallerUtils::isZeroDate($t('2026-09-28 10:00:00')));

// setDatasetFieldDescriptions: la descrizione indicata sostituisce sempre quella presente
$def = ['fields' => [
    ['identifier' => 'anno', 'label' => 'Anno'],
    ['identifier' => 'oggetto', 'label' => 'Oggetto', 'description' => 'Testo scritto dall\'ente'],
    ['identifier' => 'documento', 'label' => 'Documento', 'description' => '  '],
]];
$res = BootstrapItaliaInstallerUtils::setDatasetFieldDescriptions($def, ['anno' => 'Inserisci l\'anno', 'oggetto' => 'Nuovo testo', 'documento' => 'Inserisci il link']);
check('campo senza descrizione: aggiunta', 'Inserisci l\'anno', $res['fields'][0]['description']);
check('descrizione esistente: sostituita', 'Nuovo testo', $res['fields'][1]['description']);
check('descrizione di soli spazi: sostituita', 'Inserisci il link', $res['fields'][2]['description']);
check('nessuna descrizione indicata: definizione invariata', $def, BootstrapItaliaInstallerUtils::setDatasetFieldDescriptions($def, []));
check('campo non nella definizione: ignorato', $def, BootstrapItaliaInstallerUtils::setDatasetFieldDescriptions($def, ['altro' => 'x']));
check('seconda applicazione: invariata (idempotente)', $res, BootstrapItaliaInstallerUtils::setDatasetFieldDescriptions($res, ['anno' => 'Inserisci l\'anno', 'oggetto' => 'Nuovo testo', 'documento' => 'Inserisci il link']));
check('definizione senza campi: invariata', ['apiEnabled' => true], BootstrapItaliaInstallerUtils::setDatasetFieldDescriptions(['apiEnabled' => true], ['anno' => 'x']));

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
