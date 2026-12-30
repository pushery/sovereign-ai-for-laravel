<?php

declare(strict_types=1);

namespace Pushery\SovereignAi;

use Illuminate\Contracts\Events\Dispatcher;
use InvalidArgumentException;
use Laravel\Ai\Contracts\Gateway\ClassificationGateway;
use Laravel\Ai\Contracts\Gateway\EmbeddingGateway;
use Laravel\Ai\Contracts\Gateway\ImageGateway;
use Laravel\Ai\Contracts\Gateway\StepTextGateway;
use Laravel\Ai\Contracts\Gateway\TranscriptionGateway;
use Laravel\Ai\Contracts\Providers\ImageProvider;
use Laravel\Ai\Providers\Concerns\GeneratesImages;
use Laravel\Ai\Providers\Concerns\HasImageGateway;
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
 * fetched through AccessTokens, and sends from the location its URL names. It is the only one that
 * generates images; a provider of another cloud refuses one before anything is sent.
 */
final class SovereignAiProvider extends OpenAiCompatibleProvider implements ImageProvider
{
    use GeneratesImages;
    use HasImageGateway;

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
    public function imageGateway(): ImageGateway
    {
        return $this->imageGateway ??= new SovereignAiGateway($this->events);
    }

    /**
     * An image without a model asks for this one before anything else, so a cloud other than Google
     * refuses it here.
     *
     * @throws UnsupportedCapability
     */
    #[Override]
    public function defaultImageModel(): string
    {
        if ($this->cloud() !== Cloud::Google) {
            throw UnsupportedCapability::images($this->cloud()->label());
        }

        $models = $this->config['models'] ?? null;
        $image = is_array($models) ? ($models['image'] ?? null) : null;
        $model = is_array($image) ? ($image['default'] ?? null) : null;

        return is_string($model) && $model !== '' ? $model : throw new InvalidArgumentException(
            "The provider [{$this->name()}] has no default image model. Set [models.image.default] in its configuration or name a model.",
        );
    }

    /**
     * The size and the aspect ratio of an image, with the quality read as `laravel/ai`'s own provider
     * of Gemini reads it.
     *
     * @param  string|null  $quality  `low`, `medium` or `high`, or the size itself, as the provider of Gemini takes it
     * @return array{image_size: string, aspect_ratio: string|null}
     */
    #[Override]
    public function defaultImageOptions(?string $size = null, ?string $quality = null): array
    {
        return [
            'image_size' => match ($quality) {
                'medium', '2K' => '2K',
                'high', '4K' => '4K',
                default => '1K',
            },
            'aspect_ratio' => $size,
        ];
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
