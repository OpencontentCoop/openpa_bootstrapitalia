<?php
/**
 * cms#546: pagina /compila/<object_id>?service_id=<uuid> (ServiceCompileBuiltinApp) e template condiviso
 * built_in_app_service_form.tpl.
 *
 * Crea un canale temporaneo collegato a un Servizio esistente con il link alla pagina di
 * compilazione, verifica validazione dei parametri, coerenza servizio/canale, breadcrumb e
 * attributi del widget, poi ripristina lo stato iniziale.
 *
 * Run:
 *   docker exec cms-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_service_compile_builtin_app.php 2>&1); echo "$OUT"'
 */
use Opencontent\Opendata\Api\ContentRepository;
use Opencontent\Opendata\Rest\Client\PayloadBuilder;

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
function assert_true(bool $a, string $label): void
{
    assert_eq($a, true, $label);
}

$admin = eZUser::fetchByName('admin');
eZUser::setCurrentlyLoggedInUser($admin, $admin->attribute('contentobject_id'));

$service = null;
foreach (eZContentObjectTreeNode::subTreeByNodeID(['ClassFilterType' => 'include', 'ClassFilterArray' => ['public_service'], 'Limit' => 1], 1) as $node) {
    $service = $node->object();
}
if (!$service instanceof eZContentObject) {
    echo "Precondizione: nessun public_service, test saltato\n";
    $script->shutdown(1);
}
$serviceId = (int)$service->attribute('id');
$serviceName = $service->attribute('name');
$uuid = '4668540a-e4d3-454f-806a-f5c0641584d4';
$otherUuid = '1fadcf2f-144f-408c-9fae-3c171271a7a3';

$folder = eZContentObject::fetchByNodeID(2);

// --- setup: canale temporaneo con il link alla pagina di compilazione
$channelsRoot = eZContentObject::fetchByRemoteID(StanzaDelCittadinoBridge::CHANNELS_REMOTE_ID);
$parentNodeId = $channelsRoot instanceof eZContentObject ? $channelsRoot->mainNodeID() : $service->mainNode()->attribute('parent_node_id');
$payload = new PayloadBuilder();
$payload->setRemoteId('test-compila-' . $serviceId);
$payload->setLanguages(['ita-IT']);
$payload->setClassIdentifier('channel');
$payload->setParentNodes([$parentNodeId]);
$payload->setData('ita-IT', 'object', 'Test compila');
$payload->setData('ita-IT', 'abstract', 'Test compila');
$payload->setData('ita-IT', 'channel_url', "/compila/$serviceId?service_id=$uuid|Accedi al servizio");
$repository = new ContentRepository();
$repository->setEnvironment(new DefaultEnvironmentSettings());
$existing = eZContentObject::fetchByRemoteID('test-compila-' . $serviceId);
if ($existing instanceof eZContentObject) {
    $existing->purge();
}
$created = $repository->create((array)$payload);
$channelId = (int)$created['content']['metadata']['id'];

$serviceDataMap = $service->dataMap();
$originalChannels = $serviceDataMap['has_channel']->toString();
$serviceDataMap['has_channel']->fromString(implode('-', array_filter([$originalChannels, $channelId])));
$serviceDataMap['has_channel']->store();
eZContentObject::clearCache();

function render(BuiltinApp $app): array
{
    $app->setDeployEnv(BuiltinApp::ENV_TEST);
    return $app->getModuleResult(null);
}

try {
    // 1. caso valido
    $app = new ServiceCompileBuiltinApp((string)$serviceId, $uuid);
    assert_eq($app->attribute('service_id'), $uuid, 'servizio valido: service_id passato al widget');
    $result = render($app);
    assert_true(strpos($result['content'], 'service-id="' . $uuid . '"') !== false, 'servizio valido: widget-formio con service-id');
    assert_true(strpos($result['content'], 'payment-checkout-api-url="') !== false || (string)BuiltinApp::getCurrentOptions('CheckoutUrl') === '', 'servizio valido: payment-checkout-api-url da CheckoutUrl');
    assert_true(strpos($result['content'], 'formserver-url=') === false, 'servizio valido: niente formserver-url sul widget-formio');
    assert_true(strpos($result['content'], 'non disponibile') === false, 'servizio valido: nessun messaggio di servizio non disponibile');
    $pathTexts = array_column($result['path'], 'text');
    assert_true(in_array($serviceName, $pathTexts, true), 'breadcrumb: contiene il nome del Servizio');
    assert_eq(end($result['path'])['url'], false, 'breadcrumb: ultima voce senza link');
    $serviceUrl = $service->mainNode()->urlAlias();
    eZURI::transformURI($serviceUrl);
    assert_true(in_array($serviceUrl, array_column($result['path'], 'url'), true), 'breadcrumb: link al Servizio');

    // 2. uuid maiuscolo normalizzato
    $app = new ServiceCompileBuiltinApp((string)$serviceId, strtoupper($uuid));
    assert_eq($app->attribute('service_id'), $uuid, 'uuid maiuscolo: normalizzato in minuscolo');

    // 3. parametri non validi o incoerenti → servizio non disponibile
    $invalid = [
        'uuid non collegato al Servizio' => [(string)$serviceId, $otherUuid],
        'uuid non valido' => [(string)$serviceId, 'abc'],
        'uuid mancante' => [(string)$serviceId, null],
        'object id non numerico' => ['abc', $uuid],
        'object id con suffisso' => [$serviceId . 'abc', $uuid],
        'object id zero' => ['0', $uuid],
        'object id inesistente' => ['999999999', $uuid],
        'object id non Servizio' => [(string)$folder->attribute('id'), $uuid],
        'object id mancante' => [null, $uuid],
        'object id array' => [['1'], $uuid],
    ];
    foreach ($invalid as $label => [$objectParam, $uuidParam]) {
        $app = new ServiceCompileBuiltinApp($objectParam, $uuidParam);
        assert_eq($app->attribute('service_id'), null, "$label: service_id nullo");
        $result = render($app);
        assert_true(strpos($result['content'], 'non disponibile') !== false, "$label: messaggio di servizio non disponibile");
        assert_true(strpos($result['content'], '<widget-formio') === false, "$label: nessun widget");
    }

    // 5. escape di service_id nel template condiviso (prenotazione/helpdesk/disservizi v2)
    $_GET['service_id'] = '"><script>alert(1)</script>';
    $result = render(new ServiceFormBuiltinApp('Fill out the form'));
    assert_true(strpos($result['content'], '<script>alert(1)</script>') === false, 'service_id in query string: nessuno script iniettato');
    assert_true(strpos($result['content'], '&lt;script&gt;') !== false, 'service_id in query string: stampato con escape');
    unset($_GET['service_id']);
} finally {
    // --- teardown
    $serviceDataMap = eZContentObject::fetch($serviceId)->dataMap();
    $serviceDataMap['has_channel']->fromString($originalChannels);
    $serviceDataMap['has_channel']->store();
    $channel = eZContentObject::fetch($channelId);
    if ($channel instanceof eZContentObject) {
        $channel->purge();
    }
    eZContentObject::clearCache();
}

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
