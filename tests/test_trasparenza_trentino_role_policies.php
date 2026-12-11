<?php
/**
 * Test di BootstrapItaliaInstallerUtils::buildTrasparenzaTrentinoPolicies (logica pura, nessun kernel eZ).
 * Run: php tests/test_trasparenza_trentino_role_policies.php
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
    echo "FAIL $label\n  atteso:   " . json_encode($expected) . "\n  ottenuto: " . json_encode($actual) . "\n";
}

$b = 'BootstrapItaliaInstallerUtils::buildTrasparenzaTrentinoPolicies';

check('senza classi custom: nessuna policy', [], $b([], '/1/2/9/', [10, 11]));
check('senza radice: nessuna policy', [], $b([70], '', [10, 11]));
check('stati privacy incompleti: nessuna policy', [], $b([70], '/1/2/9/', [10]));

$p = $b([72, 70, 72], '/1/2/9/', [10, 11]);
check('due policy', 2, count($p));
check('remove: solo remove', 'content/remove', $p[0]['ModuleName'] . '/' . $p[0]['FunctionName']);
check('remove: classi ordinate e senza duplicati, solo sottoalbero', ['Class' => [70, 72], 'Subtree' => ['/1/2/9/']], $p[0]['Limitation']);
check('assign: solo pubblico/privato', [
    'Class' => [70, 72],
    'User_Subtree' => ['/1/2/9/'],
    'StateGroup_privacy' => [10, 11],
    'NewState' => [10, 11],
], $p[1]['Limitation']);

$functions = array_map(function ($x) { return $x['ModuleName'] . '/' . $x['FunctionName']; }, $p);
check('nessun create né edit', [], array_values(array_intersect($functions, ['content/create', 'content/edit'])));

check('il modello standard non e\' custom', true, in_array('document', BootstrapItaliaInstallerUtils::TRASPARENZA_MODEL_CLASSES, true));
check('le classi degli schemi opzionali non sono custom', true, in_array('urban_variant', BootstrapItaliaInstallerUtils::TRASPARENZA_MODEL_CLASSES, true));
check('una classe del vecchio albero e\' custom', false, in_array('determinazione', BootstrapItaliaInstallerUtils::TRASPARENZA_MODEL_CLASSES, true));

check('le classi legacy non sono nel modello standard', [], array_values(array_intersect(
    BootstrapItaliaInstallerUtils::TRASPARENZA_LEGACY_CLASSES,
    BootstrapItaliaInstallerUtils::TRASPARENZA_MODEL_CLASSES
)));
check('determinazione e rendiconto sono tra le classi legacy', true,
    in_array('determinazione', BootstrapItaliaInstallerUtils::TRASPARENZA_LEGACY_CLASSES, true)
    && in_array('rendiconto', BootstrapItaliaInstallerUtils::TRASPARENZA_LEGACY_CLASSES, true));

check('le classi di Bedollo fuori dallo script originale sono coperte', [], array_values(array_diff(
    ['dipendente', 'organo_politico', 'politico', 'gruppo_consiliare', 'organigramma', 'albo_elenco', 'modulo'],
    BootstrapItaliaInstallerUtils::TRASPARENZA_LEGACY_CLASSES
)));

echo "Passati: $passed, falliti: $failed\n";
exit($failed > 0 ? 1 : 0);
