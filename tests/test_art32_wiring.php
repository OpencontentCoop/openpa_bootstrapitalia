<?php
/**
 * Wiring di art.32 (cms#528):
 * - ExportPublisher::publish() con terzo parametro $dataHashSource (D13):
 *   l'hash si calcola su quello invece che sul CSV; omesso = comportamento
 *   precedente (hash sul CSV).
 * - SchemaPubblicazioneLookup: id ezselection 32-35 ed etichette.
 * - HideExportIfEmpty attivo per art.32-cc/qs/ca.
 * - Per costi_contabilizzati, servizi_in_rete e class_action: dataset vuoto
 *   => sorgente vuota (link nascosto), una riga => sorgente piena, senza
 *   incroci tra i tre; dataset privato => sorgente non pubblica, solo per il
 *   proprio schema.
 * Usa dataset di prova con i remote_id reali; i dataset reali, se presenti,
 * vengono solo rinominati per la durata del test e mai modificati.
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

// --- Visibilita' in pagina dei tre dataset art.32: vuoto e privato ---
// Per ogni schema un dataset di prova con il remote_id reale: se il dataset
// reale esiste gli si cambia temporaneamente il remote_id (ripristinato nel
// finally e, in caso di errore fatale, dalla shutdown function), cosi' i suoi
// dati non vengono mai toccati.
$datasetArt32 = [
    'art.32-cc' => 'costi_contabilizzati',
    'art.32-qs' => 'servizi_in_rete',
    'art.32-ca' => 'class_action',
];
$states = OpenPABase::initStateGroup('privacy', ['public', 'private', 'scheduled', 'expired']);
$parent = eZContentObject::fetchByRemoteID('dataset');
$parentNodeId = $parent ? (int)$parent->attribute('main_node_id') : 2;
$suffissoBackup = '__test_art32_' . uniqid();
$spostati = [];
$temporanei = [];

$ripristina = function () use (&$spostati, &$temporanei, $suffissoBackup) {
    foreach ($temporanei as $remoteId => $temp) {
        $dataMap = $temp->dataMap();
        if (isset($dataMap['csv_resource'])) {
            $dataMap['csv_resource']->content()->truncate($dataMap['csv_resource']);
        }
        eZContentObjectOperations::remove((int)$temp->attribute('id'), false);
    }
    $temporanei = [];
    foreach ($spostati as $remoteId => $objectId) {
        $reale = eZContentObject::fetch($objectId);
        if ($reale instanceof eZContentObject && $reale->attribute('remote_id') === $remoteId . $suffissoBackup) {
            $reale->setAttribute('remote_id', $remoteId);
            $reale->store();
        }
    }
    $spostati = [];
};
register_shutdown_function($ripristina);

$definizioneMinima = json_encode(['itemName' => 'riga', 'fields' => [
    ['identifier' => 'anno', 'label' => 'Anno', 'type' => 'string', 'required' => 'false', 'enum' => null],
]]);
$nuovoServizio = function () {
    return (new ReflectionClass('ObjectHandlerServiceContentTrasparenza'))->newInstanceWithoutConstructor();
};
$sorgenteVuota = function ($service, $schema) {
    $metodo = new ReflectionMethod($service, 'isAnacSchemaSourceEmpty');
    $metodo->setAccessible(true);
    return $metodo->invoke($service, $schema);
};
$aggiungiRiga = function (eZContentObject $dataset) {
    $dataMap = $dataset->dataMap();
    $definition = $dataMap['csv_resource']->content();
    $definition->createDataset($definition->create(['anno' => '2025'], $dataMap['csv_resource']));
};

try {
    foreach ($datasetArt32 as $schema => $remoteId) {
        $reale = eZContentObject::fetchByRemoteID($remoteId);
        if ($reale instanceof eZContentObject) {
            $spostati[$remoteId] = (int)$reale->attribute('id');
            $reale->setAttribute('remote_id', $remoteId . $suffissoBackup);
            $reale->store();
        }
        $temporanei[$remoteId] = eZContentFunctions::createAndPublishObject([
            'class_identifier' => 'dataset',
            'parent_node_id' => $parentNodeId,
            'remote_id' => $remoteId,
            'attributes' => ['title' => "Test art.32 $remoteId", 'csv_resource' => $definizioneMinima],
        ]);
        check("$schema: dataset di prova creato", true, $temporanei[$remoteId] instanceof eZContentObject);
    }

    // Tutti vuoti => tutte le sorgenti vuote; art.32-cs non dipende da un dataset.
    $service = $nuovoServizio();
    foreach ($datasetArt32 as $schema => $remoteId) {
        check("$schema: dataset senza righe => sorgente vuota", true, $sorgenteVuota($service, $schema));
    }
    check('art.32-cs: nessun controllo di vuoto (fail-safe false)', false, $sorgenteVuota($service, 'art.32-cs'));

    // Una riga in un solo dataset alla volta: diventa non vuota solo la sua
    // sorgente (cache per remote_id, nessun incrocio tra i tre schemi).
    $conRighe = [];
    foreach ($datasetArt32 as $schema => $remoteId) {
        $aggiungiRiga($temporanei[$remoteId]);
        $conRighe[$schema] = true;
        $service = $nuovoServizio();
        foreach ($datasetArt32 as $altro => $altroRemoteId) {
            check("riga in $remoteId: sorgente $altro " . (isset($conRighe[$altro]) ? 'piena' : 'ancora vuota'), !isset($conRighe[$altro]), $sorgenteVuota($service, $altro));
        }
    }

    // Privato uno alla volta: si nasconde solo il link del suo schema.
    foreach ($datasetArt32 as $schema => $remoteId) {
        $temporanei[$remoteId]->assignState($states['privacy.private']);
        // assignState() aggiorna solo l'istanza su cui e' chiamato: senza
        // svuotare la cache in memoria fetchByRemoteID() restituirebbe una
        // copia con lo stato precedente (artefatto del test, in produzione
        // ogni richiesta parte da cache vuota).
        eZContentObject::clearCache();
        foreach ($datasetArt32 as $altro => $altroRemoteId) {
            check("$remoteId privato: sorgente $altro " . ($altro === $schema ? 'non pubblica' : 'pubblica'), $altro !== $schema, \OpenPABootstrapItalia\Anac\DatasetVisibility::isSchemaSourcePublic($altro));
        }
        check("$remoteId privato: art.32-cs resta pubblica", true, \OpenPABootstrapItalia\Anac\DatasetVisibility::isSchemaSourcePublic('art.32-cs'));
        $temporanei[$remoteId]->assignState($states['privacy.public']);
        eZContentObject::clearCache();
        check("$schema: dataset di nuovo pubblico => sorgente pubblica", true, \OpenPABootstrapItalia\Anac\DatasetVisibility::isSchemaSourcePublic($schema));
    }
} finally {
    $ripristina();
}
foreach ($datasetArt32 as $remoteId) {
    check("$remoteId: remote_id del dataset reale ripristinato", true, !isset($spostati[$remoteId]));
}

echo "\n$PASSED controlli ok, $FAILED falliti\n";
$script->shutdown();
exit($FAILED === 0 ? 0 : 1);
