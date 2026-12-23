<?php
/**
 * Test dei blocchi art.12 co.1-2 ricavati da dataset (riferimenti normativi, atti amministrativi generali, statuti):
 * mapping riga -> campi ANAC, vocabolari chiusi, link http/https, date gg/mm/aaaa, intestazioni CSV esatte.
 * Logica pura, nessun kernel eZ. Piano: docs/superpowers/plans/2026-12-09-anac-art12-atti-generali.md
 * Run: php tests/test_art12_atti_generali.php
 */

require __DIR__ . '/../classes/anac/CsvLineBuilder.php';
require __DIR__ . '/../classes/anac/InvalidVocabolarioException.php';
require __DIR__ . '/../classes/anac/InvalidDateException.php';
require __DIR__ . '/../classes/anac/DateRules.php';
require __DIR__ . '/../classes/anac/Serializer/Art12AttiGeneraliSerializer.php';
require __DIR__ . '/../classes/anac/Serializer/Art12DocumentiSerializer.php';
require_once __DIR__ . '/anac_ini_stub.php';
require_once __DIR__ . '/../classes/anac/InvalidAnacSchemaException.php';
require_once __DIR__ . '/../classes/anac/JsonSchemaValidator.php';
require_once __DIR__ . '/../classes/anac/AnacSchema.php';

use OpenPABootstrapItalia\Anac\InvalidVocabolarioException;
use OpenPABootstrapItalia\Anac\Serializer\Art12AttiGeneraliSerializer as S;
use OpenPABootstrapItalia\Anac\Serializer\Art12DocumentiSerializer as D;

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

/** @return string|false motivo ('formato', 'inesistente', 'anno_minimo', 'vuota') se la data non e' valida, false se non lancia */
function throwsData(callable $fn)
{
    try {
        $fn();
    } catch (\OpenPABootstrapItalia\Anac\InvalidDateException $e) {
        return $e->getReason();
    }

    return false;
}

function throwsVocabolario(callable $fn)
{
    try {
        $fn();
    } catch (InvalidVocabolarioException $e) {
        return $e->getMessage();
    }

    return false;
}

// ------------------------------------------------------------------ riferimenti normativi
check(
    'rif: riferimento ripulito dagli spazi',
    ['riferimento' => 'D.lgs. 267/2000', 'link' => 'https://www.normattiva.it/x'],
    S::mapRiferimento(['riferimento' => ' D.lgs. 267/2000 ', 'link' => ' https://www.normattiva.it/x '])
);
check('rif: link ftp rifiutato', true, throwsVocabolario(function () {
    S::mapRiferimento(['riferimento' => 'X', 'link' => 'ftp://x']);
}) !== false);
check('rif: link vuoto rifiutato', true, throwsVocabolario(function () {
    S::mapRiferimento(['riferimento' => 'X', 'link' => '']);
}) !== false);
check('rif: link senza schema rifiutato', true, throwsVocabolario(function () {
    S::mapRiferimento(['riferimento' => 'X', 'link' => 'www.normattiva.it']);
}) !== false);
check('rif: riferimento vuoto rifiutato', true, throwsVocabolario(function () {
    S::mapRiferimento(['riferimento' => '  ', 'link' => 'https://a.it']);
}) !== false);
$msg = throwsVocabolario(function () {
    S::mapRiferimento(['riferimento' => 'X', 'link' => 'ftp://x']);
});
check('rif: il messaggio dice quale valore e quale campo', true, strpos($msg, 'ftp://x') !== false && strpos($msg, 'link') !== false);

