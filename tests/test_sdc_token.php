<?php
/**
 * Test di StanzaDelCittadinoToken (logica pura, nessun kernel eZ).
 * Run: php tests/test_sdc_token.php
 */

require __DIR__ . '/../classes/bridge/StanzaDelCittadinoToken.php';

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

function b64url($data)
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function jwt(array $payload)
{
    return b64url('{"alg":"RS256","typ":"JWT"}') . '.' . b64url(json_encode($payload)) . '.firma';
}

$now = 1765659600;

// Decodifica
check('payload semplice', ['id' => 'abc', 'exp' => 10], StanzaDelCittadinoToken::decodePayload(jwt(['id' => 'abc', 'exp' => 10])));
// questi caratteri producono "-" e "_" in base64url: base64_decode non stretto li scarterebbe
$tricky = ['id' => 'u', 'name' => '?' . '?>?>>?' . '?>', 'exp' => $now + 3600];
check('payload con caratteri base64url', $tricky, StanzaDelCittadinoToken::decodePayload(jwt($tricky)));
check('token vuoto', null, StanzaDelCittadinoToken::decodePayload(''));
check('token null', null, StanzaDelCittadinoToken::decodePayload(null));
check('token senza punti', null, StanzaDelCittadinoToken::decodePayload('nonunjwt'));
check('payload non json', null, StanzaDelCittadinoToken::decodePayload('a.' . b64url('xx') . '.c'));

// Scadenza
check('valido', false, StanzaDelCittadinoToken::isExpired(jwt(['exp' => $now + 3600]), 30, $now));
check('scaduto', true, StanzaDelCittadinoToken::isExpired(jwt(['exp' => $now - 1]), 30, $now));
check('dentro il margine', true, StanzaDelCittadinoToken::isExpired(jwt(['exp' => $now + 10]), 30, $now));
check('appena fuori dal margine', false, StanzaDelCittadinoToken::isExpired(jwt(['exp' => $now + 31]), 30, $now));
check('exp come stringa', true, StanzaDelCittadinoToken::isExpired(jwt(['exp' => (string)($now - 5)]), 30, $now));
// Senza exp non si sa: decide la Stanza del Cittadino
check('senza exp', false, StanzaDelCittadinoToken::isExpired(jwt(['id' => 'x']), 30, $now));
check('illeggibile', false, StanzaDelCittadinoToken::isExpired('nonunjwt', 30, $now));
check('vuoto', false, StanzaDelCittadinoToken::isExpired('', 30, $now));

echo "$passed passati, $failed falliti\n";
exit($failed > 0 ? 1 : 0);
