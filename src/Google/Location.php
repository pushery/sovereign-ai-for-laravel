<?php

declare(strict_types=1);

namespace Pushery\SovereignAi\Google;

/**
 * The places in the European Union where Google Cloud serves Gemini through an endpoint of its own.
 *
 * `eu` is the multi-region, served from `aiplatform.eu.rep.googleapis.com`. Every other case is a
 * single region with a host of its own. The global endpoint is no case, because Google says a
 * request there may be processed in any of its locations around the world, and neither are London
 * (`europe-west2`) and Zurich (`europe-west6`), which lie outside the Union.
 */
enum Location: string
{
    case Eu = 'eu';
    case Belgium = 'europe-west1';
    case Germany = 'europe-west3';
    case Netherlands = 'europe-west4';
    case Italy = 'europe-west8';
    case France = 'europe-west9';
    case Finland = 'europe-north1';
    case Poland = 'europe-central2';
    case Spain = 'europe-southwest1';

    /**
     * The form a Google Cloud project id takes: six to thirty lowercase letters, digits and
     * hyphens, starting with a letter and ending with a letter or a digit.
     */
    public const string PROJECT = '[a-z][a-z0-9-]{4,28}[a-z0-9]';

    /**
     * The host a request for this location goes to.
     */
    public function host(): string
    {
        return $this === self::Eu ? 'aiplatform.eu.rep.googleapis.com' : "{$this->value}-aiplatform.googleapis.com";
    }

    /**
     * The URL every path of a project at this location starts with.
     */
    public function projectUrl(string $project): string
    {
        return "https://{$this->host()}/v1/projects/{$project}/locations/{$this->value}";
    }

    /**
     * The base URL of the OpenAI-compatible endpoint of a project at this location.
     */
    public function openAiUrl(string $project): string
    {
        return $this->projectUrl($project).'/endpoints/openapi';
    }

    /**
     * The location and the project a base URL of the OpenAI-compatible endpoint names, or null
     * where the URL is no such URL of a location in the Union: another host, a location whose host
     * is not the one the URL names, or a project id of another form. A trailing slash makes no
     * difference, as `laravel/ai` strips it before it builds a request.
     *
     * @param  mixed  $url  the URL as the configuration holds it, which a host may write as any type
     * @return array{location: self, project: string}|null
     */
    public static function ofOpenAiUrl(mixed $url): ?array
    {
        $pattern = '~^https://([a-z0-9.-]+)/v1/projects/('.self::PROJECT.')/locations/([a-z0-9-]+)/endpoints/openapi$~D';

        if (! is_string($url) || preg_match($pattern, rtrim($url, '/'), $match) !== 1) {
            return null;
        }

        $location = self::tryFrom($match[3]);

        return $location instanceof self && $location->host() === $match[1]
            ? ['location' => $location, 'project' => $match[2]]
            : null;
    }

    /**
     * Whether a value is a project id of the form Google gives them.
     *
     * @param  mixed  $project  the id as the configuration holds it, which a host may write as any type
     */
    public static function isProject(mixed $project): bool
    {
        return is_string($project) && preg_match('~^'.self::PROJECT.'$~D', $project) === 1;
    }
}
