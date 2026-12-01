<?php

declare(strict_types=1);

namespace Pushery\SovereignAi\Exceptions;

use InvalidArgumentException;
use Pushery\SovereignAi\Cloud;
use Pushery\SovereignAi\Google\Location;

/**
 * A provider of this package was configured in a way that could send a request somewhere other
 * than its cloud's endpoints.
 */
final class EndpointNotAllowed extends InvalidArgumentException
{
    /**
     * @param  mixed  $url  the URL as the configuration holds it, which a host may write as any type
     */
    public static function url(string $provider, Cloud $cloud, mixed $url): self
    {
        return new self(sprintf(
            'The AI provider [%s] points to [%s], which is not an endpoint of %s this package allows. Allowed: %s.',
            $provider,
            is_string($url) ? $url : get_debug_type($url),
            $cloud->label(),
            $cloud === Cloud::Google
                ? 'https://<host>/v1/projects/<project>/locations/<location>/endpoints/openapi, at one of the locations '.self::locations().' on its own host'
                : implode(', ', $cloud->endpoints()),
        ));
    }

    /**
     * @param  mixed  $project  the project as the configuration holds it, which a host may write as any type
     */
    public static function googleProject(mixed $project): self
    {
        return new self(sprintf(
            'The setting [sovereign-ai.google.project] is [%s], which is not the id of a Google Cloud project: six to thirty lowercase letters, digits and hyphens, starting with a letter.',
            is_string($project) ? $project : get_debug_type($project),
        ));
    }

    /**
     * @param  mixed  $location  the location as the configuration holds it, which a host may write as any type
     */
    public static function googleLocation(mixed $location): self
    {
        return new self(sprintf(
            'The setting [sovereign-ai.google.location] is [%s], which is not a location of Google in the European Union this package allows. Allowed: %s. The global endpoint, London and Zurich are not among them.',
            is_string($location) ? $location : get_debug_type($location),
            self::locations(),
        ));
    }

    private static function locations(): string
    {
        return implode(', ', array_map(static fn (Location $location): string => $location->value, Location::cases()));
    }

    /**
     * @param  mixed  $driver  the driver as the configuration holds it, which a host may write as any type
     */
    public static function driver(Cloud $cloud, mixed $driver): self
    {
        return new self(sprintf(
            'The AI provider [%s] uses the driver [%s], and with this package installed the name belongs to %s. Set its driver to [%s], or leave the name to this package by removing the entry from config/ai.php.',
            $cloud->value,
            is_string($driver) ? $driver : get_debug_type($driver),
            $cloud->label(),
            $cloud->value,
        ));
    }

    /**
     * @param  mixed  $name  the entry of the register list as the configuration holds it, which a host may write as any type
     */
    public static function unknownCloud(mixed $name): self
    {
        return new self(sprintf(
            'The setting [sovereign-ai.providers.register] names [%s], which is not a cloud this package knows. Known: %s.',
            is_string($name) ? $name : get_debug_type($name),
            implode(', ', array_map(static fn (Cloud $cloud): string => $cloud->value, Cloud::cases())),
        ));
    }
}
