<?php

declare(strict_types=1);

namespace Pushery\SovereignAi\Google;

use Laravel\Ai\Responses\Data\GeneratedImage;
use Laravel\Ai\Responses\Data\ImageUsage;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\ImageResponse;

/**
 * The images of Google with the size and the aspect ratio they were asked for. Google bills an image
 * by its model and its size, so an application that charges for one reads both here, the model in
 * `meta`, and the number of images from `count()`.
 */
final class SizedImageResponse extends ImageResponse
{
    /**
     * @param  list<GeneratedImage>  $images
     * @param  string  $imageSize  `512`, `1K`, `2K` or `4K`
     * @param  string|null  $aspectRatio  the aspect ratio of the request, such as `4:1`, or null where it named none
     */
    public function __construct(
        array $images,
        ImageUsage $usage,
        Meta $meta,
        public readonly string $imageSize,
        public readonly ?string $aspectRatio,
    ) {
        parent::__construct(collect($images), $usage, $meta);
    }
}
