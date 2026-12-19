<?php

declare(strict_types=1);

namespace Pushery\SovereignAi;

use Illuminate\Contracts\Events\Dispatcher;
use Laravel\Ai\Contracts\Gateway\ClassificationGateway;
use Laravel\Ai\Contracts\Gateway\EmbeddingGateway;
use Laravel\Ai\Contracts\Gateway\StepTextGateway;
use Laravel\Ai\Contracts\Gateway\TranscriptionGateway;
use Laravel\Ai\Providers\OpenAiCompatibleProvider;
use Override;
use Pushery\SovereignAi\Exceptions\EndpointNotAllowed;
use Pushery\SovereignAi\Exceptions\InvalidCredentials;
use Pushery\SovereignAi\Exceptions\InvalidRequestOptions;
use Pushery\SovereignAi\Exceptions\UnsupportedCapability;
use Pushery\SovereignAi\Google\AccessTokens;
use Pushery\SovereignAi\Google\Location;
use Pushery\SovereignAi\Google\ServiceAccount;

/**
 * The provider behind the drivers of this package: `laravel/ai`'s OpenAI-compatible provider,
 * whose requests go through gateways that hold them to the cloud's endpoints and name the provider
 * in every error.
 *
 * A provider of Google signs in with an access token of its service account in place of a key,
 * fetched through AccessTokens, and sends from the location its URL names.
 */
final class SovereignAiProvider extends OpenAiCompatibleProvider
{
    /**
     * @param  array<array-key, mixed>  $config  the config of the provider, as laravel/ai hands it to its driver
     */
    public function __construct(array $config, Dispatcher $events, private readonly ?AccessTokens $tokens = null)
    {
        parent::__construct($config, $events);
    }

    /**
     * The cloud this provider sends to, read from its driver.
     */
    public function cloud(): Cloud
    {
        return Cloud::from($this->driver());
    }

    /**
     * The location in the European Union a provider of Google sends to, read from its URL, or null
     * for a cloud that serves from one place.
     *
     * @throws EndpointNotAllowed
     */
    public function location(): ?Location
    {
        if ($this->cloud() !== Cloud::Google) {
            return null;
        }

        $url = $this->config['url'] ?? null;

        return Location::ofOpenAiUrl($url)['location'] ?? throw EndpointNotAllowed::url($this->name(), Cloud::Google, $url);
    }

    /**
     * A provider of Google answers with an access token of its service account, which every request
     * carries as its bearer token, as a key does for the other clouds. The request for a new token
     * carries the request options of the provider's entry, as every request of the provider does.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidCredentials
     * @throws InvalidRequestOptions
     */
    #[Override]
    public function providerCredentials(): array
    {
        if ($this->cloud() !== Cloud::Google) {
            return parent::providerCredentials();
        }

        $tokens = $this->tokens ?? throw InvalidCredentials::file($this->config['credentials'] ?? null);

        return ['key' => $tokens->token(
            ServiceAccount::fromFile($this->config['credentials'] ?? null),
            ProviderOptions::of($this->name(), $this->config['options'] ?? null),
        )];
    }

    #[Override]
    public function textGateway(): StepTextGateway
    {
        return $this->textGateway ??= new SovereignAiGateway($this->events);
    }

    #[Override]
    public function embeddingGateway(): EmbeddingGateway
    {
        return $this->embeddingGateway ??= new SovereignAiGateway($this->events);
    }

    #[Override]
    public function transcriptionGateway(): TranscriptionGateway
    {
        return $this->transcriptionGateway ??= new SovereignAiGateway($this->events);
    }

    #[Override]
    public function classificationGateway(): ClassificationGateway
    {
        return $this->classificationGateway ??= new SovereignAiClassificationGateway($this->cloud());
    }

    /**
     * A classification without a model asks for this one before it reaches the gateway, and no
     * cloud of this package has a model to name for it, so it is refused here, before anything is
     * sent.
     */
    #[Override]
    public function defaultClassificationModel(): string
    {
        throw UnsupportedCapability::classification($this->cloud());
    }
}
