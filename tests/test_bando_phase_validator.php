<?php
/**
 * BandoPhaseValidator: con BandoPhaseValidation=disabled la regola "almeno un contenuto per fase" non viene applicata,
 * con enabled (default) sì. Il caso Bolzano: classe bando con pubblicazione e pubblicazione_relations ma senza notes_*.
 * Run: php tests/test_bando_phase_validator.php
 */

class OpenPAINI
{
    public static $value = null;
    public static function variable($block, $name, $default = null)
    {
        return self::$value === null ? $default : self::$value;
    }
}
class eZURLType { const DATA_TYPE_STRING = 'ezurl'; }
class eZBinaryFileType { const DATA_TYPE_STRING = 'ezbinaryfile'; }
class OCMultiBinaryType { const DATA_TYPE_STRING = 'ocmultibinary'; }
class eZBooleanType { const DATA_TYPE_STRING = 'ezboolean'; }
class eZStringType { const DATA_TYPE_STRING = 'ezstring'; }
class eZTextType { const DATA_TYPE_STRING = 'eztext'; }
class eZXMLTextType { const DATA_TYPE_STRING = 'ezxmltext'; }
class eZIntegerType { const DATA_TYPE_STRING = 'ezinteger'; }
class eZObjectRelationListType { const DATA_TYPE_STRING = 'ezobjectrelationlist'; }
class eZMultiBinaryFile { public static function fetch($id, $version) { return []; } }
class eZDebug { public static function writeError() {} }
class eZModule {}
class eZContentObject {}
class eZContentObjectVersion {}
class eZContentClass
{
    public function attribute($name) { return 'bando'; }
}
class eZContentClassAttribute
{
    public $identifier;
    public $type;
    public function __construct($identifier, $type) { $this->identifier = $identifier; $this->type = $type; }
    public function attribute($name)
    {
        return $name === 'identifier' ? $this->identifier : ($name === 'data_type_string' ? $this->type : $this->identifier);
    }
}
class eZContentObjectAttribute
{
    public $classAttribute;
    public function __construct($classAttribute) { $this->classAttribute = $classAttribute; }
    public function contentClassAttribute() { return $this->classAttribute; }
    public function attribute($name) { return 7; }
}
class eZHTTPTool
{
    public function hasPostVariable($name) { return false; }
    public function postVariable($name) { return null; }
}

foreach (['BootstrapItaliaInputValidatorInterface', 'StrictUrlChecker', 'AbstractBootstrapItaliaInputValidator',
          'OneOfFieldValidator', 'BandoCigValidator', 'BandoPhaseValidator'] as $file) {
    require __DIR__ . '/../classes/validators/' . $file . '.php';
}

function run(string $setting = null): array
{
    OpenPAINI::$value = $setting;
    // Classe "vecchia": pubblicazione + pubblicazione_relations, senza notes_pubblicazione e senza link esterno
    $attributes = [
        new eZContentObjectAttribute(new eZContentClassAttribute('pubblicazione', 'ocmultibinary')),
        new eZContentObjectAttribute(new eZContentClassAttribute('pubblicazione_relations', 'ezobjectrelationlist')),
    ];
    $validator = new BandoPhaseValidator('bando;pubblicazione,pubblicazione_relations,notes_pubblicazione,pubblicazione_external_link');
    $validator->initValidator(
        new eZHTTPTool(), null, new eZContentClass(), new eZContentObject(), new eZContentObjectVersion(),
        $attributes, 1, 'ita-IT', null, [], 'ContentObjectAttribute'
    );
    return $validator->validate();
}

$failures = 0;
function check(string $label, bool $ok): void
{
    global $failures;
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . PHP_EOL;
    if (!$ok) {
        $failures++;
    }
}

check('default (non impostato): la regola scatta su fase vuota', !empty(run(null)));
check('enabled: la regola scatta su fase vuota', !empty(run('enabled')));
check('disabled: nessun errore', run('disabled') === []);

exit($failures ? 1 : 0);
