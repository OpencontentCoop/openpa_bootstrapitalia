<?php
/**
 * hasInputData() sugli attributi ezurl: uno spazio (o solo spazi) non conta come campo compilato,
 * altrimenti OneOfFieldValidator risulta soddisfatto da un link vuoto.
 * Run: php tests/test_input_validator_url_whitespace.php
 */

class eZURLType { const DATA_TYPE_STRING = 'ezurl'; }
class eZBinaryFileType { const DATA_TYPE_STRING = 'ezbinaryfile'; }
class eZModule {}
class eZContentClass {}
class eZContentObject {}
class eZContentObjectVersion {}
class eZContentObjectAttribute
{
    public function attribute($name) { return 7; }
}
class eZContentClassAttribute
{
    public function attribute($name) { return $name === 'data_type_string' ? 'ezurl' : null; }
}
class eZHTTPTool
{
    public $post = [];
    public function hasPostVariable($name) { return array_key_exists($name, $this->post); }
    public function postVariable($name) { return $this->post[$name]; }
}

require __DIR__ . '/../classes/validators/BootstrapItaliaInputValidatorInterface.php';
require __DIR__ . '/../classes/validators/StrictUrlChecker.php';
require __DIR__ . '/../classes/validators/AbstractBootstrapItaliaInputValidator.php';

class TestValidator extends AbstractBootstrapItaliaInputValidator
{
    public function validate(): array { return []; }

    public function hasUrlContent(?string $postValue): bool
    {
        $this->http = new eZHTTPTool();
        $this->base = 'ContentObjectAttribute';
        if ($postValue !== null) {
            $this->http->post['ContentObjectAttribute_ezurl_url_7'] = $postValue;
        }

        return $this->hasInputData(new eZContentClassAttribute(), new eZContentObjectAttribute());
    }
}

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

$v = new TestValidator();
check('campo assente dal form', false, $v->hasUrlContent(null));
check('stringa vuota', false, $v->hasUrlContent(''));
check('uno spazio', false, $v->hasUrlContent(' '));
check('piu spazi e tab', false, $v->hasUrlContent(" \t  \n"));
check('spazio non separabile', false, $v->hasUrlContent("\u{00A0}"));
check('url con spazi ai bordi', true, $v->hasUrlContent('  https://www.esempio.it '));
check('testo qualsiasi', true, $v->hasUrlContent('asd'));

echo "$passed passati, $failed falliti\n";
exit($failed ? 1 : 0);
