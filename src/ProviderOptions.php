<?php

declare(strict_types=1);

namespace Pushery\SovereignAi;

use GuzzleHttp\RequestOptions;
use Pushery\SovereignAi\Exceptions\InvalidRequestOptions;
use ReflectionClass;

/**
 * The request options an application gives a provider under `options` in its entry. Every request
 * of the provider carries them for a middleware of the application to read, and the client sends
 * none of them, so a name of the application's own stays in the process.
 *
 * An option the HTTP client reads itself is refused, because it could change where a request goes,
 * what it sends or how its answer is read: `curl` and `handler` replace the transfer, `base_uri`
 * and `proxy` the way to the endpoint, `allow_redirects` and `http_errors` how an answer is taken.
 */
final class ProviderOptions
{
    /**
     * The names the HTTP client reads beside the request options Guzzle declares: the base URI and
     * the handler of Guzzle's client, the settings of its handlers, which not every version of
     * Guzzle declares, and the data Laravel's client hands its own handlers.
     */
    private const array READ_BY_THE_CLIENT = ['base_uri', 'handler', 'curl', 'stream_context', 'laravel_data'];

    /**
     * The options of a provider's entry, each name checked.
     *
     * @param  mixed  $options  the options as the entry holds them, which a host may write as any type
     * @return array<string, mixed>
     *
     * @throws InvalidRequestOptions
     */
    public static function of(string $provider, mixed $options): array
    {
        if ($options === null) {
            return [];
        }

        if (! is_array($options)) {
            throw InvalidRequestOptions::setting($provider, $options);
        }

        $checked = [];

        foreach ($options as $name => $value) {
            if (! is_string($name) || $name === '') {
                throw InvalidRequestOptions::unnamed($provider, $name);
            }

            if (self::isReadByTheClient($name)) {
                throw InvalidRequestOptions::readByTheClient($provider, $name);
            }

            $checked[$name] = $value;
        }

        return $checked;
    }

    /**
     * Whether the HTTP client reads an option of this name: a request option Guzzle declares, one of
     * the names it or Laravel's client read beside those, or a name that begins with an underscore,
     * as the marks do that Guzzle keeps on a request while it sends it.
     */
    private static function isReadByTheClient(string $name): bool
    {
        return str_starts_with($name, '_')
            || in_array($name, self::READ_BY_THE_CLIENT, true)
            || in_array($name, new ReflectionClass(RequestOptions::class)->getConstants(), true);
    }
}
