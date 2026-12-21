<?php

declare(strict_types=1);

namespace Genie\Shared\Support;

use RuntimeException;

/**
 * Encrypts payment provider credentials (and other secrets) at rest.
 *
 * Uses AES-256-GCM with a key SHARED by the apps that need it (portal writes,
 * API reads), set as GENIE_PAYMENTS_KEY in each app's .env — deliberately not
 * APP_KEY, which differs per app. Format: "gv1:" + base64(iv | tag | ciphertext).
 *
 * Generate a key with:  php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
 * Never change the key once credentials are saved — they could no longer be read.
 */
final class CredentialVault
{
    private const PREFIX = 'gv1:';
    private const CIPHER = 'aes-256-gcm';

    private string $key;

    public function __construct(string $key)
    {
        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        if (! is_string($raw) || strlen($raw) !== 32) {
            throw new RuntimeException('GENIE_PAYMENTS_KEY must be 32 bytes (use "base64:" + 44 base64 characters).');
        }
        $this->key = $raw;
    }

    /** Whether a usable key is configured (pass the raw config/env value). */
    public static function isUsableKey(?string $key): bool
    {
        if (! is_string($key) || $key === '') {
            return false;
        }
        try {
            new self($key);

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function encrypt(array $data): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt((string) json_encode($data, JSON_UNESCAPED_UNICODE), self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('Could not encrypt credentials.');
        }

        return self::PREFIX.base64_encode($iv.$tag.$cipher);
    }

    /**
     * @return array<string, mixed>
     */
    public function decrypt(?string $payload): array
    {
        if ($payload === null || $payload === '') {
            return [];
        }
        if (! str_starts_with($payload, self::PREFIX)) {
            throw new RuntimeException('Unknown credentials format.');
        }
        $bin = base64_decode(substr($payload, strlen(self::PREFIX)), true);
        if ($bin === false || strlen($bin) < 29) {
            throw new RuntimeException('Credentials are damaged.');
        }
        $plain = openssl_decrypt(substr($bin, 28), self::CIPHER, $this->key, OPENSSL_RAW_DATA, substr($bin, 0, 12), substr($bin, 12, 16));
        if ($plain === false) {
            throw new RuntimeException('Credentials could not be decrypted — was GENIE_PAYMENTS_KEY changed?');
        }
        $data = json_decode($plain, true);

        return is_array($data) ? $data : [];
    }

    /** "•••• 1a2b" style hint for a saved secret (last 4 characters only). */
    public static function hint(?string $secret): string
    {
        $secret = trim((string) $secret);
        if ($secret === '') {
            return '';
        }

        return strlen($secret) <= 8 ? '••••' : '•••• '.substr($secret, -4);
    }
}
