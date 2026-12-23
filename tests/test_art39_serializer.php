<?php
/**
 * Test della logica pura di Art39Serializer (nessun kernel eZ: serve solo l'autoload Composer per
 * JsonSchema\Validator) e validazione del JSON contro lo schema reale art.39-v1.0.
 *
 * Run (container):
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art39_serializer.php 2>&1); echo "$OUT"'
 */

require_once '/var/www/html/vendor/autoload.php';
require __DIR__ . '/../classes/anac/CsvLineBuilder.php';
require __DIR__ . '/../classes/anac/InvalidDateException.php';
require __DIR__ . '/../classes/anac/DateRules.php';
require __DIR__ . '/../classes/anac/InvalidAnacSchemaException.php';
require __DIR__ . '/../classes/anac/JsonSchemaValidator.php';
require __DIR__ . '/../classes/anac/Serializer/Art39Serializer.php';
require_once __DIR__ . '/anac_ini_stub.php';
require_once __DIR__ . '/../classes/anac/AnacSchema.php';

use OpenPABootstrapItalia\Anac\Serializer\Art39Serializer as S;
use OpenPABootstrapItalia\Anac\InvalidAnacSchemaException;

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
function throwsInvalid(callable $fn)
{
    try {
        $fn();
    } catch (InvalidAnacSchemaException $e) {
        return true;
    }

    return false;
}

$amm = ['codiceFiscale' => '12345678633', 'denominazione' => 'Comune di prova'];

// --- date e url ---
check('url https', true, S::isUrlValido('https://www.comune.it/doc.pdf'));
check('url http', true, S::isUrlValido('http://www.comune.it/doc'));
check('url senza protocollo', false, S::isUrlValido('www.comune.it/doc'));
check('url vuoto', false, S::isUrlValido(''));

// --- mapAtto ---
$rigaOk = ['tipo_atto' => ' Delibera ', 'oggetto' => 'Approvazione del PGT', 'data_approvazione' => '01/03/2025', 'documento' => 'https://www.comune.it/d.pdf'];
list($atto, $err) = S::mapAtto($rigaOk);
check('mapAtto ok: nessun errore', null, $err);
check('mapAtto ok: trim e campi', ['tipoAtto' => 'Delibera', 'oggetto' => 'Approvazione del PGT', 'dataApprovazione' => '01/03/2025', 'urlDocumento' => 'https://www.comune.it/d.pdf'], $atto);
list($atto, $err) = S::mapAtto(array_merge($rigaOk, ['documento' => 'abc']));
check('mapAtto link non valido: scartato', null, $atto);
check('mapAtto link non valido: messaggio', true, strpos($err, 'link al documento non valido') !== false && strpos($err, 'Approvazione del PGT') !== false);
list($atto, $err) = S::mapAtto(array_merge($rigaOk, ['data_approvazione' => '31/02/2025', 'tipo_atto' => '']));
check('mapAtto più problemi: scartato', null, $atto);
check('mapAtto più problemi: elencati tutti', true, strpos($err, 'tipo di atto mancante') !== false && strpos($err, "la data di approvazione '31/02/2025' non esiste nel calendario") !== false);
// stesse regole di tutti gli schemi (DateRules): g/m/aaaa ok, ISO / timestamp / solo cifre / anno < 2000 scartati
list($atto, ) = S::mapAtto(array_merge($rigaOk, ['data_approvazione' => '5/3/2025']));
check('mapAtto data g/m/aaaa accettata e portata a due cifre', '05/03/2025', $atto['dataApprovazione']);
foreach (['2025-03-01' => 'non è scritto', (string)mktime(12, 0, 0, 5, 12, 2016) => 'non è scritto', '20250301' => 'non è scritto', '01/03/1999' => 'anteriore al 2000', '' => 'manca la data di approvazione'] as $valore => $motivo) {
    list($atto, $err) = S::mapAtto(array_merge($rigaOk, ['data_approvazione' => $valore]));
    check("mapAtto data '$valore' scartata", null, $atto);
    check("mapAtto data '$valore': motivo", true, strpos((string)$err, $motivo) !== false);
}

// --- ordinamento atti ---
$a1 = ['tipoAtto' => 'A', 'oggetto' => 'vecchio', 'dataApprovazione' => '12/05/2016', 'urlDocumento' => 'https://x.it/1'];
$a2 = ['tipoAtto' => 'B', 'oggetto' => 'nuovo', 'dataApprovazione' => '20/11/2024', 'urlDocumento' => 'https://x.it/2'];
$a3 = ['tipoAtto' => 'C', 'oggetto' => 'nuovo bis', 'dataApprovazione' => '20/11/2024', 'urlDocumento' => 'https://x.it/3'];
check('sortAtti: più recente prima, parità = ordine di inserimento', ['nuovo', 'nuovo bis', 'vecchio'], array_column(S::sortAtti([$a1, $a2, $a3]), 'oggetto'));

