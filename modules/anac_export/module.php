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

// Richiesto da eZUser::hasAccessToView(): 'file' deve comparire tra le chiavi
// di $FunctionList, altrimenti l'espressione 'functions' della view non viene
// mai sostituita con true/false e l'accesso e' sempre negato (vedi
// ezuser.php:hasAccessToView, ramo "mistake in the functions array data").
$FunctionList = array();
$FunctionList['file'] = array();
