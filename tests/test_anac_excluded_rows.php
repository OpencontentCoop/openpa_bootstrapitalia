<?php
/**
 * Test di Anac\ExcludedRows (logica pura, nessun kernel eZ).
 *
 * Run (container):
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_anac_excluded_rows.php 2>&1); echo "$OUT"'
 */

require __DIR__ . '/../classes/anac/ExcludedRows.php';

use OpenPABootstrapItalia\Anac\ExcludedRows;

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
    echo "FAIL $label\n  atteso:  " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n";
}

$r = new ExcludedRows();
check('vuoto: isEmpty', true, $r->isEmpty());
check('vuoto: count', 0, $r->count());
check('vuoto: message null', null, $r->message());

$r->add('Delibera 12/2024', "la data di adozione '31/02/2025' non esiste nel calendario");
check('una riga: count', 1, $r->count());
check('una riga: non vuoto', false, $r->isEmpty());
$m = $r->message();
check('singolare', true, strpos($m, 'Una riga non è stata pubblicata') === 0);
check('cita etichetta', true, strpos($m, 'Delibera 12/2024') !== false);
check('cita motivo', true, strpos($m, "non esiste nel calendario") !== false);
check('dice che resta visibile', true, strpos($m, 'Resta visibile nella pagina.') !== false);

// la stessa riga segnalata due volte (CSV e JSON) conta una volta
$r->add('Delibera 12/2024', "la data di adozione '31/02/2025' non esiste nel calendario");
check('duplicato CSV+JSON: count', 1, $r->count());

// stessa etichetta con motivo diverso = righe diverse (es. due atti con lo stesso oggetto e date sbagliate diverse)
$r->add('Delibera 12/2024', 'altro motivo');
check('stessa etichetta, altro motivo: count', 2, $r->count());
$r->add('Delibera 12/2024', 'altro motivo');
check('stessa etichetta e motivo ripetuti: count', 2, $r->count());
$r = new ExcludedRows();
$r->add('Delibera 12/2024', "la data di adozione '31/02/2025' non esiste nel calendario");

$r->add('Delibera 13/2024', 'manca la data di adozione');
$r->add('Delibera 14/2024', "l'anno '1999' è anteriore al 2000");
check('tre righe: count', 3, $r->count());
$m = $r->message();
check('plurale', true, strpos($m, '3 righe non sono state pubblicate') === 0);
check('plurale: restano visibili', true, strpos($m, 'Restano visibili nella pagina.') !== false);
check('plurale: ogni riga col suo motivo', true, strpos($m, 'Delibera 13/2024: manca la data di adozione') !== false);

// ambiti diversi (es. piu' dataset dello stesso schema): stessa etichetta in ambiti diversi sono righe diverse
$s = new ExcludedRows();
$s->add('2020', 'anno mancante', 'costi');
$s->add('2020', 'anno mancante', 'servizi');
check('due ambiti: count', 2, $s->count());
check('count per ambito', 1, $s->count('costi'));
check('message per ambito: solo una riga', true, strpos($s->message('costi'), 'Una riga') === 0);
check('ambito senza righe: null', null, $s->message('altro'));

// sostantivo personalizzato (art.42: provvedimenti)
$p = new ExcludedRows('provvedimento', 'provvedimenti', false);
$p->add('Ordinanza 1', 'manca il numero');
check('sostantivo singolare', true, strpos($p->message(), 'Un provvedimento non è stato pubblicato') === 0);
$p->add('Ordinanza 2', 'manca il numero');
check('sostantivo plurale', true, strpos($p->message(), '2 provvedimenti non sono stati pubblicati') === 0);

// senza fusione: ogni add() e' una riga (art.42 legge le righe una volta sola)
$d = new ExcludedRows('provvedimento', 'provvedimenti', false, false);
$d->add('DOPPIO', 'manca il numero');
$d->add('DOPPIO', 'manca il numero');
check('senza fusione: due righe uguali contate entrambe', 2, $d->count());

// elenco lungo: si accorcia
$l = new ExcludedRows();
for ($i = 1; $i <= 15; $i++) {
    $l->add("Riga $i", 'manca il numero');
}
$m = $l->message();
check('elenco lungo: totale esatto', true, strpos($m, '15 righe') === 0);
check('elenco lungo: mostra le prime', true, strpos($m, 'Riga 10:') !== false);
check('elenco lungo: non la undicesima', true, strpos($m, 'Riga 11:') === false);
check('elenco lungo: "altre 5"', true, strpos($m, 'e altre 5') !== false);

echo "\n{$PASSED} controlli ok, {$FAILED} falliti\n";
exit($FAILED > 0 ? 1 : 0);
