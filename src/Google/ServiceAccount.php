<?php

declare(strict_types=1);

namespace Pushery\SovereignAi\Google;

use Pushery\SovereignAi\Exceptions\InvalidCredentials;
use SensitiveParameter;

/**
 * A Google Cloud service account, read from the JSON key file Google creates for it, and the signed
 * assertion it exchanges for an access token.
 *
 * The assertion is a JSON Web Token signed with RS256 over the account's private key, as Google
 * describes for a server-to-server application. Its audience is Google's token endpoint and its
 * scope is `cloud-platform`, which the endpoints of Gemini Enterprise Agent Platform ask for.
 */
final readonly class ServiceAccount
{
    /**
     * The one address this package asks for a token. A request there carries the signed assertion,
     * never a prompt.
     */
    public const string TOKEN_URI = 'https://oauth2.googleapis.com/token';

    public const string SCOPE = 'https://www.googleapis.com/auth/cloud-platform';

    /**
     * The seconds an assertion is valid, the most Google accepts.
     */
    private const int LIFETIME = 3600;

    private function __construct(
        public string $email,
        public string $keyId,
        #[SensitiveParameter]
        private string $privateKey,
        private bool $openSsl,
    ) {}

    /**
     * Read the account from its key file.
     *
     * @param  mixed  $path  the path as the configuration holds it, which a host may write as any type
     * @param  bool|null  $openSsl  whether PHP can sign with the openssl extension, read from the runtime where null
     *
     * @throws InvalidCredentials
     */
    public static function fromFile(mixed $path, ?bool $openSsl = null): self
    {
        if (! is_string($path) || $path === '' || ! is_file($path) || ! is_readable($path)) {
            throw InvalidCredentials::file($path);
        }

        $key = json_decode((string) file_get_contents($path), true);

        if (! is_array($key) || ($key['type'] ?? null) !== 'service_account') {
            throw InvalidCredentials::notAServiceAccount($path);
        }

        $fields = [];

        foreach (['client_email', 'private_key_id', 'private_key'] as $field) {
            $value = $key[$field] ?? null;

            if (! is_string($value) || trim($value) === '') {
                throw InvalidCredentials::field($path, $field);
            }

            $fields[$field] = $value;
        }

        $uri = $key['token_uri'] ?? self::TOKEN_URI;

        if ($uri !== self::TOKEN_URI) {
            throw InvalidCredentials::tokenUri($path, $uri);
        }

        return new self($fields['client_email'], $fields['private_key_id'], $fields['private_key'], $openSsl ?? function_exists('openssl_sign'));
    }

    /**
     * The assertion that asks Google for an access token of this account, issued at $now.
     *
     * @throws InvalidCredentials
     */
    public function assertion(int $now): string
    {
        if (! $this->openSsl) {
            throw InvalidCredentials::openSsl();
        }

        $unsigned = $this->encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $this->keyId])
            .'.'.$this->encode(['iss' => $this->email, 'scope' => self::SCOPE, 'aud' => self::TOKEN_URI, 'iat' => $now, 'exp' => $now + self::LIFETIME]);

        $key = openssl_pkey_get_private($this->privateKey);
        $signature = '';

        if ($key === false || ! openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256) || ! is_string($signature)) {
            throw InvalidCredentials::key($this->email);
        }

        return $unsigned.'.'.$this->base64Url($signature);
    }

    /**
     * @param  array<string, int|string>  $value
     */
    private function encode(array $value): string
    {
        return $this->base64Url(json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