// --- CSV piani ---
$csv = S::csvPiani(S::sortAtti([$a1, $a2]));
check('csv piani', "TIPO_ATTO;OGGETTO;DATA_APPROVAZIONE;LINK_ATTO\nB;nuovo;20/11/2024;https://x.it/2\nA;vecchio;12/05/2016;https://x.it/1\n", $csv);
check('csv piani vuoto: solo intestazione', "TIPO_ATTO;OGGETTO;DATA_APPROVAZIONE;LINK_ATTO\n", S::csvPiani([]));
$csvEsc = S::csvPiani([['tipoAtto' => 'Delibera', 'oggetto' => 'Piano; "bis"', 'dataApprovazione' => '01/03/2025', 'urlDocumento' => 'https://x.it/a']]);
check('csv piani: escape ; e virgolette', "TIPO_ATTO;OGGETTO;DATA_APPROVAZIONE;LINK_ATTO\nDelibera;\"Piano; \"\"bis\"\"\";01/03/2025;https://x.it/a\n", $csvEsc);

// --- buildVariante ---
$grezza = [
    'tipoAtto' => 'Delibera', 'oggetto' => 'Variante al PGT',
    'adozione' => ['numero' => 'Delibera n. 12/2025', 'data' => '15/03/2025', 'url' => 'https://x.it/adozione'],
    'avviso' => ['url' => 'https://x.it/avviso', 'modalitaId' => 1, 'termine' => '30/06/2025'],
    'proposte' => [
        ['proponenteId' => 2, 'oggetto' => 'Proposta vecchia', 'url' => 'https://x.it/p1', 'ts' => 1000],
        ['proponenteId' => 1, 'oggetto' => 'Proposta nuova', 'url' => 'https://x.it/p2', 'ts' => 2000],
    ],
    'approvazione' => ['motivazione' => 'Perché sì', 'url' => 'https://x.it/approvazione'],
    'atti' => [
        ['tipoAtto' => 'Parere', 'oggetto' => 'Parere vecchio', 'url' => 'https://x.it/a1', 'ts' => 10],
        ['tipoAtto' => 'Studio', 'oggetto' => 'Studio nuovo', 'url' => 'https://x.it/a2', 'ts' => 20],
        ['tipoAtto' => 'Altro', 'oggetto' => 'Altro nuovissimo', 'url' => 'https://x.it/a3', 'ts' => 30],
    ],
];
$v = S::buildVariante($grezza);
check('variante: enum modalità', 'Trasmissione online (pec)', $v['avviso']['modalita']);
check('variante: proposte ordinate dalla più recente', ['Proposta nuova', 'Proposta vecchia'], array_column($v['proposte'], 'oggetto'));
check('variante: Società senza accento', 'Societa', $v['proposte'][1]['proponente']);
check('variante: Privato cittadino', 'Privato cittadino', $v['proposte'][0]['proponente']);
check('variante: atti istruttori ordinati', ['Altro nuovissimo', 'Studio nuovo', 'Parere vecchio'], array_column($v['attiIstruttori'], 'oggetto'));
check('variante: chiavi esatte', ['tipoAtto', 'oggetto', 'deliberaAdozione', 'avviso', 'proposte', 'deliberaApprovazione', 'attiIstruttori'], array_keys($v));

$minima = $grezza;
$minima['proposte'] = [];
$minima['atti'] = [];
$vMin = S::buildVariante($minima);
check('variante minima: senza proposte', false, array_key_exists('proposte', $vMin));
check('variante minima: senza atti istruttori', false, array_key_exists('attiIstruttori', $vMin));

foreach ([
    'modalità non valida' => function ($g) { $g['avviso']['modalitaId'] = 9; return $g; },
    'modalità mancante' => function ($g) { $g['avviso']['modalitaId'] = 0; return $g; },
    'data adozione vuota' => function ($g) { $g['adozione']['data'] = ''; return $g; },
    'termine non valido' => function ($g) { $g['avviso']['termine'] = '31/04/2025'; return $g; },
    'proponente non valido' => function ($g) { $g['proposte'][0]['proponenteId'] = 7; return $g; },
] as $label => $mutate) {
    $lancia = false;
    try {
        S::buildVariante($mutate($grezza));
    } catch (\InvalidArgumentException $e) {
        $lancia = true;
    }
    check("variante: $label lancia", true, $lancia);
}

