<?php

/**
 * Lettura del payload dei JWT emessi dalla Stanza del Cittadino.
 * Non verifica la firma: serve solo a evitare chiamate con token già scaduti.
 */
class StanzaDelCittadinoToken
{
    public static function decodePayload($token): ?array
    {
        if (!is_string($token) || $token === '') {
            return null;
        }
        $parts = explode('.', $token);
        if (count($parts) < 2) {
            return null;
        }
        $payload = base64_decode(strtr($parts[1], '-_', '+/'), true);
        if ($payload === false) {
            return null;
        }
        $data = json_decode($payload, true);

        return is_array($data) ? $data : null;
    }

    /**
     * Vero solo se il token dichiara una scadenza (exp) già passata o entro $margin secondi.
     * Senza exp leggibile restituisce false: decide la Stanza del Cittadino.
     */
    public static function isExpired($token, int $margin = 30, ?int $now = null): bool
    {
        $payload = self::decodePayload($token);
        if (!isset($payload['exp']) || !is_numeric($payload['exp'])) {
            return false;
        }

        return (int)$payload['exp'] <= ($now ?? time()) + $margin;
    }
}
