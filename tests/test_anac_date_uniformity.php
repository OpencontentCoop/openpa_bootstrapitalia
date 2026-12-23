<?php
/**
 * Stesse regole per date e anni in tutti gli schemi ANAC: la stessa tabella di valori deve dare lo stesso esito
 * (riga pubblicata o esclusa e segnalata) in ogni serializer. Logica pura, nessun kernel eZ.
 *
 * Run (container):
 *   docker exec sito-comunale-dev-app-1 sh -c \
 *     'OUT=$(php /var/www/html/extension/openpa_bootstrapitalia/tests/test_anac_date_uniformity.php 2>&1); echo "$OUT"'
 */

require_once __DIR__ . '/anac_ini_stub.php';
require_once __DIR__ . '/../classes/anac/AnacSchema.php';
foreach (['CsvLineBuilder', 'InvalidDateException', 'DateRules', 'ExcludedRows', 'InvalidVocabolarioException', 'InvalidImportoException',
    'InvalidTelefonoException', 'InvalidAnacSchemaException', 'ImportoNormalizer', 'TelefonoNormalizer', 'JsonSchemaValidator', 'EmptyExportException'] as $c) {
    require_once __DIR__ . "/../classes/anac/$c.php";
}
foreach (['Art12', 'Art12AttiGenerali', 'Art20', 'Art2627', 'Art29', 'Art31', 'Art32', 'Art39', 'Art42', 'Art4Bis'] as $c) {
    require_once __DIR__ . "/../classes/anac/Serializer/{$c}Serializer.php";
}
eval('namespace OpenPABootstrapItalia\\Anac; class IntestazioneProvider { public static function getAmministrazione() { return ["codiceFiscale" => "00000000000", "denominazione" => "Test"]; } }');

use OpenPABootstrapItalia\Anac\Serializer as S;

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

function csvRows($csv)
{
    return max(0, count(array_filter(explode("\n", $csv), function ($l) { return trim($l) !== ''; })) - 1);
}

// ---------------------------------------------------------------- DATE (g/m/aaaa e gg/mm/aaaa, esistente, dal 2000)
// valore => true se la riga si pubblica
$date = [
    '01/07/2024' => true,
    '1/7/2024' => true,
    '29/02/2024' => true,
    '31/02/2025' => false,
    '29/02/2100' => false,
    '31/12/1999' => false,
    '2024-07-01' => false,
    '2024-07-01 10:00' => false,
    '20250610' => false,
    '1719828000' => false,
    '1/7/24' => false,
    'boh' => false,
    '' => false,
];

// Per ogni schema: callable(valore) => [righe pubblicate (0|1), messaggio banner|null]
$schemiDate = [];

$schemiDate['art.12 scadenzario'] = function ($v) {
    $s = new class([['destinatario' => 'Cittadino', 'data_efficacia' => $v, 'denominazione' => 'Obbligo X', 'descrizione' => 'd', 'riferimento' => 'r', 'link' => 'https://a.it/x']]) extends S\Art12Serializer {
        private $r;
        public function __construct($r) { $this->r = $r; }
        public function fetchRigheGrezze() { return $this->r; }
    };

    return [csvRows($s->toCsvScadenz()), $s->messaggioRigheEscluse()];
};

$schemiDate['art.12 atti generali'] = function ($v) {
    try {
        S\Art12AttiGeneraliSerializer::mapAttoGenerale(['tipo_atto' => 'Circolare', 'denominazione' => 'Circ', 'data' => $v, 'link' => 'https://a.it/x']);

        return [1, null];
    } catch (\OpenPABootstrapItalia\Anac\InvalidDateException $e) {
        return [0, $e->getMessage()];
    }
};

$schemiDate['art.31 corte dei conti'] = function ($v) {
    $s = new class([['data_di_pubblicazione' => $v, 'oggetto' => 'Organizzazione', 'documento' => 'https://a.it/d.pdf']]) extends S\Art31Serializer {
        private $r;
        public function __construct($r) { $this->r = $r; }
        public function fetchRilieviGrezzi() { return $this->r; }
    };

    return [csvRows($s->toCsvCc()), $s->messaggioRigheEscluse()];
};

$schemiDate['art.32 class action'] = function ($v) {
    $s = new class([['oggetto' => 'R', 'numero' => 'N. 1', 'data_sentenza' => $v, 'url_sentenza' => 'https://a.it/s.pdf', 'misure' => '']]) extends S\Art32Serializer {
        private $r;
        public function __construct($r) { $this->r = $r; }
        public function fetchRigheClassAction() { return $this->r; }
        public function fetchRigheCosti() { return []; }
        public function fetchRigheServiziInRete() { return []; }
    };

    return [csvRows($s->toCsvClassAction()), $s->messaggioRigheEscluse('class_action')];
};

