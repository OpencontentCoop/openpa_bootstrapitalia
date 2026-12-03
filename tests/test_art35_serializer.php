<?php
/**
 * Art35Serializer, parte pura (modello -> CSV/JSON, orari, validazione): nessun contenuto letto.
 * Verifica anche il JSON contro lo schema ANAC reale (classes/anac/schema/art.35-v1.0.schema.json)
 * e le intestazioni dei quattro CSV contro i file di esempio ufficiali.
 *
 * Run:
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_art35_serializer.php 2>&1); echo "$OUT"'
 */
$ezRoot = '/var/www/html';
chdir($ezRoot);
require_once $ezRoot . '/autoload.php';
$script = eZScript::instance(['use-session' => false, 'use-modules' => true, 'use-extensions' => true]);
$script->startup();
$script->initialize();

use OpenPABootstrapItalia\Anac\Serializer\Art35Serializer;
use OpenPABootstrapItalia\Anac\InvalidAnacSchemaException;

$PASSED = 0; $FAILED = 0;
function check($label, $expected, $actual)
{
    global $PASSED, $FAILED;
    if ($expected === $actual) { echo "\033[32m[PASS]\033[0m $label\n"; $PASSED++; return; }
    echo "\033[31m[FAIL]\033[0m $label\n  atteso:   " . var_export($expected, true) . "\n  ottenuto: " . var_export($actual, true) . "\n"; $FAILED++;
}
function throwsMessage(callable $fn)
{
    try { $fn(); } catch (InvalidAnacSchemaException $e) { return $e->getMessage(); }
    return null;
}

$contatti = ['recapitoTelefonico' => '0612341234', 'postaElettronicaOrdinaria' => 'ufficio@example.it', 'postaElettronicaCertificata' => 'ufficio@pec.example.it'];
$ufficio = function ($id, $nome, $resp = 'Mario Rossi') use ($contatti) {
    return ['id' => $id, 'denominazione' => $nome, 'nominativoResponsabile' => $resp, 'contatti' => $contatti];
};
$base = function () use ($ufficio, $contatti) {
    return [
        'id' => 1, 'tipologia' => 'Acquisto beni e servizi', 'denominazione' => 'Acquisizione tramite procedura aperta',
        'descrizione' => 'Acquisizione di beni', 'riferimentiNormativi' => 'D.lgs. 36/2023', 'unitaOrganizzativa' => 'Risorse umane',
        'ufficioResponsabile' => $ufficio(10, 'Gare e logistica'), 'ufficioCompetente' => null, 'infoInoltroIstanze' => null,
        'accessoInformazioni' => 'PEC', 'conclusioneProcedimento' => '90 giorni', 'dichiarazioneSostitutiva' => 'NO', 'silenzioAssenso' => 'NO',
        'strumentiDiTutela' => 'Ricorso al TAR', 'servizioOnline' => ['urlServizio' => 'https://www.example.it/servizi/gare'],
        'pagamentiInformatici' => 'https://www.example.it/pagamenti', 'potereSostitutivo' => null,
    ];
};
$full = function () use ($base, $ufficio, $contatti) {
    $p = $base();
    $p['id'] = 2; $p['denominazione'] = 'Iscrizione all\'albo; con punto e virgola';
    $p['ufficioCompetente'] = $ufficio(11, 'Segreteria generale', 'Anna Bianchi');
    $p['infoInoltroIstanze'] = ['id' => 12, 'denominazione' => 'Ufficio istanze', 'indirizzo' => 'Via Roma 1', 'modulistica' => 'https://www.example.it/modulistica', 'contatti' => $contatti,
        'orariApertura' => [['giorni' => 'Lunedi', 'oraInizio' => '09:00', 'oraFine' => '12:00'], ['giorni' => 'Mercoledi', 'oraInizio' => '15:00', 'oraFine' => '17:00']]];
    $p['servizioOnline'] = ['tempiAttivazione' => 'Entro il 2027'];
    $p['dichiarazioneSostitutiva'] = 'SI'; $p['silenzioAssenso'] = 'SI';
    $p['potereSostitutivo'] = ['id' => 30, 'titolare' => 'Luca Verdi', 'ufficio' => 'Segretario generale', 'qualifica' => 'Responsabile', 'contatti' => $contatti, 'attivazione' => 'PEC'];
    return $p;
};
$s = new Art35Serializer();

