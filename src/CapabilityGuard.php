<?php

declare(strict_types=1);

namespace Pushery\SovereignAi;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\UploadedFile;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasSkills;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Events\GeneratingEmbeddings;
use Laravel\Ai\Events\GeneratingImage;
use Laravel\Ai\Events\PromptingAgent;
use Laravel\Ai\Events\StartingStep;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;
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
 * prompted or streamed, each step of its run, embeddings generated and an image generated. An
 * exception thrown here ends the call there, and the request it was asked about is not sent. A
 * provider of another driver is left alone.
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

        $agent = $event->prompt->agent;
        $catalog = $this->holdModel($provider, $event->prompt->model, $agent);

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
     * A step of a run with the model and the messages it goes out with. A middleware of the agent
     * runs before each step and can name another model than the prompt did, so the model of the step
     * is held as well. The messages hold the whole conversation, so an image from an earlier prompt
     * counts as much as one beside this prompt. The event names no tools, so tools are held to the
     * model of the prompt alone.
     *
     * @throws EndpointNotAllowed
     * @throws UnsupportedCapability
     */
    public function step(StartingStep $event): void
    {
        if (! $event->provider instanceof SovereignAiProvider) {
            return;
        }

        $catalog = $this->holdModel($event->provider, $event->model, $event->agent);

        if ($this->carryAnImage($event->messages)) {
            $catalog->assertSupports($event->model, Capability::ImageInput);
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

    /**
     * An image goes to Google alone, whatever the catalog of another cloud says of a model.
     *
     * @throws EndpointNotAllowed
     * @throws UnsupportedCapability
     */
    public function imaging(GeneratingImage $event): void
    {
        if (! $event->provider instanceof SovereignAiProvider) {
            return;
        }

        $location = $event->provider->location() ?? throw UnsupportedCapability::images($event->provider->cloud()->label());
        $catalog = Catalog::for($event->provider->cloud(), $this->config);

        $catalog->assertServedAt($event->model, $location);
        $catalog->assertSupports($event->model, Capability::ImageOutput);
    }

    /**
     * Refuse a model that is not served at the location the provider sends to, and one without
     * structured output for an agent with a schema. Answers the catalog the model was held to.
     *
     * @throws EndpointNotAllowed
     * @throws UnsupportedCapability
     */
    private function holdModel(SovereignAiProvider $provider, string $model, Agent $agent): Catalog
    {
        $catalog = Catalog::for($provider->cloud(), $this->config);
        $location = $provider->location();

        // Every request to Google, plain text included: where Google processes it depends on the
        // model and the location.
        if ($location instanceof Location) {
            $catalog->assertServedAt($model, $location);
        }

        if ($agent instanceof HasStructuredOutput) {
            $catalog->assertSupports($model, Capability::StructuredOutput);
        }

        return $catalog;
    }

    /**
     * Whether one of the messages holds an image, in one of the classes `laravel/ai` has for it or as
     * an upload whose media type names one.
     *
     * @param  array<Message>  $messages
     */
    private function carryAnImage(array $messages): bool
    {
        foreach ($messages as $message) {
            foreach ($message instanceof UserMessage ? $message->attachments : [] as $attachment) {
                if ($attachment instanceof Image || ($attachment instanceof UploadedFile && str_starts_with($attachment->getClientMimeType(), 'image/'))) {
                    return true;
                }
            }
        }

        return false;
    }
}
