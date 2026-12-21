<?php
/**
 * Tabella OIV: per "Altri atti dell'organismo" la colonna Tipo mostra il nome
 * del tipo, non il titolo del documento (che sta gia' nella colonna Documento).
 * Il CSV/JSON ANAC non cambia: per quel tipo ANAC non prevede una stringa fissa.
 * Logica pura: nessun contenuto creato.
 *
 * Run: docker exec sito-comunale-dev-app-1 php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art31_oiv_tipo_altri_atti.php
 */

$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';
$script = eZScript::instance(['description' => 'art31 tipo altri atti', 'use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();

use OpenPABootstrapItalia\Anac\PageArt31DocumentiProvider;
use OpenPABootstrapItalia\Anac\Serializer\Art31Serializer;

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

$provider = (new ReflectionClass(PageArt31DocumentiProvider::class))->newInstanceWithoutConstructor();
$translateTipo = new ReflectionMethod(PageArt31DocumentiProvider::class, 'translateTipo');
$translateTipo->setAccessible(true);
$tipo = function ($key) use ($provider, $translateTipo) {
    return $translateTipo->invoke($provider, $key);
};

check('altri atti: nome del tipo (non il titolo)', "Altri atti dell'organismo", $tipo(Art31Serializer::KEY_ALTRI_ATTI_ORGANISMO));
check('validazione performance invariata', 'Documento di validazione della Relazione sulla Performance', $tipo(Art31Serializer::KEY_VALIDAZIONE_PERFORMANCE));
check('relazione sistema di valutazione invariata', 'Relazione sul funzionamento complessivo del Sistema di valutazione, trasparenza e integrità dei controlli interni', $tipo(Art31Serializer::KEY_RELAZIONE_SISTEMA_VALUTAZIONE));
check('bilancio di previsione invariato', 'Relazione amministrativa e contabile al bilancio di previsione o budget e alle relative variazioni', $tipo(Art31Serializer::KEY_RELAZIONE_BILANCIO_PREVISIONE));
check('conto consuntivo invariato', 'Relazioni amministrativa e contabile al conto consuntivo o al bilancio di esercizio', $tipo(Art31Serializer::KEY_RELAZIONE_CONTO_CONSUNTIVO));

// CSV ANAC: per "altri atti" resta il titolo del documento (nessuna stringa fissa in TIPO_DOCUMENTO_CSV)
check('CSV ANAC: nessuna stringa fissa per altri atti', false, isset(Art31Serializer::TIPO_DOCUMENTO_CSV[Art31Serializer::KEY_ALTRI_ATTI_ORGANISMO]));

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
