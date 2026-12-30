<?php

declare(strict_types=1);

namespace Pushery\SovereignAi\Google;

use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Laravel\Ai\Exceptions\AiException;
use Laravel\Ai\Files\Base64Image;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Files\LocalImage;
use Laravel\Ai\Files\StoredImage;
use Laravel\Ai\Responses\Data\GeneratedImage;
use Laravel\Ai\Responses\Data\ImageUsage;
use Pushery\SovereignAi\Exceptions\UnsupportedCapability;

/**
 * What an image request to `generateContent` of Google carries, and what its answer holds.
 */
final class ImageRequests
{
    /**
     * The sizes Google offers. `quality` reaches all of them but `512`.
     */
    private const array SIZES = ['512', '1K', '2K', '4K'];

    /**
     * The size of the image: the one the provider options name, or the one its quality stands for.
     * Any other provider option is refused.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws UnsupportedCapability
     */
    public static function size(array $options, string $ofQuality): string
    {
        foreach (array_keys($options) as $option) {
            if ($option !== 'image_size') {
                throw UnsupportedCapability::imageOption((string) $option);
            }
        }

        $named = $options['image_size'] ?? $ofQuality;
        $size = is_int($named) ? (string) $named : $named;

        return is_string($size) && in_array($size, self::SIZES, true) ? $size : throw UnsupportedCapability::imageSize($named, self::SIZES);
    }

    /**
     * The body of the request: the prompt, then each reference image as its bytes.
     *
     * @param  array<Image|UploadedFile>  $references
     * @return array<string, mixed>
     *
     * @throws UnsupportedCapability
     */
    public static function body(string $prompt, array $references, string $size, ?string $aspectRatio, string $provider): array
    {
        return [
            'contents' => [[
                'role' => 'user',
                'parts' => [
                    ['text' => $prompt],
                    ...array_map(static fn (Image|UploadedFile $reference): array => ['inlineData' => self::inlineData($reference, $provider)], array_values($references)),
                ],
            ]],
            'generationConfig' => [
                'responseModalities' => ['IMAGE'],
                'imageConfig' => ($aspectRatio === null ? [] : ['aspectRatio' => $aspectRatio]) + ['imageSize' => $size],
            ],
        ];
    }

    /**
     * The images of every candidate. A part marked as a thought is a draft the model made on its way
     * and no result. An answer without an image is an error, so a caller that charges for an image
     * never takes an empty answer for one.
     *
     * @return non-empty-list<GeneratedImage>
     *
     * @throws AiException
     */
    public static function images(Response $response): array
    {
        $parts = $response->json('candidates.*.content.parts.*');
        $images = [];

        foreach (is_array($parts) ? $parts : [] as $part) {
            $image = is_array($part) && ($part['thought'] ?? false) !== true ? ($part['inlineData'] ?? null) : null;
            $data = is_array($image) ? ($image['data'] ?? null) : null;

            if (is_array($image) && is_string($data) && $data !== '') {
                $images[] = new GeneratedImage($data, is_string($image['mimeType'] ?? null) ? $image['mimeType'] : 'image/png');
            }
        }

        if ($images === []) {
            throw new AiException('Google Cloud Error: [no_image] The response contained no image, and Google named '.self::reason($response).'.');
        }

        return $images;
    }

    /**
     * The tokens Google counted, as `laravel/ai` reads those of Gemini: the tokens of the thoughts
     * stand outside the count of the candidates and are billed as output, so they are added to it.
     */
    public static function usage(Response $response): ImageUsage
    {
        $thoughts = self::tokens($response->json('usageMetadata.thoughtsTokenCount'));

        return new ImageUsage(
            inputTokens: self::tokens($response->json('usageMetadata.promptTokenCount')) ?? 0,
            outputTokens: (self::tokens($response->json('usageMetadata.candidatesTokenCount')) ?? 0) + ($thoughts ?? 0),
            cacheReadInputTokens: self::tokens($response->json('usageMetadata.cachedContentTokenCount')),
            reasoningTokens: $thoughts,
            imageInputTokens: self::imageTokens($response->json('usageMetadata.promptTokensDetails')),
            imageOutputTokens: self::imageTokens($response->json('usageMetadata.candidatesTokensDetails')),
        );
    }

    /**
     * A reference image with its media type. The package fetches no address and hands none to
     * Google, so an image by its URL or by its id at a provider is refused, and so is an upload that
     * is no image.
     *
     * @return array{mimeType: string, data: string}
     *
     * @throws UnsupportedCapability
     */
    private static function inlineData(Image|UploadedFile $reference, string $provider): array
    {
        if ($reference instanceof Image && ($options = $reference->providerOptions($provider)) !== []) {
            throw UnsupportedCapability::imageOption(array_key_first($options));
        }

        $image = match (true) {
            $reference instanceof Base64Image => ['mimeType' => $reference->mime ?? 'image/png', 'data' => $reference->base64],
            $reference instanceof LocalImage, $reference instanceof StoredImage => ['mimeType' => $reference->mimeType() ?? 'image/png', 'data' => base64_encode($reference->content())],
            $reference instanceof UploadedFile => ['mimeType' => $reference->getClientMimeType(), 'data' => base64_encode($reference->getContent())],
            default => throw UnsupportedCapability::referenceImage(class_basename($reference)),
        };

        return str_starts_with($image['mimeType'], 'image/') ? $image : throw UnsupportedCapability::referenceImage($image['mimeType']);
    }

    /**
     * Why Google sent no image: the reason it blocked the prompt for, or the one each candidate
     * finished with.
     */
    private static function reason(Response $response): string
    {
        $blocked = $response->json('promptFeedback.blockReason');

        if (is_string($blocked)) {
            return "blockReason [{$blocked}]";
        }

        $finished = $response->json('candidates.*.finishReason');
        $reasons = array_unique(array_filter(is_array($finished) ? $finished : [], is_string(...)));

        return $reasons === [] ? 'no reason' : 'finishReason ['.implode(', ', $reasons).']';
    }

    /**
     * @param  mixed  $count  a count as the answer holds it, or null where it names none
     */
    private static function tokens(mixed $count): ?int
    {
        return is_numeric($count) ? (int) $count : null;
    }

    /**
     * The tokens Google counted for images among the details of a count.
     *
     * @param  mixed  $details  a list of modalities with their tokens as the answer holds it, or null where it names none
     */
    private static function imageTokens(mixed $details): ?int
    {
        foreach (is_array($details) ? $details : [] as $detail) {
            $modality = is_array($detail) ? ($detail['modality'] ?? null) : null;

            if (is_array($detail) && is_string($modality) && strcasecmp($modality, 'IMAGE') === 0) {
                return self::tokens($detail['tokenCount'] ?? null);
            }
        }

        return null;
    }
}