$schemiDate['art.39 atti di governo'] = function ($v) {
    list($atto, $err) = S\Art39Serializer::mapAtto(['tipo_atto' => 'Delibera', 'oggetto' => 'PGT', 'data_approvazione' => $v, 'documento' => 'https://a.it/d.pdf']);

    return [$atto !== null ? 1 : 0, $err];
};

$schemiDate['art.42 provvedimenti'] = function ($v) {
    $riga = ['data_adozione' => $v, 'normativa' => 'N', 'soggetto_proponente' => 'S', 'soggetto_che_adotta' => '', 'tipologia' => 'Ordinanza', 'oggetto' => 'O',
        'numero' => '1', 'norme_derogate' => '', 'motivi_deroga' => '', 'provvedimento' => 'https://a.it/p.pdf', 'termine_iniziale' => '01/09/2024',
        'termine_finale' => '01/01/2026', 'proroga_termine' => '', 'costi_previsti' => '234,50', 'costi_sostenuti' => ''];
    $s = new class([$riga]) extends S\Art42Serializer {
        private $r;
        public function __construct($r) { $this->r = $r; }
        public function fetchRighe() { return $this->r; }
    };

    return [csvRows($s->toCsv()), $s->messaggioRigheEscluse()];
};

foreach ($schemiDate as $nome => $prova) {
    foreach ($date as $valore => $pubblicata) {
        list($righe, $messaggio) = $prova((string)$valore);
        check("$nome: data '$valore' " . ($pubblicata ? 'pubblicata' : 'esclusa'), $pubblicata ? 1 : 0, $righe);
        if ($pubblicata) {
            check("$nome: data '$valore' nessun avviso", null, $messaggio);
        } else {
            check("$nome: data '$valore' segnalata al redattore", true, $messaggio !== null && $messaggio !== '');
        }
    }
}

// ---------------------------------------------------------------- ANNI (4 cifre, da 2000)
$anni = [
    '2025' => true,
    ' 2025 ' => true,
    '2000' => true,
    '1999' => false,
    '0' => false,
    '-3' => false,
    '20255' => false,
    'abc' => false,
    '2025.0' => false,
    '202' => false,
    '' => false,
];

$schemiAnno = [];

$schemiAnno['art.4-bis pagamenti'] = function ($v) {
    $s = new class([['anno' => $v, 'trimestre' => '1', 'categoria_di_spesa' => 'Uscite correnti', 'tipologia_di_spesa' => 'Altre spese correnti', 'importo' => '10,00', 'beneficiario' => 'Persona fisica']], ['codiceFiscale' => '00000000000', 'denominazione' => 'T']) extends S\Art4BisSerializer {
        private $r;
        public function __construct($r, $a) { $this->r = $r; }
        public function fetchRows() { return $this->r; }
    };

    return [csvRows($s->toCsv()), $s->messaggioRigheEscluse()];
};

$schemiAnno['art.20 ammontare premi'] = function ($v) {
    $s = new class([['anno' => $v, 'premi_stanziati' => '1,00', 'premi_erogati' => '1,00']]) extends S\Art20Serializer {
        private $r;
        public function __construct($r) { $this->r = $r; }
        public function fetchRigheAmmontarePremi() { return $this->r; }
        public function fetchRigheDatiPremi() { return []; }
    };

    return [csvRows($s->toCsvPremi()), $s->messaggioRigheEscluse('premi')];
};

$schemiAnno['art.20 dati relativi ai premi'] = function ($v) {
    $s = new class([['tipologia_personale' => 'Dirigenziale', 'anno' => $v, 'criteri' => 'c', 'premio_stanziato' => '1,00', 'premio_erogato' => '1,00', 'premio_mediamente_percepito' => '1,00', 'grado_di_differenziazione' => '1']]) extends S\Art20Serializer {
        private $r;
        public function __construct($r) { $this->r = $r; }
        public function fetchRigheAmmontarePremi() { return []; }
        public function fetchRigheDatiPremi() { return $this->r; }
    };

    return [csvRows($s->toCsvDirig()), $s->messaggioRigheEscluse('dati')];
};

