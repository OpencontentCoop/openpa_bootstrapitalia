<?php

/**
 * Controllo rigoroso degli indirizzi inseriti nei campi "link esterno" (datatype ezurl).
 *
 * Logica pura, senza dipendenze dal kernel eZ: lo usano sia il validatore del form di
 * modifica (StrictUrlValidator) sia il convertitore dell'API (StrictUrlAttributeConverter).
 * Compatibile con PHP 7.4.
 */
final class StrictUrlChecker
{
    const DEFAULT_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    const MAX_LENGTH = 2048;

    /**
     * Toglie gli spazi (anche non separabili) a inizio e fine, senza toccare il resto.
     *
     * @param mixed $url
     * @return string
     */
    public static function normalize($url)
    {
        $url = (string)$url;
        $clean = preg_replace('/^[\s\x{00A0}\x{200B}]+|[\s\x{00A0}\x{200B}]+$/u', '', $url);

        return $clean === null ? trim($url) : $clean;
    }

    /**
     * Difesa in visualizzazione, sempre attiva: restituisce l'indirizzo (senza spazi ai bordi) da mettere in un
     * href, oppure stringa vuota se usa uno schema che esegue codice (javascript:, vbscript:, data:).
     * Per riconoscere lo schema ignora i caratteri di controllo e gli spazi, che i browser scartano
     * (es. "java<tab>script:"). Non cambia in alcun modo gli altri valori, anche se non sono URL validi.
     *
     * @param mixed $url
     * @return string
     */
    public static function safeHref($url)
    {
        $url = self::normalize($url);
        $probe = preg_replace('/[\x00-\x20\x7F]+/', '', $url);
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', (string)$probe, $matches)
            && in_array(strtolower($matches[1]), ['javascript', 'vbscript', 'data', 'livescript'], true)) {
            return '';
        }