// ------------------------------------------------------------------ atti amministrativi generali
$atto = ['tipo_atto' => 'circolare', 'denominazione' => ' Circolare n. 3 ', 'data' => '01/01/2025', 'link' => 'https://ente.example/atti/3'];
check(
    'atti: tipo normalizzato (maiuscole), data invariata',
    ['tipoAtto' => 'Circolare', 'denominazione' => 'Circolare n. 3', 'data' => '01/01/2025', 'link' => 'https://ente.example/atti/3'],
    S::mapAttoGenerale($atto)
);
foreach (S::TIPI_ATTO_GENERALE as $tipo) {
    check("atti: tipo ammesso '$tipo'", $tipo, S::mapAttoGenerale(['tipo_atto' => mb_strtolower($tipo, 'UTF-8')] + $atto)['tipoAtto']);
}
check('atti: i tipi ammessi sono i 10 dello schema ANAC', [
    'Direttiva', 'Atto di indirizzo', 'Circolare', 'Programma', 'Istruzione', 'Decreto', 'Determinazione', 'Nota', 'Provvedimento', 'Altro',
], S::TIPI_ATTO_GENERALE);
check('atti: tipo fuori vocabolario (Regolamento) rifiutato', true, throwsVocabolario(function () use ($atto) {
    S::mapAttoGenerale(['tipo_atto' => 'Regolamento'] + $atto);
}) !== false);
check('atti: tipo vuoto rifiutato', true, throwsVocabolario(function () use ($atto) {
    S::mapAttoGenerale(['tipo_atto' => ''] + $atto);
}) !== false);
check('atti: data stringa gg/mm/aaaa invariata', '05/03/2024', S::mapAttoGenerale(['data' => '05/03/2024'] + $atto)['data']);
check('atti: data con cifre singole portata a due cifre', '05/03/2024', S::mapAttoGenerale(['data' => '5/3/2024'] + $atto)['data']);
// Una data non valida non e' un errore dell'intero schema: InvalidDateException (la riga si esclude nel cron e si segnala).
foreach (['31/02/2024' => 'inesistente', '' => 'vuota', 'ieri' => 'formato', '2024-03-05' => 'formato', '20240305' => 'formato', (string)1735689600 => 'formato', '05/03/1999' => 'anno_minimo'] as $valore => $motivo) {
    check("atti: data '$valore' => $motivo", $motivo, throwsData(function () use ($atto, $valore) {
        S::mapAttoGenerale(['data' => $valore] + $atto);
    }));
    check("statuti: data '$valore' => $motivo", $motivo, throwsData(function () use ($valore) {
        S::mapStatuto(['tipo_atto' => 'legge regionale', 'numero' => '1', 'data' => $valore, 'link' => 'https://regione.example/lr']);
    }));
}
check('atti: denominazione vuota rifiutata', true, throwsVocabolario(function () use ($atto) {
    S::mapAttoGenerale(['denominazione' => ''] + $atto);
}) !== false);
check('atti: link non http rifiutato', true, throwsVocabolario(function () use ($atto) {
    S::mapAttoGenerale(['link' => 'javascript:alert(1)'] + $atto);
}) !== false);

// ------------------------------------------------------------------ statuti
$statuto = ['tipo_atto' => 'legge regionale', 'numero' => ' 10/2014 ', 'data' => '07/05/2014', 'link' => 'https://regione.example/lr10'];
check(
    'statuti: tipo normalizzato, numero ripulito',
    ['tipoAtto' => 'Legge regionale', 'numero' => '10/2014', 'data' => '07/05/2014', 'link' => 'https://regione.example/lr10'],
    S::mapStatuto($statuto)
);
check('statuti: i tipi ammessi sono i 3 dello schema ANAC', ['Statuto', 'Legge regionale', 'Atto organizzativo'], S::TIPI_STATUTO);
check('statuti: tipo fuori vocabolario rifiutato', true, throwsVocabolario(function () use ($statuto) {
    S::mapStatuto(['tipo_atto' => 'Regolamento'] + $statuto);
}) !== false);
check('statuti: numero vuoto rifiutato', true, throwsVocabolario(function () use ($statuto) {
    S::mapStatuto(['numero' => ''] + $statuto);
}) !== false);
check('statuti: numero assente rifiutato', true, throwsVocabolario(function () use ($statuto) {
    unset($statuto['numero']);
    S::mapStatuto($statuto);
}) !== false);

// ------------------------------------------------------------------ CSV
check('csv rif: sola intestazione', "RIFERIMENTO_NORMATIVO;LINK\n", S::toCsvRif([]));
check('csv atti: sola intestazione', "TIPO_ATTO;DENOMINAZIONE;DATA;LINK\n", S::toCsvAttiGen([]));
check('csv statuti: sola intestazione', "TIPO_ATTO;NUMERO;DATA;LINK\n", S::toCsvStatuti([]));
check(
    'csv rif: una riga',
    "RIFERIMENTO_NORMATIVO;LINK\nD.lgs. 267/2000;https://www.normattiva.it/x\n",
    S::toCsvRif([['riferimento' => 'D.lgs. 267/2000', 'link' => 'https://www.normattiva.it/x']])
);
check(
    'csv atti: il punto e virgola e le virgolette nel testo sono protetti',
    "TIPO_ATTO;DENOMINAZIONE;DATA;LINK\nCircolare;\"Circolare n. 3; \"\"accesso\"\"\";05/03/2024;https://a.it\n",
    S::toCsvAttiGen([['tipoAtto' => 'Circolare', 'denominazione' => 'Circolare n. 3; "accesso"', 'data' => '05/03/2024', 'link' => 'https://a.it']])
);
check(
    'csv statuti: una riga',
    "TIPO_ATTO;NUMERO;DATA;LINK\nStatuto;1/2020;01/01/2020;https://a.it\n",
    S::toCsvStatuti([['tipoAtto' => 'Statuto', 'numero' => '1/2020', 'data' => '01/01/2020', 'link' => 'https://a.it']])
);

