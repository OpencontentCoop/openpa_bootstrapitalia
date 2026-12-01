<?php
/**
 * Test di StrictUrlChecker (logica pura, nessun kernel eZ).
 * Run: php tests/test_strict_url_checker.php
 */

require __DIR__ . '/../classes/validators/StrictUrlChecker.php';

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
function ok($label, $url, array $schemes = StrictUrlChecker::DEFAULT_SCHEMES)
{
    check("valido: $label", null, StrictUrlChecker::check($url, $schemes));
}
function ko($label, $url, array $schemes = StrictUrlChecker::DEFAULT_SCHEMES)
{
    $result = StrictUrlChecker::check($url, $schemes);
    check("non valido: $label", true, is_string($result) && $result !== '');
}

// --- Validi
ok('https semplice', 'https://www.comune.it');
ok('http con path e query', 'http://www.comune.it/path/pagina.html?a=1&b=2#ancora');
ok('porta', 'https://comune.it:8443/x');
ok('host con accento (IDN)', 'https://www.città.it/');
ok('sottodominio e trattino', 'https://servizi-online.comune.bugliano.pi.it/');
ok('IPv4', 'https://10.0.0.1/x');
ok('IPv6', 'https://[2001:db8::1]/x');
ok('mailto', 'mailto:info@comune.it');
ok('mailto con piu indirizzi e subject', 'mailto:a@comune.it,b@comune.it?subject=Ciao');
ok('tel internazionale', 'tel:+390461495111');
ok('tel breve (numero unico)', 'tel:1522');
ok('tel con trattini', 'tel:+39-0461-495111');
ok('schema maiuscolo', 'HTTPS://www.comune.it');
ok('vuoto (lo gestisce il campo obbligatorio)', '');
ok('solo spazi (equivale a vuoto)', '   ');
ok('spazi ai bordi ignorati', '  https://www.comune.it/x  ');

// --- Non validi
ko('senza schema', 'www.comune.it');
ko('una sola barra', 'http:/www.gazzettaufficiale.it/eli/id/2012/02/27/12A01799/sg');
ko('host senza punto', 'https://hhhh');
ko('host mancante', 'https://');
ko('spazio nell\'host', 'https://exa mple.it');
ko('spazio dopo lo schema', 'https:// comune.it');
ko('spazio nel path', 'https://comune.it/a b');
ko('javascript', 'javascript:alert(1)');
ko('javascript con tab', "java\tscript:alert(1)");
ko('data', 'data:text/html,<script>alert(1)</script>');
ko('chrome-extension', 'chrome-extension://efaidnbmnnnibpcajpcglclefindmkaj/https://www.comune.it/x.pdf');
ko('percorso relativo', '/Servizi/Anagrafe');
ko('percorso di rete windows', 'U:\\11 INFO_UE\\EUROPE DIRECT');
ko('testo libero', 'omunita-germaniche-del-Trentino');
ko('credenziali nell\'url', 'https://utente:password@comune.it/');
ko('porta fuori range', 'https://comune.it:99999/');
ko('label che inizia con trattino', 'https://-comune.it/');
ko('tld numerico', 'https://comune.123/');
ko('ftp non consentito', 'ftp://comune.it/file');
ko('mailto vuoto', 'mailto:');
ko('mailto non valido', 'mailto:non-una-mail');
ko('mailto con una mail non valida', 'mailto:a@comune.it,xxx');
ko('tel con lettere', 'tel:abc');
ko('tel con spazi interni', 'tel:+39 0461 495111');
ko('tel vuoto', 'tel:');
ko('caratteri non validi nel path', 'https://comune.it/<script>');
ko('porta zero', 'https://comune.it:0/');
ko('host con punto finale', 'https://comune.it./');
ko('url troppo lungo','https://comune.it/' . str_repeat('a', 2100));

