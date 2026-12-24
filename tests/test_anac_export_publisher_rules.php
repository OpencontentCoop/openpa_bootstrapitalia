<?php
/**
 * Regole uniformi di ExportPublisher: nessun CSV di sola intestazione, ogni JSON validato prima di scrivere
 * qualunque file; HideExportErrors copre gli avvisi "nessun dato" di art.35.
 * Usa identificativi di prova (art.23-test-*), rimossi alla fine.
 *
 * Run: docker exec sito-comunale-dev-app-1 php /var/www/html/extension/openpa_bootstrapitalia/tests/test_anac_export_publisher_rules.php -s backend
 */
$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';
$script = eZScript::instance(['use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();

use OpenPABootstrapItalia\Anac\ExportPublisher;
use OpenPABootstrapItalia\Anac\AnacSchema;
use OpenPABootstrapItalia\Anac\InvalidAnacSchemaException;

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
    echo "FAIL $label: atteso " . var_export($expected, true) . ', ottenuto ' . var_export($actual, true) . "\n";
}

$ids = [];
function nuovo()
{
    global $ids;
    $ids[] = $id = 'art.23-test-' . uniqid();
    return $id;
}
function ieri($id)
{
    $row = eZSiteData::fetchByName('anac_export_' . $id);
    $t = json_decode($row->attribute('value'), true);
    $t['dataUltimaModifica'] = (new DateTime('-1 day'))->format('d/m/Y');
    $row->setAttribute('value', json_encode($t));
    $row->store();
}
function contenuto($path)
{
    return eZClusterFileHandler::instance($path)->fetchContents();
}
$root = (int)eZINI::instance('content.ini')->variable('NodeSettings', 'RootNode');
$soloIntestazione = "A;B\n";
$conRighe = "A;B\n1;2\n";
$jsonOk = function ($nota = '01/12/2026') {
    return json_encode(['$schema' => AnacSchema::url('art.23'), 'intestazione' => ['amministrazione' => ['codiceFiscale' => '00000000000', 'denominazione' => 'Test'], 'dataPrimaPubblicazione' => '01/12/2026', 'dataUltimaModifica' => $nota]]);
};
$jsonKo = '{"chiave":"estranea"}';
$lancia = function (callable $fn) {
    try {
        $fn();
        return false;
    } catch (InvalidAnacSchemaException $e) {
        return true;
    }
};

try {
    // CSV vuoto, mai pubblicato
    $id = nuovo();
    $p = new ExportPublisher($id, $root);
    $t = $p->publishSingle($soloIntestazione, 'csv');
    check('mai pubblicato: nessun tracking', null, $p->getTracking());
    check('mai pubblicato: data null', true, array_key_exists('dataUltimaModifica', $t) && $t['dataUltimaModifica'] === null);

    // CSV svuotato dopo una pubblicazione
    $id = nuovo();
    $p = new ExportPublisher($id, $root);
    $p->publishSingle($conRighe, 'csv');
    ieri($id);
    $prima = $p->getTracking();
    $p->publishSingle($soloIntestazione, 'csv');
    check('svuotato: tracking invariato', $prima, $p->getTracking());
    check('svuotato: il file datato ha ancora le righe', $conRighe, contenuto($prima['pathCsv']));

    // CSV constante di due righe
    $id = nuovo();
    $p = new ExportPublisher($id, $root);
    $p->publishSingle("AMBITO_SOGGETTIVO\nPubbliche Amministrazioni\n", 'csv');
    check('file costante scritto', true, isset($p->getTracking()['pathCsv']));

    // publish(): CSV svuotato, JSON valido -> JSON aggiornato, CSV precedente conservato
    $id = nuovo();
    $p = new ExportPublisher($id, $root);
    $p->publish($conRighe, function () use ($jsonOk) { return $jsonOk(); });
    ieri($id);
    $prima = $p->getTracking();
    $p->publish($soloIntestazione, function () use ($jsonOk) { return $jsonOk('02/12/2026'); });
    $dopo = $p->getTracking();
    foreach (['pathCsv', 'urlCsv', 'urlLatestCsv'] as $k) {
        check("json aggiornato: $k conservato", isset($prima[$k]) ? $prima[$k] : 'assente prima', isset($dopo[$k]) ? $dopo[$k] : null);
    }
    check('json aggiornato: contenuto nuovo', $jsonOk('02/12/2026'), contenuto($dopo['pathJson']));
    check('json aggiornato: latest csv ha ancora le righe', $conRighe, contenuto(dirname($prima['pathCsv']) . "/{$id}-latest.csv"));

    // publish(): CSV con righe ma JSON omesso dal serializer -> il JSON vecchio non resta "corrente"
    $id = nuovo();
    $p = new ExportPublisher($id, $root);
    $p->publish($conRighe, function () use ($jsonOk) { return $jsonOk(); });
    ieri($id);
    $prima = $p->getTracking();
    $p->publish("A;B\n3;4\n", function () { return null; });
    $dopo = $p->getTracking();
    check('json omesso: nessun link json corrente', [false, false, false], [isset($dopo['pathJson']), isset($dopo['urlJson']), isset($dopo['urlLatestJson'])]);
    check('json omesso: il json precedente e nello storico', true, in_array($prima['urlJson'], array_column($dopo['history'], 'urlJson'), true));

    // publish(): CSV vuoto mai pubblicato, JSON valido -> solo JSON
    $id = nuovo();
    $p = new ExportPublisher($id, $root);
    $p->publish($soloIntestazione, function () use ($jsonOk) { return $jsonOk(); });
    $t = $p->getTracking();
    check('solo JSON: json si', true, isset($t['urlLatestJson']));
    check('solo JSON: csv no', false, isset($t['urlLatestCsv']));

    // publish(): JSON non conforme -> niente, neanche il CSV
    $id = nuovo();
    $p = new ExportPublisher($id, $root);
    check('publish: JSON non conforme lancia', true, $lancia(function () use ($p, $conRighe, $jsonKo) {
        $p->publish($conRighe, function () use ($jsonKo) { return $jsonKo; });
    }));
    check('publish: tracking assente', null, $p->getTracking());
    check('publish: nessun CSV latest scritto', false, eZClusterFileHandler::instance(eZSys::varDirectory() . "/anac_export/{$id}-latest.csv")->exists());

    // publishWithDates(): JSON non conforme -> tracking invariato
    $id = nuovo();
    $p = new ExportPublisher($id, $root);
    $p->publishWithDates('a', function () use ($jsonOk) { return $jsonOk(); }, 'json');
    ieri($id);
    $prima = $p->getTracking();
    check('publishWithDates: JSON non conforme lancia', true, $lancia(function () use ($p, $jsonKo) {
        $p->publishWithDates('b', function () use ($jsonKo) { return $jsonKo; }, 'json');
    }));
    check('publishWithDates: tracking invariato', $prima, $p->getTracking());

    // Dati invariati ma JSON che verrebbe diverso (regole, AnacSchemaUrl, dati dell'ente): va riscritto
    $genera = function ($ente) {
        return function ($first, $last) use ($ente) {
            return json_encode(['$schema' => AnacSchema::url('art.23'), 'intestazione' => ['amministrazione' => ['codiceFiscale' => '00000000000', 'denominazione' => $ente], 'dataPrimaPubblicazione' => $first, 'dataUltimaModifica' => $last]]);
        };
    };
    $oggi = date('d/m/Y');
    // retrodata tracking e JSON insieme, come se la pubblicazione fosse davvero di ieri
    $retrodata = function ($id) use ($oggi) {
        $ieri = (new DateTime('-1 day'))->format('d/m/Y');
        ieri($id);
        $path = json_decode(eZSiteData::fetchByName('anac_export_' . $id)->attribute('value'), true)['pathJson'] ?? null;
        if ($path) {
            $file = eZClusterFileHandler::instance($path);
            $file->storeContents(str_replace('"dataUltimaModifica":' . json_encode($oggi), '"dataUltimaModifica":' . json_encode($ieri), $file->fetchContents()), 'anac-export', 'application/json');
        }
    };

    $id = nuovo();
    $p = new ExportPublisher($id, $root);
    $p->publish($conRighe, $genera('Prima'));
    $retrodata($id);
    $prima = $p->getTracking();
    $p->publish($conRighe, $genera('Prima'));
    check('csv e json invariati: nessuna riscrittura', $prima, $p->getTracking());
    $p->publish($conRighe, $genera('Dopo'));
    $dopo = $p->getTracking();
    check('json diverso: riscritto oggi', $oggi, $dopo['dataUltimaModifica']);
    check('json diverso: contenuto nuovo', true, strpos(contenuto($dopo['pathJson']), 'Dopo') !== false);
    check('json diverso: coppia nello storico', [$prima['urlCsv'], $prima['urlJson']], [$dopo['history'][0]['urlCsv'] ?? null, $dopo['history'][0]['urlJson'] ?? null]);
    $secondo = $p->getTracking();
    $p->publish($conRighe, $genera('Ancora'));
    check('json diverso ma gia pubblicato oggi: invariato', $secondo, $p->getTracking());

    $id = nuovo();
    $p = new ExportPublisher($id, $root);
    $p->publishWithDates('dati', $genera('Prima'), 'json');
    $retrodata($id);
    $prima = $p->getTracking();
    $p->publishWithDates('dati', $genera('Prima'), 'json');
    check('solo JSON invariato: nessuna riscrittura', $prima, $p->getTracking());
    check('solo JSON ora non conforme: lancia', true, $lancia(function () use ($p, $jsonKo) {
        $p->publishWithDates('dati', function () use ($jsonKo) { return $jsonKo; }, 'json');
    }));
    check('solo JSON ora non conforme: resta quello di prima', $prima, $p->getTracking());
    $p->publishWithDates('dati', $genera('Dopo'), 'json');
    check('solo JSON diverso: riscritto', true, strpos(contenuto($p->getTracking()['pathJson']), 'Dopo') !== false);

    // JSON prima omesso dal serializer e ora prodotto, a parita' di CSV
    $id = nuovo();
    $p = new ExportPublisher($id, $root);
    $p->publish($conRighe, function () { return null; });
    $retrodata($id);
    $p->publish($conRighe, $genera('Nuovo'));
    check('json ora prodotto: pubblicato', true, isset($p->getTracking()['urlLatestJson']));

    // JSON non piu' prodotto, a parita' di CSV: resta quello pubblicato
    $retrodata($id);
    $prima = $p->getTracking();
    $p->publish($conRighe, function () { return null; });
    check('json non piu prodotto: invariato', $prima, $p->getTracking());

    // identificativo senza schema: nessun JSON puo' uscire senza validazione
    $ids[] = $ignoto = 'test.senza-schema-' . uniqid();
    check('JSON senza schema rifiutato', true, $lancia(function () use ($ignoto, $root) {
        (new ExportPublisher($ignoto, $root))->publishSingle('{}', 'json');
    }));

    $hide = (array)OpenPAINI::variable('Trasparenza', 'HideExportErrors', []);
    foreach (['art.35-proc', 'art.35-uff', 'art.35-uff-istanze', 'art.35-uff-sost', 'art.35'] as $schema) {
        check("HideExportErrors contiene $schema", true, in_array($schema, $hide, true));
    }
} finally {
    foreach ($ids as $id) {
        $row = eZSiteData::fetchByName('anac_export_' . $id);
        if ($row) {
            $row->remove();
        }
        eZDB::instance()->query("DELETE FROM ezurlalias_ml WHERE action = 'module:anac_export/file/" . eZDB::instance()->escapeString($id) . "' OR action LIKE 'module:anac_export/file/" . eZDB::instance()->escapeString($id) . "/%'");
        foreach (glob(eZSys::varDirectory() . "/anac_export/{$id}-*") ?: [] as $f) {
            eZClusterFileHandler::instance($f)->delete();
        }
    }
}

echo "$PASSED controlli ok, $FAILED falliti\n";
$script->shutdown($FAILED ? 1 : 0);
