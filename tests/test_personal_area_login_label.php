<?php
/**
 * Test di PersonalAreaLogin::buildLoginProviderLabel (logica pura, nessun kernel eZ).
 * Run: php tests/test_personal_area_login_label.php
 */

require __DIR__ . '/../classes/bridge/SiteDataStorageTrait.php';
require __DIR__ . '/../classes/bridge/PersonalAreaLogin.php';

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

// default salvato dalla pagina di impostazioni con la sola SPID
check('solo spid', 'SPID', PersonalAreaLogin::buildLoginProviderLabel(
    ['spid' => true, 'cie' => false, 'eidas' => false, 'cns' => false]
));

check('spid e cie', 'SPID/CIE', PersonalAreaLogin::buildLoginProviderLabel(
    ['spid' => true, 'cie' => true, 'eidas' => false, 'cns' => false]
));

check('tutti', 'SPID/CIE/eIDAS/CNS', PersonalAreaLogin::buildLoginProviderLabel(
    ['spid' => true, 'cie' => true, 'eidas' => true, 'cns' => true]
));

// ordine fisso, indipendente da quello delle chiavi
check('ordine fisso', 'SPID/CIE/CNS', PersonalAreaLogin::buildLoginProviderLabel(
    ['cns' => true, 'cie' => true, 'spid' => true]
));

// info.php salva senza la chiave spid (setAccess su array vuoto): SPID c'è comunque
check('senza chiave spid', 'SPID/CIE', PersonalAreaLogin::buildLoginProviderLabel(
    ['cie' => true, 'eidas' => false, 'cns' => false]
));

check('spid non disattivabile', 'SPID', PersonalAreaLogin::buildLoginProviderLabel(['spid' => false]));
check('array vuoto', 'SPID', PersonalAreaLogin::buildLoginProviderLabel([]));

echo "\n$passed passati, $failed falliti\n";
exit($failed === 0 ? 0 : 1);
