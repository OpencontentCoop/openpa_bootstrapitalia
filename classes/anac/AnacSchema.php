<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Registro degli schemi JSON ANAC: identificativo di export (es. "art.26-27-atti") -> schema ("art.26-27") ->
 * URL (openpa.ini [Trasparenza] AnacSchemaUrl[], scritto nel campo "$schema" dei file) -> file locale in
 * classes/anac/schema/ (basename dell'URL), contro cui si valida.
 *
 * Nuova versione di uno schema: aggiungere il file in classes/anac/schema/ e cambiare l'URL in ini.
 */
class AnacSchema
{
    public static function keyForIdentifier($identifier)
    {
        if (!preg_match('/^(art\.(?:4-bis|12|13|20|23|26-27|31|32|35|36|39|42))(?:-|$)/', $identifier, $matches)) {
            throw new InvalidAnacSchemaException("Nessuno schema JSON ANAC previsto per l'export '{$identifier}'");
        }

        return $matches[1];
    }

    public static function url($key)
    {
        $urls = (array)\OpenPAINI::variable('Trasparenza', 'AnacSchemaUrl', []);
        if (empty($urls[$key])) {
            throw new InvalidAnacSchemaException("URL dello schema '{$key}' non configurato ([Trasparenza] AnacSchemaUrl[{$key}])");
        }

        return trim($urls[$key]);
    }

    public static function file($key)
    {
        return basename(self::url($key));
    }

    /**
     * @throws InvalidAnacSchemaException se $json non e' conforme allo schema dell'export $identifier
     */
    public static function validate($identifier, $json)
    {
        JsonSchemaValidator::validate(self::file(self::keyForIdentifier($identifier)), $json);
    }

    /**
     * Controlla una sola riga contro la definizione dello schema, per escluderla dall'export invece di far
     * rifiutare tutto il file.
     *
     * @return string|null null se la riga e' conforme, altrimenti cosa correggere
     */
    public static function rowProblem($identifier, $definition, array $item)
    {
        $errors = JsonSchemaValidator::errors(
            self::file(self::keyForIdentifier($identifier)),
            json_decode(json_encode($item)),
            $definition
        );
        if (empty($errors)) {
            return null;
        }
        $problems = [];
        foreach ($errors as $error) {
            $property = $error['property'] !== '' ? $error['property'] : $definition;
            $problems[$property] = $error['constraint'] === 'required'
                ? "manca '{$property}'"
                : "'{$property}' non nel formato richiesto";
        }

        // "serve PEO o PEC" (anyOf) arriva come tre errori poco leggibili: diventa uno solo
        foreach (array_keys($problems) as $property) {
            if (!preg_match('/^(.*)postaElettronicaOrdinaria$/', $property, $m) || !isset($problems[$m[1] . 'postaElettronicaCertificata'])
                || strpos($problems[$property], 'manca') !== 0) {
                continue;
            }
            unset($problems[$property], $problems[$m[1] . 'postaElettronicaCertificata'], $problems[rtrim($m[1], '.')]);
            $problems[] = "manca un indirizzo email (PEO o PEC)";
        }

        return implode(', ', $problems);
    }
}