// ------------------------------------------------------------------ lettura delle righe senza dataset
check('fetchRighe: attributo assente = nessuna riga, nessuna query', [], S::fetchRighe(null));

// ================================================================== blocchi da documenti con tag
$ts2020 = mktime(0, 0, 0, 3, 1, 2020);
$ts2024 = mktime(0, 0, 0, 6, 15, 2024);

// ------------------------------------------------------------------ codice di comportamento: il piu' recente
check('codice: nessun documento = null', null, D::selectCodice([]));
check(
    'codice: tra due documenti vale quello con la data di inizio validita piu recente',
    ['dataAdozione' => '15/06/2024', 'link' => 'https://a.it/nuovo.pdf'],
    D::selectCodice([
        ['start_time' => $ts2020, 'url' => 'https://a.it/vecchio.pdf'],
        ['start_time' => $ts2024, 'url' => 'https://a.it/nuovo.pdf'],
    ])
);
check(
    'codice: l\'ordine di arrivo non conta',
    'https://a.it/nuovo.pdf',
    D::selectCodice([
        ['start_time' => $ts2024, 'url' => 'https://a.it/nuovo.pdf'],
        ['start_time' => $ts2020, 'url' => 'https://a.it/vecchio.pdf'],
    ])['link']
);
check(
    'codice: a parita di data resta il primo (scelta stabile)',
    'https://a.it/primo.pdf',
    D::selectCodice([
        ['start_time' => $ts2024, 'url' => 'https://a.it/primo.pdf'],
        ['start_time' => $ts2024, 'url' => 'https://a.it/secondo.pdf'],
    ])['link']
);
check(
    'codice: un documento senza data o senza link non viene scelto',
    'https://a.it/valido.pdf',
    D::selectCodice([
        ['start_time' => 0, 'url' => 'https://a.it/senzadata.pdf'],
        ['start_time' => $ts2024, 'url' => ''],
        ['start_time' => $ts2020, 'url' => 'https://a.it/valido.pdf'],
    ])['link']
);
check('codice: solo documenti non validi = null', null, D::selectCodice([['start_time' => 0, 'url' => ''], ['start_time' => $ts2020, 'url' => null]]));

// ------------------------------------------------------------------ link del documento: file, altrimenti link esterno
check('link: vince il file allegato', 'https://a.it/file.pdf', D::resolveLink('https://a.it/file.pdf', 'https://esterno.example/x'));
check('link: senza file si usa il link esterno', 'https://esterno.example/x', D::resolveLink(null, ' https://esterno.example/x '));
check('link: file vuoto, si usa il link esterno', 'https://esterno.example/x', D::resolveLink('', 'https://esterno.example/x'));
check('link: ne file ne link = null', null, D::resolveLink(null, null));
check('link: link esterno non http = null', null, D::resolveLink(null, 'mailto:a@b.it'));
check('link: link esterno senza schema = null', null, D::resolveLink(null, 'www.esterno.example'));