        return $url;
    }

    /**
     * @param mixed $url
     * @param string[] $allowedSchemes
     * @return string|null il messaggio d'errore, oppure null se l'indirizzo è valido (o vuoto)
     */
    public static function check($url, array $allowedSchemes = self::DEFAULT_SCHEMES)
    {
        $url = self::normalize($url);
        if ($url === '') {
            return null;
        }

        $allowed = self::normalizeSchemes($allowedSchemes);
        $startsWith = self::describeAllowed($allowed);

        if (strlen($url) > self::MAX_LENGTH) {
            return sprintf("L'indirizzo è troppo lungo (massimo %d caratteri)", self::MAX_LENGTH);
        }

        if (!preg_match('/^([a-z][a-z0-9+.\-]*):/i', $url, $matches)) {
            return sprintf("L'indirizzo deve iniziare con %s", $startsWith);
        }

        $scheme = strtolower($matches[1]);
        if (!in_array($scheme, $allowed, true)) {
            return sprintf(
                "Lo schema «%s:» non è consentito: l'indirizzo deve iniziare con %s",
                $scheme,
                $startsWith
            );
        }

        if (preg_match('/[\x00-\x20\x7F]|\xC2\xA0/', $url)) {
            return "L'indirizzo non può contenere spazi";
        }

        if ($scheme === 'http' || $scheme === 'https') {
            return self::checkWeb($url, $scheme);
        }
        if ($scheme === 'mailto') {
            return self::checkMailto($url);
        }
        if ($scheme === 'tel') {
            return self::checkTel($url);
        }

        // Schema ammesso da configurazione ma senza regole specifiche: basta che dopo ci sia qualcosa
        return strlen($url) > strlen($scheme) + 1 ? null : sprintf("Dopo «%s:» manca l'indirizzo", $scheme);
    }

    /**
     * @param string $url
     * @param string $scheme
     * @return string|null
     */
    private static function checkWeb($url, $scheme)
    {
        if (!preg_match('#^' . $scheme . '://(.*)$#is', $url, $matches)) {
            return sprintf("Dopo «%s:» servono due barre: %s://", $scheme, $scheme);
        }

        $rest = $matches[1];
        if (preg_match('/["<>\\\\]/', $rest)) {
            return "L'indirizzo contiene caratteri non validi";
        }

        $authority = preg_split('#[/?\#]#', $rest, 2)[0];
        if ($authority === '') {
            return "Manca il nome del sito dopo «$scheme://»";
        }
        if (strpos($authority, '@') !== false) {
            return "Non sono ammesse credenziali (utente e password) nell'indirizzo";
        }

        $port = null;
        if ($authority[0] === '[') {
            if (!preg_match('/^\[([0-9a-f:.]+)\](?::([0-9]+))?$/i', $authority, $parts)
                || !filter_var($parts[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                return "L'indirizzo IPv6 non è valido";
            }
            $port = isset($parts[2]) ? $parts[2] : null;
        } else {
            $host = $authority;
            if (($pos = strrpos($authority, ':')) !== false) {
                $host = substr($authority, 0, $pos);
                $port = substr($authority, $pos + 1);
                if ($port === '' || !ctype_digit($port)) {
                    return "La porta indicata non è valida";
                }
            }
            if (!self::isValidHost($host)) {
                return sprintf(
                    "L'indirizzo del sito non è completo. Dopo «%s://» serve un dominio con l'estensione, ad esempio https://www.esempio.it",
                    $scheme
                );
            }
        }

        if ($port !== null && ((int)$port < 1 || (int)$port > 65535)) {
            return "La porta indicata non è valida";
        }

        return null;
    }

    /**
     * @param string $host
     * @return bool
     */
    private static function isValidHost($host)
    {
        if ($host === '') {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return true;
        }

        $ascii = $host;
        if (preg_match('/[^\x00-\x7F]/', $host)) {
            if (function_exists('idn_to_ascii') && defined('INTL_IDNA_VARIANT_UTS46')) {
                $ascii = idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
                if ($ascii === false) {
                    return false;
                }
            } else {
                return (bool)preg_match(
                    '/^(?:[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?\.)+\p{L}{2,}$/u',
                    $host
                );
            }
        }

        if (strlen($ascii) > 253) {
            return false;
        }

        return (bool)preg_match(
            '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})$/i',
            $ascii
        );
    }

    /**
     * @param string $url
     * @return string|null
     */
    private static function checkMailto($url)
    {
        $rest = substr($url, strlen('mailto:'));
        $addresses = rawurldecode(preg_split('/\?/', $rest, 2)[0]);
        if (trim($addresses) === '') {
            return "Dopo «mailto:» serve almeno un indirizzo email";
        }
        foreach (explode(',', $addresses) as $address) {
            if (!filter_var(trim($address), FILTER_VALIDATE_EMAIL)) {
                return sprintf("L'indirizzo email «%s» non è valido", $address);
            }
        }

        return null;
    }

    /**
     * @param string $url
     * @return string|null
     */
    private static function checkTel($url)
    {
        $number = preg_split('/;/', substr($url, strlen('tel:')), 2)[0];
        if (!preg_match('/^\+?[0-9][0-9().\-]*$/', $number)
            || strlen(preg_replace('/[^0-9]/', '', $number)) < 3) {
            return "Il numero di telefono non è valido: usa solo cifre ed eventualmente il «+» iniziale, "
                . "senza spazi (ad esempio tel:+390461123456)";
        }

        return null;
    }

    /**
     * @param string[] $schemes
     * @return string[]
     */
    private static function normalizeSchemes(array $schemes)
    {
        $normalized = [];
        foreach ($schemes as $scheme) {
            $scheme = strtolower(rtrim(trim((string)$scheme), ':/'));
            if ($scheme !== '' && !in_array($scheme, $normalized, true)) {
                $normalized[] = $scheme;
            }
        }

        return $normalized;
    }

    /**
     * @param string[] $allowed
     * @return string
     */
    private static function describeAllowed(array $allowed)
    {
        // Nei messaggi si suggerisce solo l'inizio "normale" di un sito web: mailto: e tel: restano
        // ammessi se scritti per intero, ma non vengono pubblicizzati.
        foreach (['https', 'http'] as $web) {
            if (in_array($web, $allowed, true)) {
                return $web . '://';
            }
        }

        // Nessuno schema web ammesso: si elencano quelli configurati
        $prefixes = [];
        foreach ($allowed as $scheme) {
            $prefixes[] = $scheme . ':';
        }
        if (empty($prefixes)) {
            return 'uno schema consentito';
        }
        if (count($prefixes) === 1) {
            return $prefixes[0];
        }
        $last = array_pop($prefixes);

        return implode(', ', $prefixes) . ' o ' . $last;
    }
}
