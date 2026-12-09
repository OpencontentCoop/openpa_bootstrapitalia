<?php
/**
 * art.32-cs (cms#528): URL della carta dei servizi dal Documento piu' recente
 * del nodo "Carta dei servizi e standard di qualita'".
 * - Documento: classe document nel subtree, publication_start_time piu' alto,
 *   a parita' published piu' alto, poi id piu' alto.
 * - URL: file -> primo allegato -> link esterno; nessuno dei tre => eccezione.
 * - Fingerprint (hash della pubblicazione): cambia se cambia il file, non se
 *   cambia solo il titolo del Documento.
 * Crea contenuti sotto cartelle temporanee e li rimuove alla fine.
 *
 * Run:
 *   docker exec cms-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art32_carta_servizi_url.php 2>&1); echo "$OUT"'
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';

$script = eZScript::instance([
    'description' => 'art.32-cs carta dei servizi test',
    'use-session' => false,
    'use-modules' => true,
    'use-extensions' => true,
]);
$script->startup();
$script->initialize();

use OpenPABootstrapItalia\Anac\Serializer\Art32Serializer;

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

function throws($label, callable $fn, $class, $contiene = null)
{
    global $PASSED, $FAILED;
    try {
        $fn();
    } catch (\Exception $e) {
        if ($e instanceof $class && ($contiene === null || strpos($e->getMessage(), $contiene) !== false)) {
            $PASSED++;
            return;
        }
        $FAILED++;
        echo "FAIL $label\n  eccezione inattesa: " . get_class($e) . ': ' . $e->getMessage() . "\n";
        return;
    }
    $FAILED++;
    echo "FAIL $label\n  nessuna eccezione, attesa $class\n";
}

$adminUser = eZUser::fetchByName('admin');
eZUser::setCurrentlyLoggedInUser($adminUser, $adminUser->attribute('contentobject_id'), eZUser::NO_SESSION_REGENERATE);

$created = [];

function publishVersion(eZContentObject $object, $versionNumber, array $values)
{
    $version = $object->version($versionNumber);
    foreach ($version->contentObjectAttributes('ita-IT') as $attr) {
        $identifier = $attr->contentClassAttributeIdentifier();
        if (!array_key_exists($identifier, $values)) {
            continue;
        }
        $value = $values[$identifier];
        if ($identifier === 'file' || $identifier === 'attachments') {
            $tmp = sys_get_temp_dir() . '/art32_' . uniqid() . '.txt';
            file_put_contents($tmp, $value);
            $attr->fromString($tmp);
            $attr->store();
            @unlink($tmp);
            continue;
        }
        $attr->fromString($value);
        $attr->store();
    }
    eZOperationHandler::execute('content', 'publish', ['object_id' => $object->attribute('id'), 'version' => $versionNumber]);

    return eZContentObject::fetch((int)$object->attribute('id'));
}

function createObject($classIdentifier, $parentNodeId, array $values)
{
    global $created;
    $object = eZContentClass::fetchByIdentifier($classIdentifier)->instantiate(eZUser::currentUserID());
    $object->store();
    eZNodeAssignment::create([
        'contentobject_id' => $object->attribute('id'),
        'contentobject_version' => 1,
        'parent_node' => $parentNodeId,
        'is_main' => 1,
    ])->store();
    $object = publishVersion($object, 1, $values);
    $created[] = (int)$object->attribute('id');

    return $object;
}

function newVersion(eZContentObject $object, array $values)
{
    $version = $object->createNewVersion(false, true, 'ita-IT');

    return publishVersion($object, (int)$version->attribute('version'), $values);
}

function reindex(array $objects)
{
    $solr = eZSearch::getEngine();
    foreach ($objects as $object) {
        $solr->addObject($object, false);
    }
    $solr->commit();
    sleep(2);
}

function removeObject(eZContentObject $object)
{
    $solr = eZSearch::getEngine();
    $solr->removeObjectById((int)$object->attribute('id'), false);
    eZContentObjectOperations::remove((int)$object->attribute('id'), false);
    $solr->commit();
    sleep(2);
}

function folder($nome)
{
    $rootNodeId = (int)eZINI::instance('content.ini')->variable('NodeSettings', 'RootNode');
    $f = createObject('folder', $rootNodeId, ['name' => $nome . ' ' . uniqid()]);
    reindex([$f]);

    return (int)$f->attribute('main_node_id');
}

$serializer = new Art32Serializer();
$giorno = function ($d) {
    return (string)mktime(0, 0, 0, 1, $d, 2026);
};

try {
    check('rootNodeId null => null', null, $serializer->fetchCartaServizi(null));

    // --- precedenza file -> allegati -> link, sul documento piu' recente ---
    $f1 = folder('art32 precedenza');
    check('nessun documento => null', null, $serializer->fetchCartaServizi($f1));

    $a = createObject('document', $f1, ['name' => 'Carta A', 'publication_start_time' => $giorno(1), 'file' => 'contenuto A']);
    $b = createObject('document', $f1, ['name' => 'Carta B', 'publication_start_time' => $giorno(2), 'attachments' => 'contenuto B']);
    $c = createObject('document', $f1, ['name' => 'Carta C', 'publication_start_time' => $giorno(3), 'link' => 'https://esempio.it/carta.pdf']);
    reindex([$a, $b, $c]);

    $carta = $serializer->fetchCartaServizi($f1);
    check('vince il piu recente (C, solo link)', 'https://esempio.it/carta.pdf', $carta['url']);
    check('fingerprint del link = url', 'https://esempio.it/carta.pdf', $carta['fingerprint']);

    removeObject($c);
    $carta = $serializer->fetchCartaServizi($f1);
    $urlB = \OpenPABootstrapItalia\Anac\DocumentFileResolver::resolveUrl($b);
    check('senza C vince B (allegato)', $urlB, $carta['url']);
    check('url allegato e quello di ocmultibinary', true, strpos((string)$carta['url'], '/ocmultibinary/download/' . $b->attribute('id') . '/') !== false);

    removeObject($b);
    $carta = $serializer->fetchCartaServizi($f1);
    check('senza B vince A (file)', 'https://', substr((string)$carta['url'], 0, 8));
    check('url file e /content/download', true, strpos((string)$carta['url'], '/content/download/' . $a->attribute('id') . '/') !== false);

    // --- fingerprint: titolo vs file sostituito ---
    $fpPrima = $carta['fingerprint'];
    $urlPrima = $carta['url'];
    $a = newVersion($a, ['name' => 'Carta A rinominata']);
    reindex([$a]);
    $carta = $serializer->fetchCartaServizi($f1);
    check('solo titolo cambiato: fingerprint invariato', $fpPrima, $carta['fingerprint']);

    $a = newVersion($a, ['file' => 'contenuto A nuovo']);
    reindex([$a]);
    $carta = $serializer->fetchCartaServizi($f1);
    check('file sostituito: url invariato', $urlPrima, $carta['url']);
    check('file sostituito: fingerprint diverso', true, $carta['fingerprint'] !== $fpPrima);

    // --- parita' di publication_start_time: vince l'ultimo inserito ---
    $f2 = folder('art32 parita');
    $d = createObject('document', $f2, ['name' => 'Carta D', 'publication_start_time' => $giorno(9), 'link' => 'https://esempio.it/d.pdf']);
    $e = createObject('document', $f2, ['name' => 'Carta E', 'publication_start_time' => $giorno(9), 'link' => 'https://esempio.it/e.pdf']);
    reindex([$e, $d]);
    check('parita di data: vince l ultimo inserito', 'https://esempio.it/e.pdf', $serializer->fetchCartaServizi($f2)['url']);

    // --- link non valido: rifiutato subito, con il nome del Documento ---
    // (prima lo rifiutava solo la validazione dello schema nel JSON, con un
    // messaggio che non diceva quale Documento correggere; nessuna
    // correzione silenziosa del link)
    $f3 = folder('art32 link non valido');
    $g = createObject('document', $f3, ['name' => 'Carta G', 'publication_start_time' => $giorno(4), 'link' => 'www.esempio.it/carta.pdf']);
    reindex([$g]);
    throws('link senza https:// => eccezione con il nome del Documento', function () use ($serializer, $f3) {
        $serializer->fetchCartaServizi($f3);
    }, \OpenPABootstrapItalia\Anac\InvalidVocabolarioException::class, 'Carta G');
    throws('link non valido: il messaggio ammette http:// e https://', function () use ($serializer, $f3) {
        $serializer->fetchCartaServizi($f3);
    }, \OpenPABootstrapItalia\Anac\InvalidVocabolarioException::class, 'inizi con http:// o https://');

    // --- documento senza file, allegati ne' link ---
    $f4 = folder('art32 documento vuoto');
    $h = createObject('document', $f4, ['name' => 'Carta H', 'publication_start_time' => $giorno(5)]);
    reindex([$h]);
    throws('documento senza file, allegati ne link => eccezione con il nome del Documento', function () use ($serializer, $f4) {
        $serializer->fetchCartaServizi($f4);
    }, \OpenPABootstrapItalia\Anac\InvalidVocabolarioException::class, 'Carta H');
} finally {
    $solr = eZSearch::getEngine();
    foreach (array_reverse($created) as $id) {
        if (eZContentObject::fetch($id) instanceof eZContentObject) {
            $solr->removeObjectById($id, false);
            eZContentObjectOperations::remove($id, false);
        }
    }
    $solr->commit();
}

echo "\n$PASSED controlli ok, $FAILED falliti\n";
$script->shutdown();
exit($FAILED === 0 ? 0 : 1);
