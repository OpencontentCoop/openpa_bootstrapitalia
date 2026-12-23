<?php
/**
 * Per i test senza kernel eZ: OpenPAINI che legge gli array di settings/openpa.ini.append.php, cosi' gli URL
 * degli schemi ANAC vengono dalla stessa configurazione usata in produzione.
 */
if (!class_exists('OpenPAINI', false)) {
    class OpenPAINI
    {
        public static $override = [];

        public static function variable($block, $name, $default = null)
        {
            if (isset(self::$override[$block][$name])) {
                return self::$override[$block][$name];
            }
            $ini = file_get_contents(__DIR__ . '/../settings/openpa.ini.append.php');
            preg_match_all('/^' . preg_quote($name, '/') . '\[([^\]]+)\]=(.*)$/m', $ini, $m, PREG_SET_ORDER);
            $values = [];
            foreach ($m as $row) {
                $values[$row[1]] = trim($row[2]);
            }

            return empty($values) ? $default : $values;
        }
    }
}

// i serializer controllano le singole righe contro lo schema: serve la libreria json-schema di Composer
$vendorAutoload = __DIR__ . '/../../../vendor/autoload.php';
if (is_file($vendorAutoload)) {
    require_once $vendorAutoload;
}