// --- orari
check('orari: una fascia', [['giorni' => 'Lunedi', 'oraInizio' => '09:00', 'oraFine' => '12:00']], Art35Serializer::parseOrari([['9:00-12:00', '', '', '', '', '', '']]));
check('orari: due fasce nella stessa cella e separatori vari', 2, count(Art35Serializer::parseOrari([['9.00 - 12.00 / 15:00-17:30', '', '', '', '', '', '']])));
check('orari: giorni e righe', ['Martedi', 'Sabato', 'Sabato'], array_column(Art35Serializer::parseOrari([['', '8:30-13:00', '', '', '', '9:00-12:00', ''], ['', '', '', '', '', '15:00-18:00', '']]), 'giorni'));
check('orari: "chiuso" e "-" sono giorni senza fascia', [], Art35Serializer::parseOrari([['chiuso', '-', 'Chiusa', '/', '', '', '']]));
check('orari: matrice vuota', [], Art35Serializer::parseOrari([]));
foreach (['su appuntamento' => 'su appuntamento', 'orario senza fine' => '9:00', 'fine prima dell\'inizio' => '12:00-9:00', 'ora impossibile' => '25:00-26:00', 'testo extra' => '9:00-12:00 salvo festivi'] as $label => $cell) {
    check("orari: errore se $label", true, throwsMessage(function () use ($cell) { Art35Serializer::parseOrari([[$cell, '', '', '', '', '', '']]); }) !== null);
}
check('orari: il messaggio dice giorno e valore', true, strpos((string)throwsMessage(function () { Art35Serializer::parseOrari([['', '', 'boh', '', '', '', '']]); }), "Mercoledi: 'boh'") !== false);

// --- SI/NO
check('si/no: Sì', 'SI', Art35Serializer::normalizzaSiNo('Sì'));
check('si/no: si', 'SI', Art35Serializer::normalizzaSiNo(' si '));
check('si/no: No', 'NO', Art35Serializer::normalizzaSiNo('No'));
check('si/no: altro', '', Art35Serializer::normalizzaSiNo('forse'));

// --- validazione
check('validazione: procedimento completo ok', null, throwsMessage(function () use ($full) { Art35Serializer::validateProcedimento($full()); }));
check('validazione: procedimento minimo ok', null, throwsMessage(function () use ($base) { Art35Serializer::validateProcedimento($base()); }));
$cases = [
    'campo obbligatorio vuoto' => [function ($p) { $p['strumentiDiTutela'] = ''; return $p; }, "'Strumenti di tutela'"],
    'si/no non scelto' => [function ($p) { $p['silenzioAssenso'] = ''; return $p; }, "'Silenzio assenso'"],
    'pagamenti non e un indirizzo' => [function ($p) { $p['pagamentiInformatici'] = 'domani'; return $p; }, 'http://'],
    'ufficio responsabile mancante' => [function ($p) { $p['ufficioResponsabile'] = null; return $p; }, "'Ufficio responsabile'"],
    'responsabile senza telefono' => [function ($p) { unset($p['ufficioResponsabile']['contatti']['recapitoTelefonico']); return $p; }, 'recapiti non completi'],
    'responsabile senza nessuna posta' => [function ($p) { unset($p['ufficioResponsabile']['contatti']['postaElettronicaOrdinaria'], $p['ufficioResponsabile']['contatti']['postaElettronicaCertificata']); return $p; }, 'recapiti non completi'],
    'competente senza nominativo' => [function ($p) use ($full) { $p['ufficioCompetente'] = ['id' => 5, 'denominazione' => 'X', 'nominativoResponsabile' => '', 'contatti' => $p['ufficioResponsabile']['contatti']]; return $p; }, 'nominativo'],
    'ne servizio ne tempi' => [function ($p) { $p['servizioOnline'] = null; return $p; }, 'Tempi di attivazione'],
    'istanze senza indirizzo' => [function ($p) use ($full) { $f = $full(); $f['infoInoltroIstanze']['indirizzo'] = ''; return $f; }, 'indirizzo'],
    'istanze senza orari' => [function ($p) use ($full) { $f = $full(); $f['infoInoltroIstanze']['orariApertura'] = []; return $f; }, 'orari di apertura'],
    'sostitutivo senza qualifica' => [function ($p) use ($full) { $f = $full(); $f['potereSostitutivo']['qualifica'] = ''; return $f; }, 'qualifica'],
    'sostitutivo senza recapiti' => [function ($p) use ($full) { $f = $full(); $f['potereSostitutivo']['contatti'] = []; return $f; }, 'recapiti'],
];
foreach ($cases as $label => [$mutate, $needle]) {
    $msg = throwsMessage(function () use ($mutate, $base) { Art35Serializer::validateProcedimento($mutate($base())); });
    check("validazione: errore se $label", true, $msg !== null && strpos($msg, $needle) !== false);
    check("validazione: il messaggio dice il procedimento ($label)", true, $msg !== null && strpos($msg, "Procedimento 'Acquisizione tramite procedura aperta'") !== false || strpos((string)$msg, "Procedimento 'Iscrizione") !== false);
}