// ------------------------------------------------------------------ documenti di programmazione: tipo atto
$doc = ['title' => ' Piano esecutivo 2025 ', 'start_time' => $ts2024, 'url' => 'https://a.it/peg.pdf'];
$tag = [
    'dup' => '59517f47edd46d3f84084dc075eea8a5',
    'peg' => '8a87e5de6838f569f6250665992717c9',
    'mandato' => 'af7a01fb672c502cfaf7c05eeea70a03',
    'piao' => '4c92d73d5bbab8969ea94a8c8f43375a',
    'obiettivo' => '5568b13ae63b2e5bd4c8a2f17d447cd4',
];
check('prog: i cinque tag di programmazione sono quelli decisi', array_values($tag), D::TAG_PROGRAMMAZIONE);
foreach (['dup', 'peg', 'mandato', 'piao'] as $nome) {
    check(
        "prog: tag $nome = Documento di programmazione",
        ['tipoAtto' => 'Documento di programmazione', 'denominazione' => 'Piano esecutivo 2025', 'data' => '15/06/2024', 'link' => 'https://a.it/peg.pdf'],
        D::mapProgrammazione([$tag[$nome]], $doc)
    );
}
check('prog: tag Obiettivo strategico = Obiettivo strategico', 'Obiettivo strategico', D::mapProgrammazione([$tag['obiettivo']], $doc)['tipoAtto']);
check(
    'prog: due tag (DUP + Obiettivo strategico) = una riga, vince Obiettivo strategico',
    'Obiettivo strategico',
    D::mapProgrammazione([$tag['dup'], $tag['obiettivo']], $doc)['tipoAtto']
);
check(
    'prog: due tag in ordine inverso, stesso risultato',
    'Obiettivo strategico',
    D::mapProgrammazione([$tag['obiettivo'], $tag['dup']], $doc)['tipoAtto']
);
check(
    'prog: un tag estraneo accanto a uno di programmazione non cambia il tipo',
    'Documento di programmazione',
    D::mapProgrammazione(['ffffffffffffffffffffffffffffffff', $tag['peg']], $doc)['tipoAtto']
);

// ------------------------------------------------------------------ CSV dei blocchi da documenti
check('csv cod: sola intestazione', "DATA_ADOZIONE;LINK\n", D::toCsvCod(null));
check('csv cod: una riga', "DATA_ADOZIONE;LINK\n15/06/2024;https://a.it/nuovo.pdf\n", D::toCsvCod(['dataAdozione' => '15/06/2024', 'link' => 'https://a.it/nuovo.pdf']));
check('csv prog: sola intestazione', "TIPO_ATTO;DENOMINAZIONE;DATA;LINK\n", D::toCsvProg([]));
check(
    'csv prog: una riga',
    "TIPO_ATTO;DENOMINAZIONE;DATA;LINK\nObiettivo strategico;Obiettivo 1;15/06/2024;https://a.it/o.pdf\n",
    D::toCsvProg([['tipoAtto' => 'Obiettivo strategico', 'denominazione' => 'Obiettivo 1', 'data' => '15/06/2024', 'link' => 'https://a.it/o.pdf']])
);
check('csv atti-val: sola intestazione', "LINK\n", D::toCsvAttiVal(null));
check('csv atti-val: una riga', "LINK\nhttps://ente.example/Amministrazione-Trasparente/Controlli/OIV\n", D::toCsvAttiVal('https://ente.example/Amministrazione-Trasparente/Controlli/OIV'));

// ------------------------------------------------------------------ INI: tag del codice
check('codice: remote_id di default (Codice di comportamento)', '2c19db3c687c55e7a5b08ae9499279d9', D::DEFAULT_CODICE_TAG_REMOTE_ID);
check('codice: remote_id del vecchio tag Disciplinare, alternativa da INI', 'f42fbbdc5916c4d7c3e58979e524bf77', D::LEGACY_DISCIPLINARE_TAG_REMOTE_ID);

// ================================================================== JSON art.12-pa (struttura; la validazione contro lo schema reale e' in test_art12_pa_json_schema.php)
$amm = ['codiceFiscaleEnte' => '00000000000', 'denominazione' => 'Ente di prova'];
$rif1 = ['riferimento' => 'D.lgs. 267/2000', 'link' => 'https://www.normattiva.it/x'];
$atto1 = ['tipoAtto' => 'Circolare', 'denominazione' => 'Circolare n. 3', 'data' => '05/03/2024', 'link' => 'https://a.it/3'];
$stat1 = ['tipoAtto' => 'Statuto', 'numero' => '1/2020', 'data' => '01/01/2020', 'link' => 'https://a.it/s'];
$prog1 = ['tipoAtto' => 'Obiettivo strategico', 'denominazione' => 'Obiettivo 1', 'data' => '15/06/2024', 'link' => 'https://a.it/o.pdf'];
$cod1 = ['dataAdozione' => '15/06/2024', 'link' => 'https://a.it/c.pdf'];

$vuoto = json_decode(S::toJsonPa('01/01/2025', '02/01/2025', [], $amm));
check('json: nessun blocco = oggetto vuoto, non array', true, $vuoto->attiPubblicheAmministrazioni instanceof stdClass && count((array)$vuoto->attiPubblicheAmministrazioni) === 0);
check('json: nessun blocco, il testo contiene {} e non []', true, strpos(S::toJsonPa('01/01/2025', '02/01/2025', [], $amm), '"attiPubblicheAmministrazioni": {}') !== false);
check('json: $schema e intestazione', [\OpenPABootstrapItalia\Anac\AnacSchema::url('art.12'), 'Ente di prova', '01/01/2025', '02/01/2025'], [$vuoto->{'$schema'}, $vuoto->intestazione->amministrazione->denominazione, $vuoto->intestazione->dataPrimaPubblicazione, $vuoto->intestazione->dataUltimaModifica]);

