<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Tests\Support;

use Firebase\JWT\JWT;
use OpenSSLAsymmetricKey;
use RuntimeException;

final class JwtKeys
{
    private const KID = 'laravel-test-key';

    private static ?OpenSSLAsymmetricKey $privateKey = null;

    public static function encode(array $claims, string $keyId = self::KID): string
    {
        return JWT::encode($claims, self::privateKey(), 'RS256', $keyId);
    }

    public static function jwk(): array
    {
        $details = openssl_pkey_get_details(self::privateKey());

        if ($details === false) {
            throw new RuntimeException('Unable to read the test public key.');
        }

        return [
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => 'RS256',
            'kid' => self::KID,
            'n' => self::base64Url($details['rsa']['n']),
            'e' => self::base64Url($details['rsa']['e']),
        ];
    }

    public static function idToken(string $nonce, array $overrides = []): string
    {
        return self::encode([
            'iss' => 'https://id.example.test',
            'sub' => 'subject-123',
            'aud' => 'client-123',
            'exp' => time() + 300,
            'iat' => time(),
            'nonce' => $nonce,
            ...$overrides,
        ]);
    }

    private static function privateKey(): OpenSSLAsymmetricKey
    {
        if (self::$privateKey === null) {
            $key = openssl_pkey_new([
                'private_key_bits' => 2048,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
                'config' => __DIR__.'/openssl.cnf',
            ]);

            if (! $key instanceof OpenSSLAsymmetricKey) {
                throw new RuntimeException('Unable to generate the test key.');
            }

            self::$privateKey = $key;
        }

        return self::$privateKey;
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
