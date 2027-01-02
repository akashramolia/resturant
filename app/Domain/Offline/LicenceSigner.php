<?php

declare(strict_types=1);

namespace App\Domain\Offline;

use App\Domain\DomainException;

/**
 * Signs offline app licences with the server's Ed25519 secret key (libsodium). The app holds only the public key, so it
 * can check a licence but never make one.
 *
 * Licence token = base64url(payload JSON) "." base64url(64-byte signature of those exact bytes).
 */
final class LicenceSigner
{
    public function __construct(private readonly ?string $secretKeyB64 = null) {}

    public static function fromConfig(): self
    {
        $key = config('offline.secret_key');

        return new self(is_string($key) && $key !== '' ? $key : null);
    }

    /** Throws OFFLINE_NOT_CONFIGURED before any work is done when the server has no key yet. */
    public function ensureConfigured(): void
    {
        $this->secretKey();
    }

    /** @param  array<string, mixed>  $payload */
    public function sign(array $payload): string
    {
        $secret = $this->secretKey();
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $sig = sodium_crypto_sign_detached($json, $secret);

        return self::b64url($json).'.'.self::b64url($sig);
    }

    /**
     * Checks a token against a public key and returns its payload (used by tests and support tools).
     *
     * @return array<string, mixed>|null
     */
    public static function verify(string $token, string $publicKeyB64): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }
        $json = self::unb64url($parts[0]);
        $sig = self::unb64url($parts[1]);
        $pub = base64_decode($publicKeyB64, true);
        if ($json === null || $sig === null || $pub === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES || strlen($pub) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return null;
        }
        if (! sodium_crypto_sign_verify_detached($sig, $json, $pub)) {
            return null;
        }
        $data = json_decode($json, true);

        return is_array($data) ? $data : null;
    }

    /** @return array{secret: string, public: string} base64 keys */
    public static function newKeyPair(): array
    {
        $pair = sodium_crypto_sign_keypair();

        return [
            'secret' => base64_encode(sodium_crypto_sign_secretkey($pair)),
            'public' => base64_encode(sodium_crypto_sign_publickey($pair)),
        ];
    }

    private function secretKey(): string
    {
        $raw = $this->secretKeyB64 !== null ? base64_decode($this->secretKeyB64, true) : false;
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new DomainException('Offline app activation is not set up on the server yet.', 'OFFLINE_NOT_CONFIGURED');
        }

        return $raw;
    }

    private static function b64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function unb64url(string $s): ?string
    {
        $raw = base64_decode(strtr($s, '-_', '+/'), true);

        return $raw === false ? null : $raw;
    }
}
