<?php

declare(strict_types=1);

namespace Pushery\SovereignAi;

use Laravel\Ai\Contracts\Files\TranscribableAudio;
use Laravel\Ai\Contracts\Providers\EmbeddingProvider;
use Laravel\Ai\Contracts\Providers\TranscriptionProvider;
use Laravel\Ai\Exceptions\AiException;
use Laravel\Ai\Gateway\OpenAiCompatible\OpenAiCompatibleGateway;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Usage;
use Laravel\Ai\Responses\EmbeddingsResponse;
use Laravel\Ai\Responses\TranscriptionResponse;
use Override;
use Pushery\SovereignAi\Concerns\HoldsRequests;
use Pushery\SovereignAi\Exceptions\EndpointNotAllowed;
use Pushery\SovereignAi\Exceptions\UnsupportedCapability;
use Pushery\SovereignAi\Google\Location;

/**
 * `laravel/ai`'s OpenAI-compatible gateway for text, streamed text, embeddings and transcription,
 * with the checks of HoldsRequests around every request.
 *
 * Google answers no embeddings at its OpenAI-compatible endpoint, so a provider of Google asks
 * its own API for them, at the location and in the project its URL names.
 */
final class SovereignAiGateway extends OpenAiCompatibleGateway
{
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
     * A provider of Google sends each text to `predict` on the model at its location, with
     * `autoTruncate` off, so a text too long for the model ends in an error instead of a vector of
     * its first part. The usage adds the tokens Google counts for each text.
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
     * Google offers no transcription at its OpenAI-compatible endpoint, so a provider of Google
     * refuses one before anything is sent.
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
        if ($provider instanceof SovereignAiProvider && $provider->cloud() === Cloud::Google) {
            throw UnsupportedCapability::transcription(Cloud::Google);
        }

        return parent::generateTranscription($provider, $model, $audio, $language, $diarize, $timeout, $providerOptions);
    }
}