// --- CSV: intestazioni come negli esempi ANAC
$procs = [$base(), $full()];
$lines = function ($csv) { return explode("\n", rtrim($csv, "\n")); };
check('csv proc: intestazione ANAC', 'TIPOLOGIA;DENOMINAZIONE;DESCRIZIONE;RIFERIMENTI;UNITA_RESP_ISTRUTTORIA;UFFICIO_RESPONSABILE;UFFICIO_COMPETENTE;UFFICIO_ISTANZA_DI_PARTE;MOD_INFORMAZIONI;TERMINI_RILEVANTI;DICH_SOSTITUTIVA;SILENZIO_ASSENSO;STRUMENTI_DI_TUTELA;SERVIZIO_ONLINE;MOD_PAGAMENTO;UFFICIO_POTERE_SOSTITUTIVO', $lines($s->toCsvProc($procs))[0]);
check('csv proc: una riga per procedimento', 3, count($lines($s->toCsvProc($procs))));
check('csv proc: il punto e virgola nel valore e\' tra virgolette', true, strpos($s->toCsvProc($procs), '"Iscrizione all\'albo; con punto e virgola"') !== false);
check('csv proc: servizio online come indirizzo, o tempi', [true, true], [strpos($s->toCsvProc([$base()]), 'https://www.example.it/servizi/gare') !== false, strpos($s->toCsvProc([$full()]), 'Entro il 2027') !== false]);
check('csv proc: procedimento d\'ufficio ha le colonne ufficio competente/istanze vuote', true, strpos($lines($s->toCsvProc([$base()]))[1], ';Gare e logistica;;;PEC;') !== false);
check('csv uff: intestazione ANAC', 'DENOMINAZIONE;RESPONSABILE;TELEFONO;POSTA_ORDINARIA;POSTA_CERTIFICATA', $lines($s->toCsvUff($procs))[0]);
$twice = [$base(), $base(), $full()];
// base e full condividono l'ufficio responsabile (id 10): gli uffici distinti sono 10 e 11
check('csv uff: un ufficio una volta sola (responsabili + competenti)', 2, count($lines($s->toCsvUff($twice))) - 1);
check('csv uff-istanze: intestazione ANAC', 'DENOMINAZIONE;INDIRIZZO;ATTI_MODULISTICA;TELEFONO;POSTA_ORDINARIA;POSTA_CERTIFICATA;APERTURA_UFF_GG;APERTURA_UFF_DA;APERTURA_UFF_A', $lines($s->toCsvUffIstanze($procs))[0]);
check('csv uff-istanze: una riga per fascia, solo su istanza di parte', 2, count($lines($s->toCsvUffIstanze($procs))) - 1);
check('csv uff-istanze: nessun procedimento su istanza = solo intestazione', 1, count($lines($s->toCsvUffIstanze([$base()]))));
check('csv uff-sost: intestazione ANAC', 'TITOLARE;DENOMINAZIONE;QUALIFICA;TELEFONO;POSTA_ORDINARIA;POSTA_CERTIFICATA;ATTIVAZIONE', $lines($s->toCsvUffSost($procs))[0]);
check('csv uff-sost: un titolare distinto una volta', 2, count($lines($s->toCsvUffSost([$full(), $full()]))));

// --- JSON contro lo schema reale
$amministrazione = ['codiceFiscale' => '12345678901', 'denominazione' => 'Ente di prova'];
$json = $s->toJson('22/05/2026', '03/12/2026', $procs, $amministrazione);
$data = json_decode($json, true);
check('json: conforme allo schema ANAC (nessuna eccezione) e 2 procedimenti', 2, count($data['procedimenti']));
check('json: parti facoltative omesse sul procedimento minimo', [false, false, false, false], [isset($data['procedimenti'][0]['ufficioCompetente']), isset($data['procedimenti'][0]['infoInoltroIstanze']), isset($data['procedimenti'][0]['potereSostitutivo']), isset($data['procedimenti'][0]['ufficioResponsabile']['contatti']['denominazione'])]);
check('json: procedimento completo ha competente, istanze, sostitutivo', [true, true, true], [isset($data['procedimenti'][1]['ufficioCompetente']), isset($data['procedimenti'][1]['infoInoltroIstanze']), isset($data['procedimenti'][1]['potereSostitutivo'])]);
check('json: tempi di attivazione al posto del link', ['tempiAttivazione' => 'Entro il 2027'], $data['procedimenti'][1]['servizioOnline']);
check('json: nessuna chiave interna (id, denominazione nei contatti)', false, strpos($json, '"id"') !== false);
$bad = $base(); $bad['ufficioResponsabile']['contatti']['recapitoTelefonico'] = 'non un telefono';
check('json: telefono fuori formato -> eccezione dello schema', true, throwsMessage(function () use ($s, $bad, $amministrazione) { $s->toJson('22/05/2026', '03/12/2026', [$bad], $amministrazione); }) !== null);

echo "\n$PASSED passed, $FAILED failed\n";
$script->shutdown($FAILED > 0 ? 1 : 0);
