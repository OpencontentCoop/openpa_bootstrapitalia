<?php
/**
 * Wiring di art.32 (cms#528):
 * - ExportPublisher::publish() con terzo parametro $dataHashSource (D13):
 *   l'hash si calcola su quello invece che sul CSV; omesso = comportamento
 *   precedente (hash sul CSV).
 * - SchemaPubblicazioneLookup: id ezselection 32-35 ed etichette.
 * - DatasetVisibility: un dataset art.32 privato rende la sorgente non
 *   pubblica (link all'export nascosto in pagina).
 * - HideExportIfEmpty attivo per art.32-cc/qs/ca.
 * Crea un dataset temporaneo `costi_contabilizzati` se assente e lo rimuove.
 *
 * Run:
 *   docker exec cms-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art32_wiring.php -s backend 2>&1); echo "$OUT"'
 */
$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';
$script = eZScript::instance(['use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();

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
    echo "FAIL $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}

$adminUser = eZUser::fetchByName('admin');
eZUser::setCurrentlyLoggedInUser($adminUser, $adminUser->attribute('contentobject_id'), eZUser::NO_SESSION_REGENERATE);

// --- SchemaPubblicazioneLookup ---
check('id art.32-cs', 32, SchemaPubblicazioneLookup::OPTION_IDS['art.32-cs'] ?? null);
check('id art.32-cc', 33, SchemaPubblicazioneLookup::OPTION_IDS['art.32-cc'] ?? null);
check('id art.32-qs', 34, SchemaPubblicazioneLookup::OPTION_IDS['art.32-qs'] ?? null);
check('id art.32-ca', 35, SchemaPubblicazioneLookup::OPTION_IDS['art.32-ca'] ?? null);
check('id univoci', count(SchemaPubblicazioneLookup::OPTION_IDS), count(array_unique(SchemaPubblicazioneLookup::OPTION_IDS)));
check('etichetta art.32-cs', 'Service charter and quality standards', SchemaPubblicazioneLookup::LABELS['art.32-cs'] ?? null);
check('etichetta art.32-cc', 'Accounted costs', SchemaPubblicazioneLookup::LABELS['art.32-cc'] ?? null);
check('etichetta art.32-qs', 'Online services', SchemaPubblicazioneLookup::LABELS['art.32-qs'] ?? null);
check('etichetta art.32-ca', 'Class action', SchemaPubblicazioneLookup::LABELS['art.32-ca'] ?? null);

// --- HideExportIfEmpty ---
$hide = (array)OpenPAINI::variable('Trasparenza', 'HideExportIfEmpty', []);
foreach (['art.32-cc', 'art.32-qs', 'art.32-ca'] as $schema) {
    check("HideExportIfEmpty contiene $schema", true, in_array($schema, $hide, true));
}
check('HideExportIfEmpty non contiene art.32-cs (nessun dataset)', false, in_array('art.32-cs', $hide, true));

// --- ExportPublisher: terzo parametro $dataHashSource ---
$schema = 'test.hash-source-' . uniqid();
$siteDataName = 'anac_export_' . $schema;
$setIeri = function () use ($siteDataName) {
    $row = eZSiteData::fetchByName($siteDataName);
    $tracking = json_decode($row->attribute('value'), true);
    $tracking['dataUltimaModifica'] = (new DateTime('-1 day'))->format('d/m/Y');
    $row->setAttribute('value', json_encode($tracking));
    $row->store();
};
$csv = "A;B\n1;2\n";
$publisher = new \OpenPABootstrapItalia\Anac\ExportPublisher($schema);
try {
    $t = $publisher->publish($csv, function () { return null; }, $csv . "\nfile-1");
    check('hash calcolato sul dataHashSource', md5($csv . "\nfile-1"), $t['dataHash']);

    $setIeri();
    $t = $publisher->publish($csv, function () { return null; }, $csv . "\nfile-2");
    check('stesso CSV, hash source diverso => nuova pubblicazione', md5($csv . "\nfile-2"), $t['dataHash']);
    check('nuova pubblicazione => una versione in storico', 1, count($t['history'] ?? []));

    $setIeri();
    $t = $publisher->publish($csv, function () { return null; });
    check('terzo parametro omesso => hash sul CSV (comportamento precedente)', md5($csv), $t['dataHash']);
    $storico = count($t['history'] ?? []);

    $setIeri();
    $t = $publisher->publish($csv, function () { return null; });
    check('stesso CSV senza terzo parametro => nessuna nuova pubblicazione', $storico, count($t['history'] ?? []));
} finally {
    $tracking = $publisher->getTracking();
    foreach (['pathCsv', 'pathJson'] as $key) {
        if (!empty($tracking[$key])) {
            eZClusterFileHandler::instance($tracking[$key])->delete();
            eZClusterFileHandler::instance(preg_replace('/-\d{8}-\d{8}\./', '-latest.', $tracking[$key]))->delete();
        }
    }
    $row = eZSiteData::fetchByName($siteDataName);
    if ($row instanceof eZSiteData) {
        $row->remove();
    }
}

// --- DatasetVisibility: dataset art.32 privato ---
$tempDataset = null;
$dataset = eZContentObject::fetchByRemoteID('costi_contabilizzati');
if (!$dataset instanceof eZContentObject) {
    $parent = eZContentObject::fetchByRemoteID('dataset');
    $tempDataset = eZContentFunctions::createAndPublishObject([
        'class_identifier' => 'dataset',
        'parent_node_id' => $parent ? $parent->attribute('main_node_id') : 2,
        'remote_id' => 'costi_contabilizzati',
        'attributes' => ['title' => 'Costi contabilizzati (test art.32)'],
    ]);
    $dataset = eZContentObject::fetchByRemoteID('costi_contabilizzati');
}
$states = OpenPABase::initStateGroup('privacy', ['public', 'private', 'scheduled', 'expired']);
$initial = $dataset->attribute('state_id_array');
try {
    $dataset->assignState($states['privacy.private']);
    check('art.32-cc: dataset privato => sorgente non pubblica', false, \OpenPABootstrapItalia\Anac\DatasetVisibility::isSchemaSourcePublic('art.32-cc'));
    $dataset->assignState($states['privacy.public']);
    check('art.32-cc: dataset pubblico => sorgente pubblica', true, \OpenPABootstrapItalia\Anac\DatasetVisibility::isSchemaSourcePublic('art.32-cc'));
    check('art.32-cs: nessun dataset => sempre pubblica', true, \OpenPABootstrapItalia\Anac\DatasetVisibility::isSchemaSourcePublic('art.32-cs'));
} finally {
    if ($tempDataset instanceof eZContentObject) {
        eZContentObjectOperations::remove((int)$tempDataset->attribute('id'), false);
    } else {
        foreach ($states as $state) {
            if (in_array((int)$state->attribute('id'), array_map('intval', $initial), true)) {
                $dataset->assignState($state);
            }
        }
    }
}

echo "\n$PASSED controlli ok, $FAILED falliti\n";
$script->shutdown();
exit($FAILED === 0 ? 0 : 1);
