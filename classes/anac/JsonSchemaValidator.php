<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Valida un JSON (gia' serializzato in stringa) contro uno schema ANAC
 * reale scaricato e committato come fixture locale (classes/anac/schema/),
 * MAI recuperato via HTTP a runtime: un export di produzione che gira su
 * ~600 tenant non deve dipendere dalla raggiungibilita' di
 * guida-servizi.anticorruzione.it ne' dalla sua latenza, e un eventuale
 * cambio di contenuto lato ANAC non deve alterare silenziosamente cosa
 * viene validato.
 *
 * I $ref dello schema specifico (es. art.23-v1.0.schema.json) puntano
 * all'URL assoluto $id di commons-v1.0.schema.json (non un path relativo) -
 * il contenuto locale di commons viene pre-registrato in una SchemaStorage
 * sotto quello stesso $id, cosi' la risoluzione dei $ref non genera MAI una
 * richiesta di rete.
 *
 * Pensata da subito riusabile per futuri schemi ANAC ($schemaFilename non
 * hardcoded) - questo lavoro non retrofitta pero' la validazione sugli
 * schemi gia' scritti (art.4-bis/13/20/31): fuori scope di questo rilascio.
 */
class JsonSchemaValidator
{
    const SCHEMA_DIR = __DIR__ . '/schema';

    /**
     * @throws InvalidAnacSchemaException se $json non e' JSON valido o non e' conforme allo schema
     */
    public static function validate($schemaFilename, $json)
    {
        $data = json_decode($json);
        if ($data === null && json_last_error() !== JSON_ERROR_NONE) {
            throw new InvalidAnacSchemaException('JSON non valido: ' . json_last_error_msg());
        }

        $errors = self::errors($schemaFilename, $data);
        if (!empty($errors)) {
            $messages = [];
            foreach ($errors as $error) {
                $messages[] = ($error['property'] !== '' ? $error['property'] . ': ' : '') . $error['message'];
            }
            throw new InvalidAnacSchemaException(
                "JSON non conforme allo schema ANAC '{$schemaFilename}': " . implode('; ', $messages)
            );
        }
    }

    /**
     * @param mixed $data dato decodificato (oggetti stdClass)
     * @param string|null $definition se presente si valida solo contro #/definitions/<definition>
     * @return array errori della libreria, vuoto se il dato e' conforme
     */
    public static function errors($schemaFilename, $data, $definition = null)
    {
        list($schemaStorage, $schemaId) = self::storage($schemaFilename);
        $schema = $definition === null
            // si valida la copia risolta dallo storage (stessi $ref)
            ? $schemaStorage->getSchema($schemaId)
            : (object)['$ref' => $schemaId . '#/definitions/' . $definition];

        $validator = new \JsonSchema\Validator(new \JsonSchema\Constraints\Factory($schemaStorage));
        $validator->validate($data, $schema);

        return $validator->isValid() ? [] : $validator->getErrors();
    }

    /**
     * In cache per processo: le righe di un dataset si validano una per una.
     */
    private static function storage($schemaFilename)
    {
        static $cache = [];
        if (!isset($cache[$schemaFilename])) {
            $schemaStorage = new \JsonSchema\SchemaStorage(new \JsonSchema\Uri\UriRetriever(), new \JsonSchema\Uri\UriResolver());
            // ogni versione di commons presente in locale e' registrata sotto il proprio $id: i $ref degli schemi
            // si risolvono senza richieste di rete
            foreach (glob(self::SCHEMA_DIR . '/commons-*.schema.json') as $commonsPath) {
                $commons = self::load($commonsPath);
                $schemaStorage->addSchema($commons->{'$id'}, $commons);
            }

            $schemaPath = self::SCHEMA_DIR . '/' . $schemaFilename;
            if (!is_file($schemaPath)) {
                throw new InvalidAnacSchemaException("File dello schema ANAC non presente: classes/anac/schema/{$schemaFilename}");
            }
            $schema = self::load($schemaPath);
            $schemaId = isset($schema->{'$id'}) ? $schema->{'$id'} : 'file://' . $schemaPath;
            $schemaStorage->addSchema($schemaId, $schema);
            $cache[$schemaFilename] = [$schemaStorage, $schemaId];
        }

        return $cache[$schemaFilename];
    }

    private static function load($path)
    {
        $schema = json_decode(file_get_contents($path));
        if (!is_object($schema)) {
            throw new InvalidAnacSchemaException('Schema ANAC illeggibile: ' . basename($path));
        }
        self::constToEnum($schema);

        return $schema;
    }

    /**
     * La libreria applica solo il draft-04 e ignora "const" (usato da art.4-bis): si traduce in memoria
     * nell'equivalente "enum" di un solo valore. Il file dello schema ANAC non viene modificato.
     */
    private static function constToEnum($node)
    {
        if (is_object($node) && property_exists($node, 'const') && !is_object($node->const)) {
            $node->enum = [$node->const];
            unset($node->const);
        }
        if (is_object($node) || is_array($node)) {
            foreach ($node as $child) {
                self::constToEnum($child);
            }
        }
    }
}