// --- CSV varianti ---
$csvV = explode("\n", rtrim(S::csvVarianti([$v, $vMin]), "\n"));
check('csv varianti: 15 colonne in intestazione', 15, count(explode(';', $csvV[0])));
check('csv varianti: variante con 2 proposte e 3 atti = 3 righe + minima 1 + intestazione', 5, count($csvV));
$r1 = str_getcsv($csvV[1], ';');
check('csv varianti: riga 1 proposta più recente', 'Proposta nuova', $r1[9]);
check('csv varianti: riga 1 proponente', 'Privato cittadino', $r1[8]);
check('csv varianti: riga 1 modalità', 'Trasmissione online (pec)', $r1[6]);
check('csv varianti: riga 1 atto ulteriore', 'Altro', $r1[13]);
$r3 = str_getcsv($csvV[3], ';');
check('csv varianti: riga 3 senza proposta (solo atto)', ['', '', '', 'Parere', 'https://x.it/a1'], [$r3[8], $r3[9], $r3[10], $r3[13], $r3[14]]);
check('csv varianti: riga 3 ripete i dati della variante', 'Delibera n. 12/2025', $r3[2]);
$r4 = str_getcsv($csvV[4], ';');
check('csv varianti: minima, proposta e atto vuoti', ['', '', '', '', ''], [$r4[8], $r4[9], $r4[10], $r4[13], $r4[14]]);

// --- JSON: validazione contro lo schema reale ---
$json = S::buildJson(S::sortAtti([$a1, $a2]), [$v, $vMin], $amm, '22/05/2026', '04/12/2026');
check('json: prodotto', true, is_string($json));
$decoded = json_decode($json, true);
check('json: $schema', \OpenPABootstrapItalia\Anac\AnacSchema::url('art.39'), $decoded['$schema']);
check('json: attiDiGoverno ordinati', ['nuovo', 'vecchio'], array_column($decoded['attiDiGoverno'], 'oggetto'));
check('json: due varianti', 2, count($decoded['variantiUrbanistiche']));
check('json: minima senza chiave proposte', false, array_key_exists('proposte', $decoded['variantiUrbanistiche'][1]));
check('json: solo atti, niente varianti', false, array_key_exists('variantiUrbanistiche', json_decode(S::buildJson([$a2], [], $amm, '01/01/2026', '01/01/2026'), true)));
check('json: solo varianti, niente atti', false, array_key_exists('attiDiGoverno', json_decode(S::buildJson([], [$v], $amm, '01/01/2026', '01/01/2026'), true)));
check('json: nessun dato = null (omesso)', null, S::buildJson([], [], $amm, '01/01/2026', '01/01/2026'));

// l'esempio ufficiale ANAC valida contro lo stesso schema (verifica del fixture)
$esempio = [
    '$schema' => \OpenPABootstrapItalia\Anac\AnacSchema::url('art.39'),
    'intestazione' => ['amministrazione' => $amm, 'dataPrimaPubblicazione' => '22/05/2026', 'dataUltimaModifica' => '22/05/2026'],
    'attiDiGoverno' => [['tipoAtto' => 'Delibera', 'oggetto' => 'Approvazione del PGT', 'dataApprovazione' => '01/03/2025', 'urlDocumento' => 'https://www.dominio/delibera_n.xyz.pdf']],
];
\OpenPABootstrapItalia\Anac\JsonSchemaValidator::validate(\OpenPABootstrapItalia\Anac\AnacSchema::file('art.39'), json_encode($esempio));
check('esempio ANAC valida', true, true);

// dati non conformi vengono respinti dallo schema (rete di sicurezza oltre ai controlli del serializer)
$cattivo = $esempio;
$cattivo['attiDiGoverno'][0]['urlDocumento'] = 'www.dominio/senza-protocollo';
check('schema respinge url senza protocollo', true, throwsInvalid(function () use ($cattivo) {
    \OpenPABootstrapItalia\Anac\JsonSchemaValidator::validate(\OpenPABootstrapItalia\Anac\AnacSchema::file('art.39'), json_encode($cattivo));
}));
$cattivo = $esempio;
$cattivo['attiDiGoverno'][0]['dataApprovazione'] = '2025-03-01';
check('schema respinge data iso', true, throwsInvalid(function () use ($cattivo) {
    \OpenPABootstrapItalia\Anac\JsonSchemaValidator::validate(\OpenPABootstrapItalia\Anac\AnacSchema::file('art.39'), json_encode($cattivo));
}));
$cattivo = $esempio;
$cattivo['attiDiGoverno'][0]['extra'] = 'x';
check('schema respinge attributi estranei', true, throwsInvalid(function () use ($cattivo) {
    \OpenPABootstrapItalia\Anac\JsonSchemaValidator::validate(\OpenPABootstrapItalia\Anac\AnacSchema::file('art.39'), json_encode($cattivo));
}));
$cattivo = json_decode($json, true);
$cattivo['variantiUrbanistiche'][0]['proposte'][0]['proponente'] = 'Società';
check('schema respinge "Società" con accento', true, throwsInvalid(function () use ($cattivo) {
    \OpenPABootstrapItalia\Anac\JsonSchemaValidator::validate(\OpenPABootstrapItalia\Anac\AnacSchema::file('art.39'), json_encode($cattivo, JSON_UNESCAPED_UNICODE));
}));

echo "\n$PASSED passati, $FAILED falliti\n";
exit($FAILED > 0 ? 1 : 0);