$parziale = json_decode(S::toJsonPa('01/01/2025', '02/01/2025', [
    'riferimentiNormativi' => [$rif1],
    'attiGenerali' => [],
    'codiceDisciplinare' => null,
    'documentiProgrammazione' => [],
    'attiOrganismiIndipendentiDiValutazione' => '',
    'statuti' => [],
], $amm), true);
check('json: i blocchi vuoti o null non compaiono, resta solo quello pieno', ['riferimentiNormativi' => [$rif1]], $parziale['attiPubblicheAmministrazioni']);

$pieno = json_decode(S::toJsonPa('01/01/2025', '02/01/2025', [
    'statuti' => [$stat1],
    'attiOrganismiIndipendentiDiValutazione' => 'https://ente.example/oiv',
    'documentiProgrammazione' => [$prog1],
    'codiceDisciplinare' => $cod1,
    'attiGenerali' => [$atto1],
    'riferimentiNormativi' => [$rif1],
    'scadenzario' => [['x' => 1]],
    'chiaveSconosciuta' => 'x',
], $amm), true);
check(
    'json: tutti i blocchi, nell\'ordine dello schema; scadenzario e chiavi sconosciute escluse',
    ['riferimentiNormativi', 'attiGenerali', 'codiceDisciplinare', 'documentiProgrammazione', 'attiOrganismiIndipendentiDiValutazione', 'statuti'],
    array_keys($pieno['attiPubblicheAmministrazioni'])
);
check('json: il codice e\' un oggetto, non un array di oggetti', $cod1, $pieno['attiPubblicheAmministrazioni']['codiceDisciplinare']);
check('json: gli atti OIV sono la stringa URL', 'https://ente.example/oiv', $pieno['attiPubblicheAmministrazioni']['attiOrganismiIndipendentiDiValutazione']);
check('json: caratteri accentati e barre non vengono scritti con escape', true, strpos(S::toJsonPa('01/01/2025', '02/01/2025', ['attiGenerali' => [['denominazione' => 'Attività'] + $atto1]], $amm), 'Attività') !== false);
check('json: l\'identificativo dello schema e\' art.12-pa', 'art.12-pa', S::SCHEMA_IDENTIFIER_JSON);

// ------------------------------------------------------------------ art.12-as: ambito soggettivo (file costante)
check('as: intestazione e riga costante', "AMBITO_SOGGETTIVO\nPubbliche amministrazioni\n", S::toCsvAmbitoSoggettivo());
check('as: identificativo', 'art.12-as', S::SCHEMA_IDENTIFIER_CSV_AS);
check('dataset: remote_id dei tre dataset', ['riferimenti_normativi', 'atti_amministrativi_generali', 'statuti_leggi_regionali'], [S::DATASET_RIFERIMENTI, S::DATASET_ATTI_GENERALI, S::DATASET_STATUTI]);

// ------------------------------------------------------------------ riga della tabella live (stesse colonne di art.31: tipo, data, documento)
$docT = ['title' => ' Codice 2025 ', 'start_time' => $ts2024, 'url' => 'https://a.it/f.pdf', 'page_url' => '/Documenti/Codice-2025'];
check(
    'tabella: riga con tipo, data gg/mm/aaaa, titolo ripulito e pagina del documento',
    ['tipo' => 'Code of conduct', 'data' => '15/06/2024', 'documento' => 'Codice 2025', 'url' => '/Documenti/Codice-2025'],
    D::toTableRow('Code of conduct', $docT)
);
check('tabella: senza pagina il url e\' null', null, D::toTableRow('X', ['page_url' => null] + $docT)['url']);
check('tabella: tipo di programmazione, documento generico', 'Documento di programmazione', D::tableTypeSource(D::mapProgrammazione([$tag['peg']], $doc)['tipoAtto']) === 'Planning document' ? 'Documento di programmazione' : 'KO');
check('tabella: tipo obiettivo strategico', 'Strategic objective', D::tableTypeSource('Obiettivo strategico'));
check('tabella: tipo documento di programmazione', 'Planning document', D::tableTypeSource('Documento di programmazione'));

echo "\n$passed controlli ok, $failed falliti\n";
exit($failed === 0 ? 0 : 1);
