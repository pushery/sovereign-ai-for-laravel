<?php

declare(strict_types=1);

namespace Pushery\SovereignAi\Google;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Pushery\SovereignAi\Exceptions\InvalidCredentials;

/**
 * The access tokens of the Google Cloud service accounts this package signs in with.
 *
 * A token is fetched from Google when none is held and kept in the application's cache, encrypted
 * with its key, until five minutes before it runs out, so a queue worker and every web request
 * share one token an hour instead of asking Google before each request.
 */
final readonly class AccessTokens
{
    /**
     * The seconds before a token runs out at which a new one is fetched, so a request that starts
     * with a held token does not reach Google after it expired.
     */
    private const int MARGIN = 300;

    public function __construct(
        private Repository $cache,
        private StringEncrypter $encrypter,
    ) {}

    /**
     * A valid access token of the account. A request for a new one carries the given request
     * options, those of the provider the token is for.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws InvalidCredentials
     * @throws ConnectionException
     */
    public function token(ServiceAccount $account, array $options = []): string
    {
        $key = 'sovereign-ai:google-token:'.hash('sha256', $account->email."\0".$account->keyId);
        $held = $this->cache->get($key);

        if (is_string($held)) {
            try {
                $token = $this->encrypter->decryptString($held);

                if ($token !== '') {
                    return $token;
                }
            } catch (DecryptException) {
                // Written under another application key: fetched again below.
            }
        }

        $response = Http::withOptions($options)
            ->asForm()
            ->acceptJson()
            ->timeout(10)
            ->withoutRedirecting()
            ->post(ServiceAccount::TOKEN_URI, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $account->assertion(Carbon::now()->getTimestamp()),
            ]);

        $token = $response->json('access_token');
        $lifetime = $response->json('expires_in');

        if (! $response->successful() || ! is_string($token) || $token === '' || ! is_numeric($lifetime)) {
            throw InvalidCredentials::refused($account->email, $response->status(), $response->json('error_description') ?? $response->json('error'));
        }

        if ((int) $lifetime > self::MARGIN) {
            $this->cache->put($key, $this->encrypter->encryptString($token), (int) $lifetime - self::MARGIN);
        }

        return $token;
    }
}
