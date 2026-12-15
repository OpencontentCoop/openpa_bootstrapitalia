<?php
/**
 * Test della scelta del token nella prenotazione (nessun kernel eZ, client finto).
 * Run: php tests/test_sdc_booking_auth.php
 */

trait SiteDataStorageTrait
{
}

require __DIR__ . '/../classes/bridge/StanzaDelCittadinoToken.php';
require __DIR__ . '/../classes/bridge/StanzaDelCittadinoUnauthorizedException.php';
require __DIR__ . '/../classes/bridge/StanzaDelCittadinoClient.php';
require __DIR__ . '/../classes/bridge/StanzaDelCittadinoBookingDTO.php';
require __DIR__ . '/../classes/bridge/StanzaDelCittadinoBooking.php';

class FakeClient extends StanzaDelCittadinoClient
{
    public $calls = [];
    public $bearer;
    public $nextToken;

    public function __construct()
    {
        parent::__construct('https://example.test');
    }

    public function request($method, $path, $data = null, $parseCallback = null, $headers = [])
    {
        $this->calls[] = "$method $path";
        return ['token' => $this->nextToken];
    }

    public function setBearerToken(string $bearerToken): StanzaDelCittadinoClient
    {
        $this->bearer = $bearerToken;
        return parent::setBearerToken($bearerToken);
    }

    public function parse($code, $body)
    {
        return $this->parseResponse(['http_code' => $code], '', $body, 'GET /api/meetings/1');
    }
}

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

function jwt(array $payload)
{
    $b = function ($d) {
        return rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
    };
    return $b('{"alg":"none"}') . '.' . $b(json_encode($payload)) . '.x';
}

function authenticate(StanzaDelCittadinoBookingDTO $dto, FakeClient $client)
{
    $method = new ReflectionMethod(StanzaDelCittadinoBooking::class, 'authenticateClient');
    $method->setAccessible(true);
    try {
        $method->invoke(StanzaDelCittadinoBooking::factory(), $client, $dto);
        return 'ok';
    } catch (StanzaDelCittadinoUnauthorizedException $e) {
        return 'unauthorized:' . $e->getMessage();
    }
}

$valid = jwt(['id' => 'cittadino', 'exp' => time() + 3600]);
$expired = jwt(['id' => 'cittadino', 'exp' => time() - 60]);
$fresh = jwt(['id' => 'anonimo', 'exp' => time() + 3600]);

// 1. Nessun token: il server chiede un token anonimo
$client = new FakeClient();
$client->nextToken = $fresh;
$dto = new StanzaDelCittadinoBookingDTO();
check('vuoto: esito', 'ok', authenticate($dto, $client));
check('vuoto: chiamate', ['POST /api/session-auth'], $client->calls);
check('vuoto: token', $fresh, $dto->getUserToken());
check('vuoto: anonimo', true, $dto->isUserTokenAnonymous());
check('vuoto: bearer', $fresh, $client->bearer);

// 2. Token del cittadino valido: nessuna chiamata di autenticazione
$client = new FakeClient();
$dto = (new StanzaDelCittadinoBookingDTO())->setUserToken($valid);
check('valido: esito', 'ok', authenticate($dto, $client));
check('valido: chiamate', [], $client->calls);
check('valido: bearer', $valid, $client->bearer);

// 3. Token del cittadino scaduto: nessuna chiamata, errore per il browser
$client = new FakeClient();
$dto = (new StanzaDelCittadinoBookingDTO())->setUserToken($expired);
check('scaduto autenticato: esito', 'unauthorized:token_expired', authenticate($dto, $client));
check('scaduto autenticato: chiamate', [], $client->calls);
check('scaduto autenticato: bearer', null, $client->bearer);

// 4. Token anonimo scaduto: il server lo rinnova
$client = new FakeClient();
$client->nextToken = $fresh;
$dto = (new StanzaDelCittadinoBookingDTO())->setUserToken($expired)->setUserTokenAnonymous(true);
check('scaduto anonimo: esito', 'ok', authenticate($dto, $client));
check('scaduto anonimo: chiamate', ['POST /api/session-auth'], $client->calls);
check('scaduto anonimo: token', $fresh, $dto->getUserToken());

// 5. Il client riconosce il 401 anche se il corpo ha error_message
$client = new FakeClient();
foreach ([
    '401 con error_message' => [401, '{"error_message":"Expired JWT Token"}'],
    '401 senza corpo' => [401, ''],
] as $label => [$code, $body]) {
    try {
        $client->parse($code, $body);
        check($label, 'StanzaDelCittadinoUnauthorizedException', 'nessuna eccezione');
    } catch (Throwable $e) {
        check($label, 'StanzaDelCittadinoUnauthorizedException/401', get_class($e) . '/' . $e->getCode());
    }
}
try {
    $client->parse(403, '{"error_message":"Forbidden"}');
    check('403 resta generica', 'Exception', 'nessuna eccezione');
} catch (Throwable $e) {
    check('403 resta generica', 'Exception', get_class($e));
}

echo "$passed passati, $failed falliti\n";
exit($failed > 0 ? 1 : 0);
