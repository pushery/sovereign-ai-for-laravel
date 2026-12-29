<?php

declare(strict_types=1);

namespace Pushery\SovereignAi\Concerns;

use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Providers\Provider;
use Override;
use Pushery\SovereignAi\Cloud;
use Pushery\SovereignAi\Exceptions\EndpointNotAllowed;
use Pushery\SovereignAi\Exceptions\InvalidRequestOptions;
use Pushery\SovereignAi\Exceptions\ProviderRequestFailed;
use Pushery\SovereignAi\Exceptions\UnsupportedCapability;
use Pushery\SovereignAi\ProviderOptions;
use Pushery\SovereignAi\SovereignAiProvider;

/**
 * The checks around every request of a `laravel/ai` gateway: the base URL is one of the cloud's
 * endpoints, a redirect is not followed, an error the gateway passes on as a bare HTTP exception
 * names the provider and its cause, and a token of Hetzner at its spending limit fails over at
 * once. A request `laravel/ai` sends without a timeout waits as long as its provider's entry says;
 * one that carries a timeout keeps it. Every request carries the request options of its provider's
 * entry, for a middleware of the application to read.
 *
 * Every request of an OpenAI-compatible gateway gets its client from client(), takes its base URL
 * from baseUrl() and runs inside withErrorHandling(), whose retry and failover read the statuses of
 * an overloaded cloud from overloadedStatusCodes() and the codes of an exhausted balance from
 * insufficientCreditCodes(), so these methods are where it is held.
 */
trait HoldsRequests
{
    /**
     * A 307 or a 308 keeps the method and the body, so a followed redirect would send the prompt to
     * whatever address its `Location` names. The client follows none, and the redirect itself ends
     * the request as an error that withErrorHandling() names, because `laravel/ai` would otherwise
     * read its body as the cloud's answer.
     *
     * The request options of the provider's entry go onto the client before the settings of the
     * package. They are checked here as at the boot, since the configuration can change after it,
     * so an entry that gained an option the HTTP client reads itself is refused before anything is
     * sent.
     *
     * @throws InvalidRequestOptions
     */
    #[Override]
    protected function client(Provider $provider, ?int $timeout = null): PendingRequest
    {
        $configuration = $provider->additionalConfiguration();
        $configured = $configuration['timeout'] ?? null;
        $options = ProviderOptions::of($provider->name(), $configuration['options'] ?? null);

        $client = parent::client($provider, $timeout ?? (is_int($configured) && $configured >= 1 ? $configured : null))
            ->withOptions($options)
            ->withoutRedirecting()
            ->afterResponse(static function (Response $response): Response {
                if ($response->redirect()) {
                    throw new RequestException($response);
                }

                return $response;
            });

        if ($provider instanceof SovereignAiProvider && $provider->cloud() === Cloud::Google) {
            $client->beforeSending(static function (Request $request): void {
                self::holdToTheCommitment($request);
            });
        }

        if ($provider instanceof SovereignAiProvider && $provider->cloud() === Cloud::Melious) {
            $client->beforeSending(static function (Request $request): void {
                self::refusePlatformTools($request);
            });
        }

        if ($provider instanceof SovereignAiProvider && $provider->cloud() === Cloud::Hetzner) {
            $name = $provider->name();

            $client->afterResponse(static function (Response $response) use ($name): Response {
                self::failOverAtTheSpendingLimit($name, $response);

                return $response;
            });
        }

        return $client;
    }

    /**
     * Hetzner answers a token that reached its monthly spending limit with 429 and the text
     * `ResourceExhausted - token limit exceeded`, as it answers a throttle with 429 and
     * `ResourceExhausted - rate limit exceeded`. No retry gets past the limit before it is raised or
     * the month ends, so the request ends in the exception `laravel/ai` fails over on at once, rather
     * than in a rate limit it retries. Only the body of a 429 is read, so a streamed answer is left
     * to its reader.
     *
     * @throws InsufficientCreditsException
     */
    private static function failOverAtTheSpendingLimit(string $provider, Response $response): void
    {
        if ($response->status() === 429 && str_contains($response->body(), 'token limit exceeded')) {
            throw InsufficientCreditsException::forProvider($provider, 429, new RequestException($response));
        }
    }

