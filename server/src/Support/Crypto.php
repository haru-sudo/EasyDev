<?php

declare(strict_types=1);

namespace EasyDev\Support;

/** Authenticated encryption for secrets stored in the database (libsodium secretbox). */
final class Crypto
{
    private string $key;

    public function __construct(string $appSecret)
    {
        $raw = base64_decode($appSecret, true);
        if ($raw === false || strlen($raw) < 32) {
            throw new \InvalidArgumentException('app_secret must be base64 of at least 32 bytes');
        }
        $this->key = sodium_crypto_generichash('easydev-enc', substr($raw, 0, 64), SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    public static function generateSecret(): string
    {
        return base64_encode(random_bytes(32));
    }

    public function encrypt(?string $plain): ?string
    {
        if ($plain === null || $plain === '') {
            return null;
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'v1:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $this->key));
    }

    public function decrypt(?string $cipher): ?string
    {
        if ($cipher === null || $cipher === '') {
            return null;
        }
        if (!str_starts_with($cipher, 'v1:')) {
            throw new \RuntimeException('Unknown ciphertext format');
        }
        $raw = base64_decode(substr($cipher, 3), true);
        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new \RuntimeException('Corrupt ciphertext');
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key,
        );
        if ($plain === false) {
            throw new \RuntimeException('Decryption failed (wrong app_secret?)');
        }
        return $plain;
    }

    /** HMAC used for opaque tokens (state, media links). */
    public function sign(string $data): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', $data, $this->key, true)), '+/', '-_'), '=');
    }
}
