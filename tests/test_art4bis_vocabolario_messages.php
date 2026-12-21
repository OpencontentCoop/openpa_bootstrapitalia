<?php
/**
 * Messaggi d'errore del vocabolario art.4-bis: devono dire quale riga, qual e'
 * il problema (in particolare una tipologia valida ma con la categoria
 * sbagliata) e cosa scegliere. Logica pura: nessun contenuto creato.
 *
 * Run: docker exec sito-comunale-dev-app-1 php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art4bis_vocabolario_messages.php
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';
$script = eZScript::instance(['description' => 'art4bis messaggi', 'use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();

use OpenPABootstrapItalia\Anac\InvalidVocabolarioException;
use OpenPABootstrapItalia\Anac\Serializer\Art4BisSerializer;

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

// mapItem() non usa l'attributo: istanza senza costruttore
$serializer = (new ReflectionClass(Art4BisSerializer::class))->newInstanceWithoutConstructor();

function messaggio(Art4BisSerializer $s, array $riga)
{
    try {
        $s->mapItem($riga);
    } catch (InvalidVocabolarioException $e) {
        return $e->getMessage();
    }
    return null;
}

$base = ['anno' => '2026', 'trimestre' => '1', 'categoria_di_spesa' => 'uscite correnti', 'tipologia_di_spesa' => 'Altre spese correnti', 'importo' => '100', 'beneficiario' => 'Persona fisica'];
check('riga valida: nessun errore', null, messaggio($serializer, $base));

// Il caso del ticket: tipologia di "uscite correnti" con categoria "in conto capitale"
$msg = (string)messaggio($serializer, array_merge($base, ['categoria_di_spesa' => 'uscite in conto capitale', 'tipologia_di_spesa' => 'Acquisto di beni e di servizi']));
check('tipologia con categoria sbagliata: dice che e\' ammessa solo con "uscite correnti"', true, strpos($msg, "«Acquisto di beni e di servizi» è ammessa solo con la categoria «uscite correnti»") !== false);
check('tipologia con categoria sbagliata: dice la categoria della riga', true, strpos($msg, '«uscite in conto capitale»') !== false);
check('tipologia con categoria sbagliata: elenca le tipologie ammesse per la categoria della riga', true, strpos($msg, 'Investimenti in beni materiali') !== false && strpos($msg, 'Altre spese in conto capitale') !== false);
check('tipologia con categoria sbagliata: indica la riga', true, strpos($msg, "anno 2026, trimestre 1, beneficiario 'Persona fisica'") !== false);

// Tipologia che non esiste in nessuna categoria
$msg = (string)messaggio($serializer, array_merge($base, ['tipologia_di_spesa' => 'Spese varie']));
check('tipologia sconosciuta: non e\' ammessa per la categoria', true, strpos($msg, "«Spese varie» non è una tipologia ammessa per la categoria «uscite correnti»") !== false);
check('tipologia sconosciuta: elenca le ammesse', true, strpos($msg, 'Acquisto di beni e di servizi') !== false && strpos($msg, 'Altre spese correnti') !== false);
check('tipologia sconosciuta: indica la riga', true, strpos($msg, 'anno 2026, trimestre 1') !== false);

// Categoria e beneficiario sconosciuti
$msg = (string)messaggio($serializer, array_merge($base, ['categoria_di_spesa' => 'altro']));
check('categoria sconosciuta: elenca le categorie ammesse', true, strpos($msg, '«altro» non è un valore ammesso per «categoria_di_spesa»') !== false && strpos($msg, 'uscite in conto capitale') !== false);
$msg = (string)messaggio($serializer, array_merge($base, ['beneficiario' => 'Ditta']));
check('beneficiario sconosciuto: elenca i beneficiari ammessi', true, strpos($msg, '«Ditta» non è un valore ammesso per «beneficiario»') !== false && strpos($msg, 'Soggetto estero') !== false);

// Maiuscole/spazi restano tollerati
check('maiuscole e spazi tollerati', null, messaggio($serializer, array_merge($base, ['tipologia_di_spesa' => '  altre  SPESE correnti '])));

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