// --- Schemi configurabili
ko('mailto non ammesso se la lista e solo http(s)', 'mailto:info@comune.it', ['http', 'https']);
ko('tel non ammesso se la lista e solo http(s)', 'tel:1522', ['http', 'https']);
ko('http non ammesso se la lista e solo https', 'http://www.comune.it', ['https']);
ok('https ammesso se la lista e solo https', 'https://www.comune.it', ['https']);
ok('lista con maiuscole nel config', 'mailto:info@comune.it', ['HTTPS', 'MailTo']);

// --- Messaggi
$msg = StrictUrlChecker::check('www.comune.it', ['http', 'https', 'mailto', 'tel']);
check('messaggio senza schema cita https://', true, strpos($msg, 'https://') !== false);
check('messaggio senza schema NON cita mailto: (ammessi ma non pubblicizzati)', false, strpos($msg, 'mailto:') !== false);
check('messaggio senza schema NON cita tel:', false, strpos($msg, 'tel:') !== false);
check('messaggio senza schema NON cita http:// (solo https://)', false, strpos(str_replace('https://', '', $msg), 'http://') !== false);
$msg = StrictUrlChecker::check('www.comune.it', ['http']);
check('se https non e ammesso il messaggio cita http://', true, strpos($msg, 'http://') !== false);
$msg = StrictUrlChecker::check('www.comune.it', ['mailto']);
check('se non ci sono schemi web il messaggio cita lo schema ammesso', true, strpos($msg, 'mailto:') !== false);
$msg = StrictUrlChecker::check('ftp://comune.it', ['https', 'mailto']);
check('schema non consentito: messaggio semplice con https://', true, strpos($msg, 'https://') !== false && strpos($msg, 'mailto:') === false);
$msg = StrictUrlChecker::check('www.comune.it', ['http', 'https']);
check('messaggio con solo http(s) non cita mailto:', false, strpos($msg, 'mailto:') !== false);
$msg = StrictUrlChecker::check('javascript:alert(1)', ['http', 'https']);
check('messaggio schema non consentito', true, is_string($msg) && stripos($msg, 'javascript') !== false);

// --- normalize
check('normalize toglie spazi ai bordi', 'https://x.it', StrictUrlChecker::normalize("  https://x.it \n"));
check('normalize non tocca gli spazi interni', 'https://x.it/a b', StrictUrlChecker::normalize(' https://x.it/a b '));

// --- safeHref (difesa in visualizzazione, sempre attiva): toglie solo gli schemi pericolosi
check('safeHref javascript', '', StrictUrlChecker::safeHref('javascript:alert(1)'));
check('safeHref javascript con tab', '', StrictUrlChecker::safeHref("java\tscript:alert(1)"));
check('safeHref javascript con a capo', '', StrictUrlChecker::safeHref("java\nscript:alert(1)"));
check('safeHref javascript maiuscolo e spazio iniziale', '', StrictUrlChecker::safeHref(' JaVaScRiPt:alert(1)'));
check('safeHref data', '', StrictUrlChecker::safeHref('data:text/html,x'));
check('safeHref vbscript', '', StrictUrlChecker::safeHref('vbscript:x'));
check('safeHref https invariato', 'https://www.comune.it/x?a=1', StrictUrlChecker::safeHref('https://www.comune.it/x?a=1'));
check('safeHref relativo invariato', '/Servizi/Anagrafe', StrictUrlChecker::safeHref('/Servizi/Anagrafe'));
check('safeHref senza schema invariato (compatibilita)', 'www.comune.it', StrictUrlChecker::safeHref('www.comune.it'));
check('safeHref mailto invariato', 'mailto:a@comune.it', StrictUrlChecker::safeHref('mailto:a@comune.it'));
check('safeHref tel invariato', 'tel:1522', StrictUrlChecker::safeHref('tel:1522'));
check('safeHref toglie spazi ai bordi', 'https://x.it', StrictUrlChecker::safeHref("  https://x.it \n"));
check('safeHref vuoto', '', StrictUrlChecker::safeHref(''));
check('safeHref null', '', StrictUrlChecker::safeHref(null));

echo "\n$passed passati, $failed falliti\n";
exit($failed > 0 ? 1 : 0);
