<?php
$Module = array('name' => 'ANAC Export');

$ViewList = array();
$ViewList['file'] = array(
    'functions' => array('file'),
    'script' => 'file.php',
    'params' => array('SchemaIdentifier', 'Filename'),
);

// Pagine di righe per le tabelle live con paginazione lato server (art.23).
// Stessa funzione di permesso di 'file': dati di trasparenza pubblici, gia'
// concessi all'utente Anonymous.
$ViewList['live_rows'] = array(
    'functions' => array('file'),
    'script' => 'live_rows.php',
    'params' => array(),
);

// Elenco degli errori di export di tutti gli schemi (bottone nella toolbar dei
// redattori). Passa dalla stessa funzione di permesso di 'file' solo per
// superare il controllo del modulo: il vero controllo e' in errors.php, che
// risponde 403 a chi non ha il ruolo Editor Trasparenza o Editor Struttura
// Amministrazione trasparente (ExportErrorsOverview::canView()).
$ViewList['errors'] = array(
    'functions' => array('file'),
    'script' => 'errors.php',
    'params' => array(),
);

// Richiesto da eZUser::hasAccessToView(): 'file' deve comparire tra le chiavi
// di $FunctionList, altrimenti l'espressione 'functions' della view non viene
// mai sostituita con true/false e l'accesso e' sempre negato (vedi
// ezuser.php:hasAccessToView, ramo "mistake in the functions array data").
$FunctionList = array();
$FunctionList['file'] = array();
