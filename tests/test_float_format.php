<?php
/**
 * Test di OpenPABootstrapItaliaOperators::formatFloat (logica pura, nessun kernel eZ).
 * Run: php tests/test_float_format.php
 */

require __DIR__ . '/../autoloads/openpabootstrapitaliaoperators.php';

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

function ita($n)
{
    return OpenPABootstrapItaliaOperators::formatFloat($n, ',', '.', '-', '');
}

// Regressione: i valori interi non devono avere il separatore decimale finale
check('intero 10', '10', ita(10.0));
check('intero 100', '100', ita(100.0));
check('zero', '0', ita(0.0));
check('migliaia intere', '1.000', ita(1000.0));
check('negativo intero', '-10', ita(-10.0));

// Comportamento invariato per i valori con decimali
check('un decimale', '10,5', ita(10.5));
check('due decimali', '33,33', ita(33.33));
check('molti decimali', '9,000121212', ita(9.000121212));
check('oltre 10 decimali arrotondati', '9,0001212123', ita(9.00012121234567));
check('errore float', '0,3', ita(0.1 + 0.2));
check('migliaia con decimali', '12.345,6789', ita(12345.6789));
check('negativo con decimali', '-0,25', ita(-0.25));

// Altri locale (es. en-GB)
check('en intero', '10', OpenPABootstrapItaliaOperators::formatFloat(10.0, '.', ',', '-', ''));
check('en decimali', '1,234.5', OpenPABootstrapItaliaOperators::formatFloat(1234.5, '.', ',', '-', ''));

echo "Passed: $passed, Failed: $failed\n";
exit($failed ? 1 : 0);
