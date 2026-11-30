<?php
/**
 * Ticket 32493: un dataset non pubblico non deve avere l'export ANAC
 * pubblicato dal cron. Verifica DatasetVisibility::isPublic() sullo stato
 * privacy (public/private/scheduled) di un dataset reale e ripristina lo
 * stato iniziale a fine run.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_anac_dataset_visibility.php 2>&1); echo "$OUT"'
 */
$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';
$script = eZScript::instance(['use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();

$PASSED = 0; $FAILED = 0;
function assert_eq($a, $b, string $label): void
{
    global $PASSED, $FAILED;
    if ($a === $b) { echo "\033[32m[PASS]\033[0m $label\n"; $PASSED++; }
    else { echo "\033[31m[FAIL]\033[0m $label (got " . var_export($a, true) . ", expected " . var_export($b, true) . ")\n"; $FAILED++; }
}

$object = eZContentObject::fetchByRemoteID('corte_dei_conti');
if (!$object instanceof eZContentObject) {
    echo "Precondizione: dataset corte_dei_conti assente, test saltato\n";
    $script->shutdown(1);
}
$states = OpenPABase::initStateGroup('privacy', ['public', 'private', 'scheduled', 'expired']);
$initial = $object->attribute('state_id_array');

register_shutdown_function(function () use ($object, $initial, $states) {
    foreach ($states as $state) {
        if (in_array((int)$state->attribute('id'), $initial, true)) {
            $object->assignState($state);
        }
    }
});

foreach (['public' => true, 'private' => false, 'scheduled' => false, 'expired' => false] as $identifier => $expected) {
    $object->assignState($states['privacy.' . $identifier]);
    $fresh = eZContentObject::fetch((int)$object->attribute('id'));
    assert_eq(\OpenPABootstrapItalia\Anac\DatasetVisibility::isPublic($fresh), $expected, "stato $identifier: isPublic()");
}

// Mappa schema -> dataset: art.29 (bilanci) e' coperto, art.29-as e un
// schema senza dataset (ambito soggettivo) resta sempre pubblico.
foreach (['bilancio_preventivo' => 'art.29-PA-prev', 'bilancio_consuntivo' => 'art.29-PA-cons'] as $remoteId => $schema) {
    $bilancio = eZContentObject::fetchByRemoteID($remoteId);
    if (!$bilancio instanceof eZContentObject) {
        echo "Salto $schema: dataset $remoteId assente\n";
        continue;
    }
    $initialBilancio = $bilancio->attribute('state_id_array');
    $bilancio->assignState($states['privacy.private']);
    assert_eq(\OpenPABootstrapItalia\Anac\DatasetVisibility::isSchemaSourcePublic($schema), false, "$schema: dataset privato -> sorgente non pubblica");
    $bilancio->assignState($states['privacy.public']);
    assert_eq(\OpenPABootstrapItalia\Anac\DatasetVisibility::isSchemaSourcePublic($schema), true, "$schema: dataset pubblico -> sorgente pubblica");
    foreach ($states as $state) {
        if (in_array((int)$state->attribute('id'), $initialBilancio, true)) {
            $bilancio->assignState($state);
        }
    }
}
assert_eq(\OpenPABootstrapItalia\Anac\DatasetVisibility::isSchemaSourcePublic('art.29-as'), true, 'art.29-as: nessun dataset, sempre pubblico');

echo "\nPassed: $PASSED, Failed: $FAILED\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