    /**
     * Refuse a request whose body names another model than the one it was built for, which is the one
     * the catalog was asked about. `laravel/ai` merges the provider options of an agent into the body
     * last, so a `model` among them would replace it.
     *
     * @param  array<array-key, mixed>  $body
     *
     * @throws UnsupportedCapability
     */
    private static function holdToTheModel(Provider $provider, string $model, array $body): void
    {
        $named = $body['model'] ?? null;

        if ($provider instanceof SovereignAiProvider && $named !== $model) {
            throw UnsupportedCapability::anotherModel($provider->cloud(), $model, is_string($named) ? $named : get_debug_type($named));
        }
    }

    /**
     * Refuse a request to Melious that switches on a tool of the Melious platform: a slug in
     * `tools`, such as web-search or scrape-url, or `web_search_options`. Such a tool searches or
     * fetches the open web through services of its own, and the answer carries what it found. Only
     * a function the application runs passes. Read from the body about to be sent, so it holds
     * whichever option or tool put it there.
     *
     * @throws UnsupportedCapability
     */
    private static function refusePlatformTools(Request $request): void
    {
        $body = json_decode($request->body(), true);
        $body = is_array($body) ? $body : [];

        if (array_key_exists('web_search_options', $body)) {
            throw UnsupportedCapability::platformTool(Cloud::Melious, 'web_search_options');
        }

        foreach (is_array($body['tools'] ?? null) ? $body['tools'] : [] as $tool) {
            if (is_array($tool) && ($tool['type'] ?? null) === 'function') {
                continue;
            }

            $type = is_array($tool) ? ($tool['type'] ?? null) : $tool;

            throw UnsupportedCapability::platformTool(Cloud::Melious, is_string($type) ? $type : get_debug_type($type));
        }
    }

    /**
     * Refuse a request to Google that carries what Google does not say it processes in the European
     * Union: `extra_body`, where its own settings such as grounding with Google Search go,
     * `web_search_options`, and a tool of another type than a function the application runs. Read
     * from the body about to be sent, so it holds whichever option or tool put it there.
     *
     * @throws UnsupportedCapability
     */
    private static function holdToTheCommitment(Request $request): void
    {
        $body = json_decode($request->body(), true);
        $body = is_array($body) ? $body : [];

        foreach (['extra_body', 'web_search_options'] as $key) {
            if (array_key_exists($key, $body)) {
                throw UnsupportedCapability::outsideTheCommitment(Cloud::Google, "[{$key}]");
            }
        }

        foreach (is_array($body['tools'] ?? null) ? $body['tools'] : [] as $tool) {
            $type = is_array($tool) ? ($tool['type'] ?? null) : null;

            if ($type !== 'function') {
                throw UnsupportedCapability::outsideTheCommitment(Cloud::Google, sprintf('a tool of the type [%s]', is_string($type) ? $type : get_debug_type($type)));
            }
        }
    }

    /**
     * @throws EndpointNotAllowed
     */
    #[Override]
    protected function baseUrl(Provider $provider): string
    {
        $url = parent::baseUrl($provider);

        if ($provider instanceof SovereignAiProvider && ! $provider->cloud()->allows($url)) {
            throw EndpointNotAllowed::url($provider->name(), $provider->cloud(), $url);
        }

        return $url;
    }

    /**
     * An error `laravel/ai` passes on as a bare HTTP exception, after its own retry and its own
     * exceptions for a rate limit, an exhausted quota and an overload, names the provider, the
     * status and its cause.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return mixed what the callback returns, of whatever type the caller's callback gives
     *
     * @phpstan-return T
     */
    #[Override]
    protected function withErrorHandling(string $providerName, Closure $callback): mixed
    {
        try {
            return parent::withErrorHandling($providerName, $callback);
        } catch (RequestException $exception) {
            throw ProviderRequestFailed::from($providerName, $exception);
        }
    }

    /**
     * IONOS answers an exhausted capacity with 529, a status `laravel/ai` does not count among the
     * overloaded ones. Counted here, a 529 is retried after a short `Retry-After` and otherwise
     * becomes the exception `laravel/ai` fails over on, as a 503 does.
     *
     * @return list<int>
     */
    #[Override]
    protected function overloadedStatusCodes(): array
    {
        return [529, ...parent::overloadedStatusCodes()];
    }

    /**
     * Melious answers an account without balance with 429, the type `billing_error` and the code
     * `billing_insufficient_balance` or `insufficient_quota`, which is no throttle. Counted here, it
     * becomes the exception `laravel/ai` fails over on at once, rather than a rate limit it retries.
     *
     * @return list<string>
     */
    #[Override]
    protected function insufficientCreditCodes(): array
    {
        return ['billing_insufficient_balance', 'billing_error', ...parent::insufficientCreditCodes()];
    }
}
