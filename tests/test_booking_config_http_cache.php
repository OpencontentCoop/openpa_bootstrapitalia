<?php
/**
 * Verifica la cache HTTP di /api/openapi/booking-config:
 * - le risposte normali sono cacheabili da Varnish e portano il tag booking-config
 *   (così StanzaDelCittadinoBooking::invalidateHttpCache() le può invalidare tutte);
 * - le richieste refresh/drop non sono mai cacheabili (altrimenti un secondo
 *   refresh entro il TTL verrebbe servito da Varnish senza aggiornare la view);
 * - invalidateHttpCache() non solleva eccezioni, anche senza Varnish raggiungibile.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_booking_config_http_cache.php 2>&1); echo "$OUT"'
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';

$script = eZScript::instance([
    'description'    => 'booking-config http cache test',
    'use-session'    => false,
    'use-modules'    => true,
    'use-extensions' => true,
]);
$script->startup();
$script->initialize();

$PASSED = 0;
$FAILED = 0;

function assert_true(bool $condition, string $label): void
{
    global $PASSED, $FAILED;
    if ($condition) { echo "\033[32m[PASS]\033[0m $label\n"; $PASSED++; }
    else            { echo "\033[31m[FAIL]\033[0m $label\n"; $FAILED++; }
}

function has_header_starting_with(array $headers, string $prefix): bool
{
    foreach ($headers as $header) {
        if (stripos($header, $prefix) === 0) {
            return true;
        }
    }
    return false;
}

assert_true(StanzaDelCittadinoBooking::HTTP_CACHE_TAG === 'booking-config', 'Il tag Varnish è booking-config');

$cacheable = BookingOperationFactory::buildCacheHeaders(false);
assert_true(in_array('Cache-Control: public, must-revalidate, max-age=10, s-maxage=600', $cacheable, true), 'Risposta normale: Cache-Control pubblico invariato (s-maxage=600)');
assert_true(in_array('X-Cache-Tags: booking-config', $cacheable, true), 'Risposta normale: header X-Cache-Tags: booking-config');

$bypass = BookingOperationFactory::buildCacheHeaders(true);
assert_true(in_array('Cache-Control: private, no-cache, no-store, must-revalidate', $bypass, true), 'refresh/drop: Cache-Control private no-store');
assert_true(!has_header_starting_with($bypass, 'Cache-Control: public'), 'refresh/drop: nessun Cache-Control pubblico');
assert_true(!has_header_starting_with($bypass, 'X-Cache-Tags'), 'refresh/drop: nessun X-Cache-Tags');

try {
    StanzaDelCittadinoBooking::invalidateHttpCache();
    assert_true(true, 'invalidateHttpCache() non solleva eccezioni');
} catch (\Throwable $e) {
    assert_true(false, 'invalidateHttpCache() non solleva eccezioni (' . $e->getMessage() . ')');
}

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
