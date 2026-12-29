<?php

declare(strict_types=1);

namespace Pushery\SovereignAi\Exceptions;

use Laravel\Ai\Exceptions\AiException;
use Pushery\SovereignAi\Catalog\Capability;
use Pushery\SovereignAi\Catalog\Model;
use Pushery\SovereignAi\Cloud;
use Pushery\SovereignAi\Google\Location;

/**
 * A request needed something its model cannot do, and was not sent.
 */
final class UnsupportedCapability extends AiException
{
    public static function missing(Cloud $cloud, Model $model, Capability $capability): self
    {
        return new self(sprintf(
            'The model [%s] of %s does not support %s, so the request was not sent. Pick a model that does, or name what this one can do under [sovereign-ai.%s.catalog] if the catalog is out of date.',
            $model->id,
            $cloud->label(),
            $capability->label(),
            $cloud->value,
        ));
    }

    /**
     * No cloud gets a classification: `laravel/ai` sends one to the `decisions` endpoint of OpenAI,
     * which IONOS and Hetzner do not serve, and the package sends no request to the decision models
     * OVHcloud and Melious list.
     */
    public static function classification(Cloud $cloud): self
    {
        return new self(sprintf(
            'The package sends no classification to %s, so the request was not sent. Ask one of its text models for structured output instead.',
            $cloud->label(),
        ));
    }

    /**
     * A Gemini embedding model that takes no task type: Google reads the task from the start of
     * the text instead.
     */
    public static function taskType(Cloud $cloud, string $model): self
    {
        return new self(sprintf(
            'The model [%s] of %s takes no task type, so the request was not sent. Start the text with its task instead, such as [task: search result | query: ...].',
            $model,
            $cloud->label(),
        ));
    }

    public static function transcription(Cloud $cloud): self
    {
        return new self(sprintf(
            '%s offers no transcription through this package, so the request was not sent.',
            $cloud->label(),
        ));
    }

    /**
     * Google does not say that its processing stays in the European Union for what the request
     * carries: grounding with Google Search and other settings of its own travel there.
     */
    public static function outsideTheCommitment(Cloud $cloud, string $what): self
    {
        return new self(sprintf(
            'The request to %s carries %s, for which Google does not say that its processing stays in the European Union, so it was not sent.',
            $cloud->label(),
            $what,
        ));
    }

    /**
     * The provider options of an agent name a model the catalog was not asked about.
     */
    public static function anotherModel(Cloud $cloud, string $model, string $named): self
    {
        return new self(sprintf(
            'The provider options of the agent name the model [%s], where the request to %s was checked for [%s], so it was not sent. Take it out of the options and name it in the attribute #[Model] of the agent or as `model` of the prompt, and in a list of providers behind each of them.',
            $named,
            $cloud->label(),
            $model,
        ));
    }

    /**
     * A tool of the Melious platform searches or fetches the open web through services of its own.
     */
    public static function platformTool(Cloud $cloud, string $tool): self
    {
        return new self(sprintf(
            'The request to %s switches on the platform tool [%s], which searches or fetches the open web through services of its own, so it was not sent. Give the agent a tool it runs itself.',
            $cloud->label(),
            $tool,
        ));
    }

    /**
     * Google serves the model elsewhere, or does not say that its processing at the location stays
     * in the European Union.
     */
    public static function location(Cloud $cloud, Model $model, Location $location): self
    {
        return new self(sprintf(
            'The model [%s] of %s is not served at [%s] with its processing in the European Union, so the request was not sent. It is: %s.',
            $model->id,
            $cloud->label(),
            $location->value,
            implode(', ', array_map(static fn (Location $place): string => $place->value, $model->locations ?? [])),
        ));
    }

    /**
     * Where Google processes a request to a model the catalog does not name is not known, whatever
     * the request needs.
     */
    public static function unplacedModel(Cloud $cloud, string $model, Location $location): self
    {
        return new self(sprintf(
            'The model [%s] is not in the catalog of %s, so where its processing at [%s] happens is not known, and the request was not sent. Name its capabilities and its locations under [sovereign-ai.%s.catalog], or pick a model from the catalog.',
            $model,
            $cloud->label(),
            $location->value,
            $cloud->value,
        ));
    }

    public static function unknownModel(Cloud $cloud, string $model, Capability $capability): self
    {
        return new self(sprintf(
            'The model [%s] is not in the catalog of %s, and the request needs %s, so it was not sent. Name what the model can do under [sovereign-ai.%s.catalog], or pick a model from the catalog.',
            $model,
            $cloud->label(),
            $capability->label(),
            $cloud->value,
        ));
    }
}
