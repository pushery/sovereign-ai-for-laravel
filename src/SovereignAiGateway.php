<?php

declare(strict_types=1);

namespace Pushery\SovereignAi;

use Illuminate\Http\UploadedFile;
use Laravel\Ai\Contracts\Files\TranscribableAudio;
use Laravel\Ai\Contracts\Gateway\ImageGateway;
use Laravel\Ai\Contracts\Providers\EmbeddingProvider;
use Laravel\Ai\Contracts\Providers\ImageProvider;
use Laravel\Ai\Contracts\Providers\TranscriptionProvider;
use Laravel\Ai\Exceptions\AiException;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Gateway\OpenAiCompatible\OpenAiCompatibleGateway;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Usage;
use Laravel\Ai\Responses\EmbeddingsResponse;
use Laravel\Ai\Responses\TranscriptionResponse;
use Override;
use Pushery\SovereignAi\Concerns\CarriesThoughtSignatures;
use Pushery\SovereignAi\Concerns\HoldsRequests;
use Pushery\SovereignAi\Exceptions\EndpointNotAllowed;
use Pushery\SovereignAi\Exceptions\UnsupportedCapability;
use Pushery\SovereignAi\Google\ImageRequests;
use Pushery\SovereignAi\Google\Location;
use Pushery\SovereignAi\Google\SizedImageResponse;

/**
 * `laravel/ai`'s OpenAI-compatible gateway for text, streamed text, embeddings and transcription,
 * with the checks of HoldsRequests around every request, and the thought signature of a tool call
 * carried back to Google by CarriesThoughtSignatures.
 *
 * Google answers neither embeddings nor images at its OpenAI-compatible endpoint, so a provider of
 * Google asks its own API for them, at the location and in the project its URL names.
 */
final class SovereignAiGateway extends OpenAiCompatibleGateway implements ImageGateway
{
    use CarriesThoughtSignatures;
    use HoldsRequests;

    /**
     * The models of Google that take more than one text in a request, with how many. Every other
     * model takes one, as `gemini-embedding-001` does.
     */
    private const array GOOGLE_TEXTS_PER_REQUEST = [
        'text-embedding-005' => 5,
        'text-multilingual-embedding-002' => 5,
    ];

    /**
     * The models of Google that embed through `embedContent`. Google answers `predict` for them
     * with a 400, and it embeds every part of one request into a single vector.
     */
    private const array GOOGLE_EMBED_CONTENT = ['gemini-embedding-2'];

    /**
     * The seconds an image waits where its call names no timeout, as in `laravel/ai`. The timeout of
     * the provider's entry is for a request `laravel/ai` sends without one, and too short for an image.
     */
    private const int IMAGE_TIMEOUT = 120;

    /**
     * A provider of Google sends each text to `predict` on the model at its location, with
     * `autoTruncate` off, so a text too long for the model ends in an error instead of a vector of
     * its first part, or to `embedContent` for the models that take only that. The usage adds the
     * tokens Google counts for each text.
     *
     * @param  array<int, string>  $inputs
     * @param  array<string, mixed>  $providerOptions  `task_type` names the task Google tunes a vector for, such as `RETRIEVAL_DOCUMENT`
     *
     * @throws EndpointNotAllowed
     */
    #[Override]
    public function generateEmbeddings(
        EmbeddingProvider $provider,
        string $model,
        array $inputs,
        int $dimensions,
        int $timeout = 30,
        array $providerOptions = [],
    ): EmbeddingsResponse {
        if (! $provider instanceof SovereignAiProvider || $provider->cloud() !== Cloud::Google) {
            return parent::generateEmbeddings($provider, $model, $inputs, $dimensions, $timeout, $providerOptions);
        }

        $url = $provider->additionalConfiguration()['url'] ?? null;
        $place = Location::ofOpenAiUrl($url) ?? throw EndpointNotAllowed::url($provider->name(), Cloud::Google, $url);

        if (in_array($model, self::GOOGLE_EMBED_CONTENT, true)) {
            return $this->embedContent($provider, $place, $model, $inputs, $dimensions, $timeout, $providerOptions);
        }

        $predict = $place['location']->projectUrl($place['project']).'/publishers/google/models/'.rawurlencode($model).':predict';
        $taskType = is_string($providerOptions['task_type'] ?? null) ? $providerOptions['task_type'] : null;
        $parameters = ['autoTruncate' => false] + ($dimensions > 0 ? ['outputDimensionality' => $dimensions] : []);

        $vectors = [];
        $tokens = 0;

        foreach (array_chunk(array_values($inputs), self::GOOGLE_TEXTS_PER_REQUEST[$model] ?? 1) as $texts) {
            $instances = array_map(
                static fn (string $text): array => $taskType === null ? ['content' => $text] : ['content' => $text, 'task_type' => $taskType],
                $texts,
            );

            $response = $this->withErrorHandling(
                $provider->name(),
                fn () => $this->client($provider, $timeout)->post($predict, ['instances' => $instances, 'parameters' => $parameters]),
            );

            $predictions = $response->json('predictions');

            if (! is_array($predictions) || count($predictions) !== count($texts)) {
                throw new AiException('Google Cloud Error: [invalid_response] The response did not contain the expected number of embeddings.');
            }

            foreach ($predictions as $prediction) {
                $embedding = is_array($prediction) && is_array($prediction['embeddings'] ?? null) ? $prediction['embeddings'] : [];
                $values = $embedding['values'] ?? null;

                if (! is_array($values) || $values === [] || array_filter($values, is_numeric(...)) !== $values) {
                    throw new AiException('Google Cloud Error: [invalid_response] The response contained an invalid embedding vector.');
                }

                $vectors[] = array_map(floatval(...), array_values($values));
                $count = is_array($embedding['statistics'] ?? null) ? ($embedding['statistics']['token_count'] ?? 0) : 0;
                $tokens += is_numeric($count) ? (int) $count : 0;
            }
        }

        return new EmbeddingsResponse($vectors, new Usage($tokens), new Meta($provider->name(), $model));
    }