$riga29 = function ($v, $urlCampo) {
    $r = ['anno' => $v, $urlCampo => 'https://a.it/b.pdf'];
    foreach (['entrate_correnti', 'uscite_correnti', 'differenza_c_d', 'entrate_totali', 'uscite_totali', 'differenza_f_g', 'liq_crediti', 'liq_debiti',
        'differenza_i_j', 'cassa_crediti', 'cassa_debiti', 'differenza_l_m', 'valore_produzione', 'costi_produzione', 'differenza_o_p', 'differenza_p_q',
        'comp_positivi_reddito', 'comp_negativi_reddito', 'differenza_r_s', 'totale_attivo', 'totale_passivo', 'patrimonio_netto_u_v',
        'contributi_pubblici', 'contributi_totali', 'perc_contribuzione_pubblica', 'url_piano_indicatori'] as $c) {
        $r[$c] = '1';
    }

    return $r;
};
$schemiAnno['art.29 bilancio preventivo'] = function ($v) use ($riga29) {
    $s = new class([$riga29($v, 'url_preventivo')]) extends S\Art29Serializer {
        private $r;
        public function __construct($r) { $this->r = $r; }
        public function fetchRighePreventivo() { return $this->r; }
    };

    return [csvRows($s->toCsvPreventivo()), $s->messaggioRigheEscluse('preventivo')];
};
$schemiAnno['art.29 bilancio consuntivo'] = function ($v) use ($riga29) {
    $s = new class([$riga29($v, 'url_bilancio')]) extends S\Art29Serializer {
        private $r;
        public function __construct($r) { $this->r = $r; }
        public function fetchRigheConsuntivo() { return $this->r; }
    };

    return [csvRows($s->toCsvConsuntivo()), $s->messaggioRigheEscluse('consuntivo')];
};

$schemiAnno['art.32 costi contabilizzati'] = function ($v) {
    $s = new class([['anno' => $v, 'servizio' => 'Musei', 'costi' => '1,00']]) extends S\Art32Serializer {
        private $r;
        public function __construct($r) { $this->r = $r; }
        public function fetchRigheCosti() { return $this->r; }
        public function fetchRigheServiziInRete() { return []; }
        public function fetchRigheClassAction() { return []; }
    };

    return [csvRows($s->toCsvCosti()), $s->messaggioRigheEscluse('costi')];
};

$schemiAnno['art.32 servizi in rete'] = function ($v) {
    $s = new class([['anno' => $v, 'oggetto' => 'Indagine']]) extends S\Art32Serializer {
        private $r;
        public function __construct($r) { $this->r = $r; }
        public function fetchRigheCosti() { return []; }
        public function fetchRigheServiziInRete() { return $this->r; }
        public function fetchRigheClassAction() { return []; }
    };

    return [csvRows($s->toCsvServiziInRete()), $s->messaggioRigheEscluse('servizi_in_rete')];
};

foreach ($schemiAnno as $nome => $prova) {
    foreach ($anni as $valore => $pubblicata) {
        list($righe, $messaggio) = $prova((string)$valore);
        check("$nome: anno '$valore' " . ($pubblicata ? 'pubblicato' : 'escluso'), $pubblicata ? 1 : 0, $righe);
        if ($pubblicata) {
            check("$nome: anno '$valore' nessun avviso", null, $messaggio);
        } else {
            check("$nome: anno '$valore' segnalato al redattore", true, $messaggio !== null && $messaggio !== '');
        }
    }
}

// art.26-27: l'anno e' FACOLTATIVO (vuoto = ammesso, cella vuota), solo un anno scritto male si esclude
$atto = function ($anno) {
    return ['numero' => 'A', 'anno' => $anno, 'beneficiario' => 'x', 'importo' => '10', 'identificativo_norma' => 'n', 'nominativo_resp_proc' => 'n',
        'qualifica_resp_proc' => 'q', 'ufficio_resp_proc' => 'u', 'telefono_resp_proc' => '06 12345678', 'modalita_individuazione' => 'm', 'peo' => 'a@ente.it',
        'numero_atto_revoca' => '', 'anno_atto_revoca' => '', 'motivazione_revoca' => ''];
};
$anniAtti = $anni;
$anniAtti[''] = false; // lo schema ANAC richiede l'anno
foreach ($anniAtti as $valore => $pubblicata) {
    $s = new class([$atto((string)$valore)]) extends S\Art2627Serializer {
        private $r;
        public function __construct($r) { $this->r = $r; }
        public function fetchRigheCriteri() { return []; }
        public function fetchRigheAtti() { return $this->r; }
    };
    check("art.26-27 atti: anno '$valore' " . ($pubblicata ? 'pubblicato' : 'escluso'), $pubblicata ? 1 : 0, csvRows($s->toCsvAttiConcessione()));
    $msg = $s->messaggioRigheEscluse('atti');
    check("art.26-27 atti: anno '$valore' avviso", $pubblicata, $msg === null);
}

echo "\n{$PASSED} controlli ok, {$FAILED} falliti\n";
exit($FAILED > 0 ? 1 : 0);
