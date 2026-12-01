<?php

declare(strict_types=1);

namespace Pushery\SovereignAi\Exceptions;

use Laravel\Ai\Exceptions\AiException;
use Pushery\SovereignAi\Google\ServiceAccount;

/**
 * The key file of a Google Cloud service account could not be read or used, or Google refused the
 * token it was asked for. Nothing was sent to a model.
 */
final class InvalidCredentials extends AiException
{
    /**
     * @param  mixed  $path  the path as the configuration holds it, which a host may write as any type
     */
    public static function file(mixed $path): self
    {
        return new self(sprintf(
            'The key file of the Google Cloud service account [%s] cannot be read. Set [sovereign-ai.google.credentials] to the path of the JSON key file Google created for the account.',
            is_string($path) ? $path : get_debug_type($path),
        ));
    }

    public static function notAServiceAccount(string $path): self
    {
        return new self(sprintf(
            'The file [%s] is no key of a Google Cloud service account: its JSON does not say "type": "service_account". Only a service account can sign the request for a token, so the request was not sent.',
            $path,
        ));
    }

    public static function field(string $path, string $field): self
    {
        return new self(sprintf(
            'The key file [%s] of a Google Cloud service account has no [%s], so no request for a token can be signed.',
            $path,
            $field,
        ));
    }

    /**
     * @param  mixed  $uri  the token URI as the key file holds it, which may be any JSON value
     */
    public static function tokenUri(string $path, mixed $uri): self
    {
        return new self(sprintf(
            'The key file [%s] names [%s] as the address of its tokens, and this package asks only [%s] for one.',
            $path,
            is_string($uri) ? $uri : get_debug_type($uri),
            ServiceAccount::TOKEN_URI,
        ));
    }

    public static function key(string $account): self
    {
        return new self(sprintf(
            'The private key of the Google Cloud service account [%s] could not sign the request for a token. Create a new JSON key for the account in the Google Cloud console.',
            $account,
        ));
    }

    public static function openSsl(): self
    {
        return new self('Signing the request for a token of Google Cloud needs the PHP extension openssl, which is not loaded.');
    }

    /**
     * @param  mixed  $cause  what Google wrote about the refusal, which may be any JSON value
     */
    public static function refused(string $account, int $status, mixed $cause): self
    {
        return new self(sprintf(
            'Google refused a token for the service account [%s] with HTTP %d%s, so the request was not sent.',
            $account,
            $status,
            is_string($cause) && trim($cause) !== '' ? ': '.trim($cause) : '',
        ));
    }
}