    /**
     * Each text to `embedContent` on the model at its location, one text a request. These models
     * take neither a task type nor `autoTruncate`: Google cuts a text longer than the model takes
     * and says so in `truncated`, and such a text ends in an error instead of a vector of its
     * first part, as it does at `predict`.
     *
     * @param  array{location: Location, project: string}  $place
     * @param  array<int, string>  $inputs
     * @param  array<string, mixed>  $providerOptions
     */
    private function embedContent(
        SovereignAiProvider $provider,
        array $place,
        string $model,
        array $inputs,
        int $dimensions,
        int $timeout,
        array $providerOptions,
    ): EmbeddingsResponse {
        if (($providerOptions['task_type'] ?? null) !== null) {
            throw UnsupportedCapability::taskType(Cloud::Google, $model);
        }

        $embed = $place['location']->projectUrl($place['project']).'/publishers/google/models/'.rawurlencode($model).':embedContent';
        $config = $dimensions > 0 ? ['embedContentConfig' => ['outputDimensionality' => $dimensions]] : [];

        $vectors = [];
        $tokens = 0;

        foreach (array_values($inputs) as $text) {
            $response = $this->withErrorHandling(
                $provider->name(),
                fn () => $this->client($provider, $timeout)->post($embed, ['content' => ['parts' => [['text' => $text]]]] + $config),
            );

            if ($response->json('truncated') === true) {
                throw new AiException('Google Cloud Error: [truncated] The text is longer than the model takes, so it was not embedded.');
            }

            $values = $response->json('embedding.values');

            if (! is_array($values) || $values === [] || array_filter($values, is_numeric(...)) !== $values) {
                throw new AiException('Google Cloud Error: [invalid_response] The response contained an invalid embedding vector.');
            }

            $vectors[] = array_map(floatval(...), array_values($values));
            $count = $response->json('usageMetadata.promptTokenCount');
            $tokens += is_numeric($count) ? (int) $count : 0;
        }

        return new EmbeddingsResponse($vectors, new Usage($tokens), new Meta($provider->name(), $model));
    }

    /**
     * A provider of Google sends an image to `generateContent` on the model at its location. The whole
     * body stands before the client is asked for, since the client signs in, so an option, a size or
     * a reference image the package refuses ends the call before a token is fetched.
     *
     * @param  array<Image|UploadedFile>  $attachments
     * @param  array<string, mixed>  $providerOptions  `image_size` names one of the sizes of Google, before the quality
     *
     * @throws EndpointNotAllowed
     * @throws UnsupportedCapability
     */
    #[Override]
    public function generateImage(
        ImageProvider $provider,
        string $model,
        string $prompt,
        array $attachments = [],
        ?string $size = null,
        ?string $quality = null,
        ?int $timeout = null,
        array $providerOptions = [],
    ): SizedImageResponse {
        if (! $provider instanceof SovereignAiProvider || $provider->cloud() !== Cloud::Google) {
            throw UnsupportedCapability::images($provider instanceof SovereignAiProvider ? $provider->cloud()->label() : $provider->name());
        }

        $url = $provider->additionalConfiguration()['url'] ?? null;
        $place = Location::ofOpenAiUrl($url) ?? throw EndpointNotAllowed::url($provider->name(), Cloud::Google, $url);

        $defaults = $provider->defaultImageOptions($size, $quality);
        $imageSize = ImageRequests::size($providerOptions, $defaults['image_size']);
        $body = ImageRequests::body($prompt, $attachments, $imageSize, $defaults['aspect_ratio'], $provider->name());
        $generate = $place['location']->projectUrl($place['project']).'/publishers/google/models/'.rawurlencode($model).':generateContent';

        $response = $this->withErrorHandling(
            $provider->name(),
            fn () => $this->client($provider, $timeout ?? self::IMAGE_TIMEOUT)->post($generate, $body),
        );

        $answer = new SizedImageResponse(
            ImageRequests::images($response),
            ImageRequests::usage($response),
            new Meta($provider->name(), $model),
            $imageSize,
            $defaults['aspect_ratio'],
        );
        $answer->withRawResponse($response);

        return $answer;
    }

    /**
     * Google and Hetzner offer no transcription at their OpenAI-compatible endpoints, so a provider
     * of either refuses one before anything is sent.
     *
     * @param  array<string, mixed>  $providerOptions
     */
    #[Override]
    public function generateTranscription(
        TranscriptionProvider $provider,
        string $model,
        TranscribableAudio $audio,
        ?string $language = null,
        bool $diarize = false,
        int $timeout = 30,
        array $providerOptions = [],
    ): TranscriptionResponse {
        if ($provider instanceof SovereignAiProvider && in_array($provider->cloud(), [Cloud::Google, Cloud::Hetzner], true)) {
            throw UnsupportedCapability::transcription($provider->cloud());
        }

        return parent::generateTranscription($provider, $model, $audio, $language, $diarize, $timeout, $providerOptions);
    }
}
