<?php

declare(strict_types=1);

namespace Pushery\SovereignAi;

use Illuminate\Contracts\Config\Repository;
use Laravel\Ai\Contracts\HasSkills;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Events\GeneratingEmbeddings;
use Laravel\Ai\Events\PromptingAgent;
use Pushery\SovereignAi\Catalog\Capability;
use Pushery\SovereignAi\Catalog\Catalog;
use Pushery\SovereignAi\Exceptions\EndpointNotAllowed;
use Pushery\SovereignAi\Exceptions\UnsupportedCapability;
use Pushery\SovereignAi\Google\Location;

/**
 * Refuses a request to one of the clouds whose model lacks what the request needs, before the
 * request is sent. A request to Google is refused as well where the catalog does not place its
 * model at the location the provider sends to.
 *
 * It listens to the events `laravel/ai` dispatches right before it builds a request: an agent
 * prompted or streamed, and embeddings generated. An exception thrown here ends the call there,
 * with nothing sent. A provider of another driver is left alone.
 */
final readonly class CapabilityGuard
{
    public function __construct(private Repository $config) {}

    /**
     * @throws EndpointNotAllowed
     * @throws UnsupportedCapability
     */
    public function prompting(PromptingAgent $event): void
    {
        $provider = $event->prompt->provider;

        if (! $provider instanceof SovereignAiProvider) {
            return;
        }

        $catalog = Catalog::for($provider->cloud(), $this->config);
        $location = $provider->location();

        // Every prompt to Google, plain text included: where Google processes it depends on the
        // model and the location.
        if ($location instanceof Location) {
            $catalog->assertServedAt($event->prompt->model, $location);
        }

        $agent = $event->prompt->agent;

        if ($agent instanceof HasStructuredOutput) {
            $catalog->assertSupports($event->prompt->model, Capability::StructuredOutput);
        }

        // The tools given for the run replace the ones the agent declares, as they do in
        // `laravel/ai`. An agent with at least one skill declares one more, the tool that loads a
        // skill.
        $runTools = $event->prompt->tools;

        if ($runTools !== null) {
            $sendsTools = $runTools !== [];
        } else {
            $sendsTools = ($agent instanceof HasTools && [...$agent->tools()] !== [])
                || ($agent instanceof HasSkills && [...$agent->skills()] !== []);
        }

        if ($sendsTools) {
            $catalog->assertSupports($event->prompt->model, Capability::Tools);
        }
    }

    /**
     * @throws UnsupportedCapability
     */
    public function embedding(GeneratingEmbeddings $event): void
    {
        if ($event->provider instanceof SovereignAiProvider) {
            $catalog = Catalog::for($event->provider->cloud(), $this->config);
            $location = $event->provider->location();

            if ($location instanceof Location) {
                $catalog->assertServedAt($event->model, $location);
            }

            $catalog->assertSupports($event->model, Capability::Embeddings);
        }
    }
}
