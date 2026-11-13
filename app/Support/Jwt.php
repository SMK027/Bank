<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Classe utilitaire pour les JSON Web Tokens (HMAC-SHA256).
 * Utilisée pour l'authentification de l'API REST.
 */
class Jwt
{
    /**
     * Génère un JWT.
     *
     * @param array  $payload Données à encoder (ex: user_id, username, etc.)
     * @param int    $ttl     Durée de validité en secondes (défaut : 30 jours)
     * @return string Token JWT
     */
    public static function encode(array $payload, ?int $ttl = null): string
    {
        $secret = self::getSecret();
        $ttl ??= (int) config('bank.jwt_ttl', 2592000);

        $header = self::base64url(['alg' => 'HS256', 'typ' => 'JWT']);

        $payload['iat'] = time();
        $payload['exp'] = time() + $ttl;
        $body = self::base64url($payload);

        $signature = self::base64urlRaw(
            hash_hmac('sha256', "{$header}.{$body}", $secret, true)
        );

        return "{$header}.{$body}.{$signature}";
    }

    /**
     * Décode et valide un JWT.
     *
     * @param string $token Token JWT
     * @return array|null   Payload décodé ou null si invalide/expiré
     */
    public static function decode(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$header, $body, $signature] = $parts;
        $secret = self::getSecret();

        // Vérifier la signature
        $expected = self::base64urlRaw(
            hash_hmac('sha256', "{$header}.{$body}", $secret, true)
        );

        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $payload = json_decode(
            base64_decode(strtr($body, '-_', '+/'), true),
            true
        );

        if (!is_array($payload)) {
            return null;
        }

        // Vérifier l'expiration
        if (isset($payload['exp']) && $payload['exp'] < time()) {
            return null;
        }

        return $payload;
    }

    /**
     * Longueur minimale requise pour la clé secrète JWT_SECRET.
     * 32 caractères correspond à 256 bits d'entropie, recommandation pour HS256.
     */
    private const MIN_SECRET_LENGTH = 32;

    /**
     * Récupère la clé secrète depuis l'environnement.
     *
     * @throws \RuntimeException si JWT_SECRET est absente ou trop courte.
     */
    private static function getSecret(): string
    {
        $key = config('bank.jwt_secret');

        if (!is_string($key) || $key === '') {
            throw new \RuntimeException(
                'JWT_SECRET non définie. Configurez la variable d\'environnement JWT_SECRET avec une chaîne aléatoire d\'au moins '
                . self::MIN_SECRET_LENGTH . ' caractères.'
            );
        }

        if (strlen($key) < self::MIN_SECRET_LENGTH) {
            throw new \RuntimeException(
                'JWT_SECRET trop courte (' . strlen($key) . ' caractères). Minimum requis : '
                . self::MIN_SECRET_LENGTH . ' caractères.'
            );
        }

        return $key;
    }

    private static function base64url(array $data): string
    {
        return self::base64urlRaw(json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    private static function base64urlRaw(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
