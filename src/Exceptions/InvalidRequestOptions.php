<?php

declare(strict_types=1);

namespace Pushery\SovereignAi\Exceptions;

use InvalidArgumentException;

/**
 * The request options of a provider's entry cannot be handed to its requests: they are not a name of
 * the application's own for each value, or they name an option the HTTP client reads itself.
 */
final class InvalidRequestOptions extends InvalidArgumentException
{
    /**
     * @param  mixed  $value  the options as the entry holds them, which a host may write as any type
     */
    public static function setting(string $provider, mixed $value): self
    {
        return new self(sprintf(
            'The options of the AI provider [%s] are [%s], where they take names of the application\'s own, each with its value.',
            $provider,
            get_debug_type($value),
        ));
    }

    public static function unnamed(string $provider, int|string $key): self
    {
        return new self(sprintf(
            'The options of the AI provider [%s] hold a value under %s, where each value takes a name of the application\'s own.',
            $provider,
            $key === '' ? 'an empty name' : "the key [{$key}]",
        ));
    }

    public static function readByTheClient(string $provider, string $name): self
    {
        return new self(sprintf(
            'The options of the AI provider [%s] name [%s], an option the HTTP client reads itself, which could change where a request goes, what it sends or how its answer is read. Name options of the application\'s own, which every request of the provider carries for a middleware to read.',
            $provider,
            $name,
        ));
    }
}
