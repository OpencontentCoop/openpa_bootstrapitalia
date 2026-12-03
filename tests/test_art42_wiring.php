<?php
/**
 * Wiring di art.42 (cms#530):
 * - SchemaPubblicazioneLookup: id ezselection 41 ed etichetta.
 * - HideExportIfEmpty contiene art.42.
 * - Dataset `provvedimenti_straordinari` vuoto => sorgente vuota (link
 *   nascosto), una riga => sorgente piena; dataset privato => sorgente non
 *   pubblica.
 * - Art42Serializer sul dataset reale (kernel, nessun override): vuoto =>
 *   nessuna riga pubblicabile; una riga => CSV con intestazione ANAC.
 * Il cron (cronjobs/anac_export.php) non e' includibile in un test: esegue
 * tutti gli schemi all'include. publishArt42() si verifica end-to-end.
 *
 * Usa un dataset di prova con il remote_id reale; il dataset reale, se
 * presente, viene solo rinominato per la durata del test e mai modificato.
 *
 * Run:
 *   docker exec cms-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art42_wiring.php -s backend 2>&1); echo "$OUT"'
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

$schema = 'art.42';
$remoteId = 'provvedimenti_straordinari';

// --- SchemaPubblicazioneLookup ---
check('id art.42', 41, SchemaPubblicazioneLookup::OPTION_IDS[$schema] ?? null);
check('id univoci', count(SchemaPubblicazioneLookup::OPTION_IDS), count(array_unique(SchemaPubblicazioneLookup::OPTION_IDS)));
check('etichetta art.42', 'Extraordinary and emergency interventions', SchemaPubblicazioneLookup::LABELS[$schema] ?? null);
check('identificativo del serializer', $schema, \OpenPABootstrapItalia\Anac\Serializer\Art42Serializer::SCHEMA_IDENTIFIER);

// --- HideExportIfEmpty ---
check('HideExportIfEmpty contiene art.42', true, in_array($schema, (array)OpenPAINI::variable('Trasparenza', 'HideExportIfEmpty', []), true));

// --- Dataset di prova con il remote_id reale ---
$states = OpenPABase::initStateGroup('privacy', ['public', 'private', 'scheduled', 'expired']);
$parent = eZContentObject::fetchByRemoteID('dataset');
$parentNodeId = $parent ? (int)$parent->attribute('main_node_id') : 2;
$suffissoBackup = '__test_art42_' . uniqid();
$spostato = null;
$idReale = null;
$temporaneo = null;

$ripristina = function () use (&$spostato, &$temporaneo, $suffissoBackup, $remoteId) {
    if ($temporaneo instanceof eZContentObject) {
        $dataMap = $temporaneo->dataMap();
        if (isset($dataMap['csv_resource'])) {
            $dataMap['csv_resource']->content()->truncate($dataMap['csv_resource']);
        }
        eZContentObjectOperations::remove((int)$temporaneo->attribute('id'), false);
        $temporaneo = null;
    }
    if ($spostato !== null) {
        $reale = eZContentObject::fetch($spostato);
        if ($reale instanceof eZContentObject && $reale->attribute('remote_id') === $remoteId . $suffissoBackup) {
            $reale->setAttribute('remote_id', $remoteId);
            $reale->store();
        }
        $spostato = null;
    }
};
register_shutdown_function($ripristina);

$campi = [];
foreach (\OpenPABootstrapItalia\Anac\Serializer\Art42Serializer::CAMPI as list($campo)) {
    $campi[] = ['identifier' => $campo, 'label' => $campo, 'type' => 'string', 'required' => 'false', 'enum' => null];
}
$definizione = json_encode(['itemName' => 'Provvedimento straordinario', 'fields' => $campi]);
$nuovoServizio = function () {
    return (new ReflectionClass('ObjectHandlerServiceContentTrasparenza'))->newInstanceWithoutConstructor();
};
$sorgenteVuota = function ($service) use ($schema) {
    $metodo = new ReflectionMethod($service, 'isAnacSchemaSourceEmpty');
    $metodo->setAccessible(true);
    return $metodo->invoke($service, $schema);
};
$serializer = function () use (&$temporaneo) {
    eZContentObject::clearCache();
    $dataMap = eZContentObject::fetch((int)$temporaneo->attribute('id'))->dataMap();
    return new \OpenPABootstrapItalia\Anac\Serializer\Art42Serializer($dataMap['csv_resource']);
};

try {
    $reale = eZContentObject::fetchByRemoteID($remoteId);
    if ($reale instanceof eZContentObject) {
        $spostato = $idReale = (int)$reale->attribute('id');
        $reale->setAttribute('remote_id', $remoteId . $suffissoBackup);
        $reale->store();
    }
    $temporaneo = eZContentFunctions::createAndPublishObject([
        'class_identifier' => 'dataset',
        'parent_node_id' => $parentNodeId,
        'remote_id' => $remoteId,
        'attributes' => ['title' => 'Test art.42', 'csv_resource' => $definizione],
    ]);
    check('dataset di prova creato', true, $temporaneo instanceof eZContentObject);

    check('dataset vuoto => sorgente vuota', true, $sorgenteVuota($nuovoServizio()));
    check('dataset vuoto => nessuna riga pubblicabile', false, $serializer()->hasRighePubblicabili());

    $dataMap = $temporaneo->dataMap();
    $definition = $dataMap['csv_resource']->content();
    $definition->createDataset($definition->create([
        'data_adozione' => '01/07/2025',
        'normativa' => 'Art. 50 co. 7-bis D.Lgs. 267/2000',
        'soggetto_proponente' => 'Sindaco',
        'tipologia' => 'Ordinanza',
        'oggetto' => 'Ripristino sicurezza',
        'numero' => '321/2025',
        'provvedimento' => 'https://www.ente.it/ordinanza.pdf',
        'termine_iniziale' => '01/09/2025',
        'termine_finale' => '01/01/2026',
        'costi_previsti' => '1.500,00',
    ], $dataMap['csv_resource']));

    check('una riga => sorgente piena', false, $sorgenteVuota($nuovoServizio()));
    $s = $serializer();
    check('una riga => pubblicabile', true, $s->hasRighePubblicabili());
    $righe = explode("\n", trim($s->toCsv()));
    check('csv: intestazione ANAC', 'NORMATIVA;SOGGETTO_PROPONENTE;SOGGETTO_CHE_ADOTTA;TIPOLOGIA;OGGETTO;NUMERO;DATA;NORME_DEROGATE;MOTIVI_DEROGA;PROVVEDIMENTO;TERMINE_INIZIALE;TERMINE_FINALE;PROROGA_TERMINE;COSTI_PREVISTI;COSTI_SOSTENUTI', $righe[0]);
    check('csv: una riga dati', 2, count($righe));
    check('json: un provvedimento', 1, count(json_decode($s->toJson('01/12/2026', '01/12/2026'), true)['provvedimenti']));

    // Privato: sorgente non pubblica; di nuovo pubblico: pubblica.
    $temporaneo->assignState($states['privacy.private']);
    eZContentObject::clearCache();
    check('dataset privato => sorgente non pubblica', false, \OpenPABootstrapItalia\Anac\DatasetVisibility::isSchemaSourcePublic($schema));
    $temporaneo->assignState($states['privacy.public']);
    eZContentObject::clearCache();
    check('dataset pubblico => sorgente pubblica', true, \OpenPABootstrapItalia\Anac\DatasetVisibility::isSchemaSourcePublic($schema));
} finally {
    $ripristina();
}
if ($idReale !== null) {
    eZContentObject::clearCache();
    check('remote_id del dataset reale ripristinato', $remoteId, eZContentObject::fetch($idReale)->attribute('remote_id'));
}

echo "\n$PASSED controlli ok, $FAILED falliti\n";
$script->shutdown();
exit($FAILED === 0 ? 0 : 1);
