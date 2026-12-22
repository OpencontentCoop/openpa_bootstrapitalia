<?php

namespace OpenPABootstrapItalia\Anac;

/**
 * Elenco e conteggio degli errori di export di tutti gli schemi, per il
 * bottone con il pallino rosso nella toolbar dei redattori.
 *
 * La fonte e' la stessa del banner in pagina (ExportErrorTracker): una riga
 * eZSiteData per schema, scritta dal cron e cancellata alla prima
 * pubblicazione riuscita. Il conteggio e' di schemi con un problema, non di
 * righe sbagliate: il messaggio di uno schema puo' citarne molte.
 *
 * Lo vedono i ruoli elencati in openpa.ini [Trasparenza]
 * ErrorsOverviewRoleName[] (Editor Trasparenza e Editor Struttura
 * Amministrazione trasparente) e chi ha accesso completo (una policy con
 * modulo e funzione "*", cioe' gli amministratori).
 */
class ExportErrorsOverview
{
    /**
     * @return int numero di schemi con un errore tracciato (una query leggera,
     *             chiamata a ogni pagina dai redattori)
     */
    public static function count()
    {
        $rows = \eZDB::instance()->arrayQuery(
            'SELECT COUNT(*) AS total FROM ezsite_data WHERE ' . self::prefixCondition()
        );

        return (int)($rows[0]['total'] ?? 0);
    }

    /**
     * @return array[] un elemento per schema, ordinato per etichetta:
     *         schema, label, message, date, pageName (o null), pageUrl (o null)
     */
    public static function fetchAll()
    {
        $rows = \eZDB::instance()->arrayQuery(
            'SELECT name, value FROM ezsite_data WHERE ' . self::prefixCondition() . ' ORDER BY name'
        );
        if (empty($rows)) {
            return [];
        }

        $bindings = \SchemaPubblicazioneLookup::fetchAllBindings();
        $items = [];
        foreach ($rows as $row) {
            $schema = substr($row['name'], strlen(ExportErrorTracker::SITE_DATA_PREFIX));
            $data = json_decode((string)$row['value'], true);
            $page = self::describePage($bindings[$schema] ?? null);
            $items[] = [
                'schema' => $schema,
                'label' => \SchemaPubblicazioneLookup::labelForSchema($schema),
                'message' => (string)($data['message'] ?? ''),
                'date' => (string)($data['date'] ?? ''),
                'pageName' => $page['name'],
                'pageUrl' => $page['url'],
            ];
        }
        usort($items, function ($a, $b) {
            return strcmp($a['label'], $b['label']) ?: strcmp($a['schema'], $b['schema']);
        });

        return $items;
    }

    /**
     * Confronto esatto sul nome del ruolo, non per prefisso: "Editor
     * Trasparenza" non deve far passare "Editor Trasparenza Documenti su nodi
     * dataset...", un ruolo di servizio.
     */
    public static function hasAllowedRole(array $userRoleNames, array $allowedRoleNames)
    {
        return count(array_intersect($userRoleNames, $allowedRoleNames)) > 0;
    }

    public static function canView($user)
    {
        if (!$user instanceof \eZUser || !$user->isRegistered()) {
            return false;
        }
        $names = [];
        $fullAccess = false;
        foreach ($user->roles() as $role) {
            $names[] = $role->attribute('name');
            // Amministratori: un ruolo con una policy su modulo e funzione "*" (accesso a tutto), qualunque ne sia il nome.
            foreach ($role->policyList() as $policy) {
                if ($policy->attribute('module_name') === '*' && $policy->attribute('function_name') === '*') {
                    $fullAccess = true;
                }
            }
        }

        return $fullAccess || self::hasAllowedRole($names, self::allowedRoleNames());
    }

    /**
     * @return string[]
     */
    public static function allowedRoleNames()
    {
        $ini = \eZINI::instance('openpa.ini');
        if (!$ini->hasVariable('Trasparenza', 'ErrorsOverviewRoleName')) {
            return [];
        }

        return array_values(array_filter((array)$ini->variable('Trasparenza', 'ErrorsOverviewRoleName')));
    }

    private static function prefixCondition()
    {
        $prefix = ExportErrorTracker::SITE_DATA_PREFIX;

        return "substr(name, 1, " . strlen($prefix) . ") = '" . $prefix . "'";
    }

    private static function describePage($object)
    {
        $none = ['name' => null, 'url' => null];
        if (!$object instanceof \eZContentObject) {
            return $none;
        }
        $node = $object->mainNode();
        if (!$node instanceof \eZContentObjectTreeNode) {
            return $none;
        }
        $url = '/' . $node->attribute('url_alias');
        \eZURI::transformURI($url, false, 'relative');

        return ['name' => $object->attribute('name'), 'url' => $url];
    }
}
