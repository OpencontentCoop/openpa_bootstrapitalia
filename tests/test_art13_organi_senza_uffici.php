<?php
/**
 * Organo senza uffici (es. un Consiglio comunale che non ha uffici collegati):
 *  - CSV ANAC (art.13-op/oa): nessuna riga per quell'organo;
 *  - JSON ANAC (art.13-pa): l'organo compare con "uffici": [] ed e' conforme
 *    allo schema reale (Organo.uffici obbligatorio, minItems 0) - la
 *    validazione e' solo del test, toJson() non la esegue;
 *  - tabella in pagina degli organi politici: una riga per organo (solo organo e competenze);
 *    organi di gestione: uguale;
 *  - un comune senza organi di gestione: il JSON ha solo gli organi dati, niente
 *    articolazione; senza nessun organo toJson() lancia EmptyExportException.
 * Logica pura su array: nessun contenuto creato.
 *
 * Run: docker exec sito-comunale-dev-app-1 php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art13_organi_senza_uffici.php
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';
$script = eZScript::instance(['description' => 'organi senza uffici', 'use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();

use OpenPABootstrapItalia\Anac\JsonSchemaValidator;
use OpenPABootstrapItalia\Anac\PageArticolazioneUfficiProvider;
use OpenPABootstrapItalia\Anac\Serializer\Art13Serializer;

$PASSED = 0;
$FAILED = 0;
function check($label, $expected, $actual)
{
    global $PASSED, $FAILED;
    if ($expected === $actual) {
        $PASSED++;
        echo "[PASS] $label\n";
        return;
    }
    $FAILED++;
    echo "[FAIL] $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}

$ufficio = [
    'tipologia' => 'Ufficio dirigenziale',
    'denominazione' => 'Segreteria',
    'competenze' => 'Supporto agli organi',
    'nominativo' => 'Mario Rossi',
    'qualifica' => '',
    'contatti' => ['recapitoTelefonico' => '0587123456', 'postaElettronicaOrdinaria' => 'segreteria@example.it'],
    'url' => null,
];
$organi = [
    ['denominazione' => 'Consiglio comunale', 'competenze' => 'Indirizzo politico', 'url' => '/Amministrazione/Organi/Consiglio', 'uffici' => [$ufficio]],
    ['denominazione' => 'Giunta comunale', 'competenze' => 'Governo del comune', 'url' => null, 'uffici' => []],
];
$amministrazione = ['codiceFiscale' => '00000000019', 'denominazione' => 'Comune di prova'];
$serializer = new Art13Serializer($amministrazione);

// CSV: nessuna riga per l'organo senza uffici
$csv = $serializer->toCsvOrganiUffici($organi);
check('CSV: una sola riga dati (la Giunta senza uffici non ha righe)', 2, count(explode("\n", trim($csv))));
check('CSV: la Giunta non compare', false, strpos($csv, 'Giunta') !== false);

// JSON: organo con uffici [] ed esito conforme allo schema reale
$json = $serializer->toJson('18/12/2026', '18/12/2026', $organi, true);
$decoded = json_decode($json, true);
check('JSON: due organi', 2, count($decoded['orgPubblicheAmministrazioni']['organi']));
check('JSON: la Giunta ha uffici []', [], $decoded['orgPubblicheAmministrazioni']['organi'][1]['uffici']);
$valid = true;
try {
    JsonSchemaValidator::validate('art.13-v1.0.schema.json', $json);
} catch (Exception $e) {
    $valid = $e->getMessage();
}
check('JSON: conforme a art.13-v1.0.schema.json', true, $valid);

// Nessun organo: lo schema vuole organi non vuoto
$thrown = false;
try {
    $serializer->toJson('18/12/2026', '18/12/2026', [], false);
} catch (\OpenPABootstrapItalia\Anac\EmptyExportException $e) {
    $thrown = true;
}
check('JSON senza organi (es. C2 senza tag di gestione): EmptyExportException', true, $thrown);

// Tabella in pagina: una riga anche per l'organo senza uffici
$stub = new class($amministrazione) extends Art13Serializer {
    public $organi = [];
    public $organiAmm = [];

    public function fetchOrganiConUffici()
    {
        return $this->organi;
    }

    public function fetchOrganiAmministrativi()
    {
        return $this->organiAmm;
    }
};
// Organi di indirizzo politico in pagina: solo organo e competenze, una riga per organo
// (gli uffici restano nel CSV e nell'articolazione degli uffici, cms#595)
$secondoUfficio = array_merge($ufficio, ['denominazione' => 'Ragioneria']);
$stub->organi = [
    ['denominazione' => 'Consiglio comunale', 'competenze' => 'Indirizzo politico', 'url' => '/Amministrazione/Organi/Consiglio', 'uffici' => [$ufficio, $secondoUfficio]],
    ['denominazione' => 'Giunta comunale', 'competenze' => 'Governo del comune', 'url' => null, 'uffici' => []],
];
$rows = json_decode((new PageArticolazioneUfficiProvider($stub))->getOrganiPoliticiRowsJson(), true);
check('tabella organi politici: una riga per organo, anche con piu\' uffici', 2, count($rows));
check('tabella organi politici: solo organo, competenze e url', ['competenzeOrgano', 'organo', 'organoUrl'], (function ($r) { $k = array_keys($r); sort($k); return $k; })($rows[0]));
check('tabella organi politici: organo con uffici', ['Consiglio comunale', 'Indirizzo politico', '/Amministrazione/Organi/Consiglio'], [$rows[0]['organo'], $rows[0]['competenzeOrgano'], $rows[0]['organoUrl']]);
check('tabella organi politici: organo senza uffici', ['Giunta comunale', 'Governo del comune', null], [$rows[1]['organo'], $rows[1]['competenzeOrgano'], $rows[1]['organoUrl']]);

// Organi di amministrazione e gestione: stessa tabella a due colonne, una riga per organo
$stub->organiAmm = $stub->organi;
$rowsOa = json_decode((new PageArticolazioneUfficiProvider($stub))->getOrganiAmministrativiRowsJson(), true);
check('tabella organi di gestione: una riga per organo, anche con piu\' uffici', 2, count($rowsOa));
check('tabella organi di gestione: solo organo, competenze e url', ['competenzeOrgano', 'organo', 'organoUrl'], (function ($r) { $k = array_keys($r); sort($k); return $k; })($rowsOa[0]));
check('tabella organi di gestione: organo cliccabile', ['Consiglio comunale', '/Amministrazione/Organi/Consiglio'], [$rowsOa[0]['organo'], $rowsOa[0]['organoUrl']]);
check('tabella organi di gestione: organo senza uffici', ['Giunta comunale', null], [$rowsOa[1]['organo'], $rowsOa[1]['organoUrl']]);
check('JSON ANAC: l\'url dell\'organo non compare (solo in tabella)', false, strpos($json, 'Organi/Consiglio') !== false);

// Uffici esclusi dal JSON (manca il responsabile o i contatti): il redattore deve saperlo
$senzaResponsabile = array_merge($ufficio, ['denominazione' => 'Anagrafe', 'nominativo' => '']);
$senzaContatti = array_merge($ufficio, ['denominazione' => 'Tributi', 'contatti' => ['recapitoTelefonico' => '0587123456']]);
$senzaNiente = array_merge($ufficio, ['denominazione' => 'Cultura', 'nominativo' => '', 'contatti' => []]);
$organiIncompleti = [
    ['denominazione' => 'Consiglio comunale', 'competenze' => '', 'uffici' => [$ufficio, $senzaResponsabile, $senzaContatti]],
    ['denominazione' => 'Giunta comunale', 'competenze' => '', 'uffici' => [$senzaNiente]],
];
$msg = (new Art13Serializer())->messaggioUfficiEsclusiDalJson($organiIncompleti);
check('uffici esclusi: messaggio presente', true, is_string($msg));
check('uffici esclusi: accenti corretti', true, strpos((string)$msg, 'perché') !== false && strpos((string)$msg, "perche'") === false);
check('uffici esclusi: conta 3 uffici', true, strpos((string)$msg, '3 uffici') !== false);
check('uffici esclusi: Anagrafe manca il responsabile', true, strpos((string)$msg, 'Consiglio comunale > Anagrafe (manca il responsabile)') !== false);
check('uffici esclusi: Tributi mancano i contatti', true, strpos((string)$msg, 'Consiglio comunale > Tributi (mancano telefono ed email o PEC)') !== false);
check('uffici esclusi: Cultura manca tutto', true, strpos((string)$msg, 'Giunta comunale > Cultura (manca il responsabile; mancano telefono ed email o PEC)') !== false);
check('uffici esclusi: l\'ufficio completo non e\' citato', false, strpos((string)$msg, 'Segreteria') !== false);
check('uffici esclusi: dice che restano in pagina e nel CSV', true, strpos((string)$msg, 'pagina') !== false && strpos((string)$msg, 'CSV') !== false);
check('uffici esclusi: nessun messaggio se tutti completi', null, (new Art13Serializer())->messaggioUfficiEsclusiDalJson($organi));
$tanti = [];
for ($i = 1; $i <= 12; $i++) {
    $tanti[] = array_merge($ufficio, ['denominazione' => "Ufficio $i", 'nominativo' => '']);
}
$msgTanti = (new Art13Serializer())->messaggioUfficiEsclusiDalJson([['denominazione' => 'Consiglio', 'competenze' => '', 'uffici' => $tanti]]);
check('uffici esclusi: elenco limitato a 10 con "e altri 2"', true, strpos($msgTanti, 'Ufficio 10') !== false && strpos($msgTanti, 'Ufficio 11') === false && strpos($msgTanti, 'e altri 2') !== false);

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
