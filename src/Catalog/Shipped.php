<?php

declare(strict_types=1);

namespace Pushery\SovereignAi\Catalog;

use Pushery\SovereignAi\Cloud;
use Pushery\SovereignAi\Google\Location;

/**
 * The models the package knows, as the clouds' own documentation described them on the day in
 * RETRIEVED, OVHCLOUD_RETRIEVED, MELIOUS_RETRIEVED, GOOGLE_RETRIEVED and HETZNER_RETRIEVED, and
 * for images on the day in IMAGE_INPUT_RETRIEVED, for Melious on the day in MELIOUS_RETRIEVED. The
 * model that generates images was read on the day in IMAGE_OUTPUT_RETRIEVED. A capability is listed
 * only where that documentation states it for the model, and is left out where a request against the
 * cloud's API showed the model not doing what it states.
 *
 * IONOS states tool calls on each model page and structured output for no model in general ("Which
 * formats a model supports is model-specific"); its only example of a JSON schema is the one on the
 * page of Llama 3.3 70B. OVHcloud states both for every model in its catalog API, in
 * `response_format` and `function_calling`, and the list here holds the models that API marked as
 * available. OVHcloud states tool calls for `Olala-v1.0-summarise` as well, and it answered a
 * request with a tool without calling it, so the catalog holds structured output alone for it.
 * OVHcloud states structured output for `qwen3.6-35b-a3b` as well, and it answered most requests
 * against a schema with no JSON, so the catalog holds tool calls alone for it. The same holds for
 * `Qwen3.5-9B` and `qwen3-vl-30b-a3b`, which answered two requests against a schema in a row with
 * an empty object.
 * Melious lists its models on a public hub and states `json_schema` in the `_meta` of its model
 * list. Hetzner states tool calls and structured output for its chat completions and names no
 * model they leave out.
 *
 * Each cloud says in a place of its own which models take an image: IONOS under "Modalities" on each
 * model page, OVHcloud in `input_modality` of its catalog API, Melious in `input_modalities` of its
 * model list, Hetzner with the task "Vision" on its page of models, and Google under "Modalities" on
 * the page of each model.
 *
 * Beside the catalog, transcription() names the speech models of each cloud, imageReaders() the
 * models that write out the text of an image, guards() the guardrail models, and unusable() the
 * models a cloud lists that the package sends no request to, each with the reason. Together the
 * five name every model a cloud lists.
 */
final class Shipped
{
    /**
     * The day the documentation behind the models of IONOS was read.
     */
    public const string RETRIEVED = '2026-11-11';

    /**
     * The day the catalog API of OVHcloud was read.
     */
    public const string OVHCLOUD_RETRIEVED = '2026-12-01';

    /**
     * The day the list of the models IONOS serves was read again, beside the capabilities of
     * RETRIEVED. Its speech, reranking and image models come from that reading.
     */
    public const string IONOS_LIST_RETRIEVED = '2026-12-24';

    /**
     * The day the model list of Melious was read, with the `_meta` of each model.
     */
    public const string MELIOUS_RETRIEVED = '2026-12-29';

    /**
     * The day the documentation behind the models of Hetzner was read.
     */
    public const string HETZNER_RETRIEVED = '2026-12-18';

    /**
     * The day each cloud's own statement was read on which of its models take an image, for every
     * cloud but Melious. Melious has its own day, MELIOUS_RETRIEVED, the day its model list was read.
     */
    public const string IMAGE_INPUT_RETRIEVED = '2026-12-24';

    /**
     * The day the page of Google's model that generates images was read.
     */
    public const string IMAGE_OUTPUT_RETRIEVED = '2026-12-29';

    private const string IONOS = 'https://docs.ionos.com/cloud/ai/ai-model-hub/models/';

    private const string OVHCLOUD = 'https://catalog.endpoints.ai.ovh.net/rest/v1/models_v2';

    private const string MELIOUS = 'https://api.melious.ai/v1/models?include_meta=true';

    private const string HETZNER = 'https://docs.hetzner.com/ai/inference-api/models/models-and-licences';

    /**
     * What laravel/ai offers a provider that speaks the API of OpenAI: text, embeddings, transcription
     * and classification. A model for anything else answers on a route the package never calls, but
     * for the images of Google, which the package asks Google's own API for.
     */
    private const string NOT_OFFERED = ', which laravel/ai does not offer for a provider that speaks the API of OpenAI';

    /**
     * Why a model of another cloud that generates images gets no request.
     */
    private const string IMAGES_AT_GOOGLE_ALONE = 'image generation, which the package offers at Google Cloud alone';

    /**
     * The day the documentation behind the models of Google was read.
     */
    public const string GOOGLE_RETRIEVED = '2026-11-25';

    private const string GOOGLE = 'https://docs.cloud.google.com/gemini-enterprise-agent-platform/resources/locations';

    private const string GOOGLE_IMAGE = 'https://docs.cloud.google.com/gemini-enterprise-agent-platform/models/gemini/3-1-flash-image';

    /**
     * @return list<Model>
     */
    public static function models(Cloud $cloud): array
    {
        return match ($cloud) {
            Cloud::Ionos => self::ionos(),
            Cloud::OvhCloud => self::ovhCloud(),
            Cloud::Google => self::google(),
            Cloud::Melious => self::melious(),
            Cloud::Hetzner => self::hetzner(),
        };
    }

    /**
     * The speech models of a cloud, which take a recording and answer with its text. The package
     * hands a transcription to any of them; Google and Hetzner take none through this package.
     *
     * @return list<string>
     */
    public static function transcription(Cloud $cloud): array
    {
        return match ($cloud) {
            Cloud::Ionos => ['openai/whisper-large-v3'],
            Cloud::OvhCloud => ['whisper-large-v3', 'whisper-large-v3-turbo'],
            Cloud::Melious => ['faster-whisper-large-v3', 'whisper-large-v3', 'whisper-large-v3-turbo'],
            Cloud::Google, Cloud::Hetzner => [],
        };
    }

    /**
     * The models of a cloud that write out the text of an image, and answer a prompt only with an
     * image beside it. The catalog lets a prompt with an image through to them, and a prompt without
     * one reaches the cloud and is answered with its error.
     * `unlimited-ocr-2` of Melious writes the text out for the prompt `Free OCR.`, block by block
     * with its place on the page. `lightonai/LightOnOCR-2-1B` of IONOS reads the image alone: IONOS
     * says a text in the message does not condition its output.
     *
     * @return list<string>
     */
    public static function imageReaders(Cloud $cloud): array
    {
        return match ($cloud) {
            Cloud::Ionos => ['lightonai/LightOnOCR-2-1B'],
            Cloud::Melious => ['unlimited-ocr-2'],
            Cloud::OvhCloud, Cloud::Google, Cloud::Hetzner => [],
        };
    }

    /**
     * The guardrail models of a cloud, which answer a prompt with a verdict on its safety, such as
     * `Safety: Safe` and the categories they found, rather than with an answer. The package sends a
     * prompt to them as to any text model.
     *
     * @return list<string>
     */
    public static function guards(Cloud $cloud): array
    {
        return match ($cloud) {
            Cloud::OvhCloud => ['Qwen3Guard-Gen-0.6B', 'Qwen3Guard-Gen-8B'],
            Cloud::Ionos, Cloud::Melious, Cloud::Google, Cloud::Hetzner => [],
        };
    }

    /**
     * The models a cloud lists that the package sends no request to, each with the reason.
     *
     * @return array<string, string>
     */
    public static function unusable(Cloud $cloud): array
    {
        return match ($cloud) {
            Cloud::Ionos => [
                'Qwen/Qwen3-VL-Reranker-8B' => 'reranking'.self::NOT_OFFERED,
                'black-forest-labs/FLUX.2-klein-4B' => self::IMAGES_AT_GOOGLE_ALONE,
            ],
            Cloud::OvhCloud => [
                'Olala-v1.0-translate' => 'a translation that needs a `source_language` field of its own, which a request of laravel/ai does not send',
                'solaria-3' => 'speech served by the API of Gladia under `/gladia` rather than the API of OpenAI under `/v1`, which the package sends to',
                'clef-flash' => 'a decision, a classification the package refuses before it is sent',
                'nvr-tts-de-de' => 'text to speech'.self::NOT_OFFERED,
                'nvr-tts-en-us' => 'text to speech'.self::NOT_OFFERED,
                'nvr-tts-es-es' => 'text to speech'.self::NOT_OFFERED,
                'nvr-tts-it-it' => 'text to speech'.self::NOT_OFFERED,
            ],
            Cloud::Melious => [
                'flux-2-dev' => self::IMAGES_AT_GOOGLE_ALONE,
                'flux-2-klein-4b' => self::IMAGES_AT_GOOGLE_ALONE,
                'flux-2-klein-9b' => self::IMAGES_AT_GOOGLE_ALONE,
                'clef' => 'a decision, a classification the package refuses before it is sent',
                'clef-flash' => 'a decision, a classification the package refuses before it is sent',
                'qwen3-reranker-4b' => 'reranking'.self::NOT_OFFERED,
            ],
            Cloud::Google => [
                'google/gemini-3.6-flash' => "placed at `eu` by Google's documentation, and answered at `eu` with a 404 on 2026-12-05 for a project without access to it; a project with access names it under `sovereign-ai.google.catalog` with its locations",
                'google/gemini-2.5-pro' => "placed at each region but `europe-west3` by Google's documentation, and answered at `europe-west1` with a 404 on 2026-12-05 for a project without access to it; a project with access names it under `sovereign-ai.google.catalog` with its locations",
                'google/gemini-2.5-flash' => "placed at each of the eight regions by Google's documentation, and answered at `europe-west1` with a 404 on 2026-12-05 for a project without access to it; a project with access names it under `sovereign-ai.google.catalog` with its locations",
                'google/gemini-2.5-flash-lite' => "placed at each region but `europe-west3` by Google's documentation, and answered at `europe-west1` with a 404 on 2026-12-05 for a project without access to it; a project with access names it under `sovereign-ai.google.catalog` with its locations",
                'google/gemini-3.8-live' => 'a live session over a stream of audio and video'.self::NOT_OFFERED,
                'google/gemini-3.8-flash-tts' => 'text to speech'.self::NOT_OFFERED,
                'google/gemini-3.8-flash-lite-tts' => 'text to speech'.self::NOT_OFFERED,
                'google/gemini-3.5-transcribe' => 'speech to text, which Google offers at no endpoint that speaks the API of OpenAI, so the package refuses a transcription for Google before anything is sent',
                'google/gemini-3.5-transcribe-live' => 'speech to text in a live session'.self::NOT_OFFERED,
                'gemini-transcribe-1' => 'speech to text, which Google offers at no endpoint that speaks the API of OpenAI, so the package refuses a transcription for Google before anything is sent',
                'gemini-transcribe-live-1' => 'speech to text in a live session'.self::NOT_OFFERED,
            ],
            Cloud::Hetzner => [],
        };
    }

    /**
     * @return list<Model>
     */
    private static function ionos(): array
    {
        $tools = [Capability::Tools];
        $toolsAndImages = [Capability::Tools, Capability::ImageInput];

        return [
            new Model('meta-llama/Llama-3.3-70B-Instruct', [Capability::StructuredOutput, Capability::Tools], self::IONOS.'llms/meta-llama-3-3-70b'),
            new Model('mistralai/Mistral-Small-24B-Instruct', $toolsAndImages, self::IONOS.'llms/mistral-small-24b'),
            new Model('openai/gpt-oss-120b', $tools, self::IONOS.'llms/openai-gpt-oss-120b'),
            new Model('Qwen/Qwen3.5-9B', $toolsAndImages, self::IONOS.'llms/qwen3-5-9b'),
            new Model('Qwen/Qwen3.5-397B-A17B', $toolsAndImages, self::IONOS.'llms/qwen3-5-397b'),
            new Model('Qwen/Qwen3.8-27B', $toolsAndImages, self::IONOS.'llms/qwen3-8-27b'),
            new Model('Qwen/Qwen3-Coder-Next', $tools, self::IONOS.'coding-models/qwen3-coder-next-80b'),
            new Model('BAAI/bge-m3', [Capability::Embeddings], self::IONOS.'embedding-models/bge-m3'),
            new Model('Qwen/Qwen3-VL-Embedding-8B', [Capability::Embeddings], self::IONOS.'embedding-models/qwen3-vl-embedding-8b'),
        ];
    }

    /**
     * @return list<Model>
     */
    private static function ovhCloud(): array
    {
        $both = [Capability::StructuredOutput, Capability::Tools];
        $all = [Capability::StructuredOutput, Capability::Tools, Capability::ImageInput];
        $toolsAndImages = [Capability::Tools, Capability::ImageInput];

        return [
            new Model('gpt-oss-120b', $both, self::OVHCLOUD),
            new Model('gpt-oss-20b', $both, self::OVHCLOUD),
            new Model('Mistral-Small-3.2-24B-Instruct-2506', $all, self::OVHCLOUD),
            new Model('Qwen3.5-397B-A17B', $all, self::OVHCLOUD),
            new Model('Qwen3.5-9B', $toolsAndImages, self::OVHCLOUD),
            new Model('Qwen3.8-27B', $all, self::OVHCLOUD),
            new Model('qwen3.6-35b-a3b', [Capability::Tools], self::OVHCLOUD),
            new Model('qwen3-vl-30b-a3b', $toolsAndImages, self::OVHCLOUD),
            new Model('DeepSeek-V4.1-Flash-1017', $all, self::OVHCLOUD),
            new Model('gemma-4-26b-a4b', $both, self::OVHCLOUD),
            new Model('laguna-xs-2.1', $both, self::OVHCLOUD),
            new Model('nemotron3-nano-30b', $both, self::OVHCLOUD),
            new Model('nemotron3-omni-30b', $all, self::OVHCLOUD),
            new Model('Olala-v1.0-mini-7A1B', $both, self::OVHCLOUD),
            new Model('Olala-v1.0-summarise', [Capability::StructuredOutput], self::OVHCLOUD),
            new Model('bge-m3', [Capability::Embeddings], self::OVHCLOUD),
            new Model('Qwen3-Embedding-8B', [Capability::Embeddings], self::OVHCLOUD),
        ];
    }

    /**
     * The models of Melious as its model list described them on the day in MELIOUS_RETRIEVED: a model
     * of the type `chat` with `json_schema` and `function_calling` among its capabilities, and the
     * models of the type `embeddings`.
     *
     * @return list<Model>
     */
    private static function melious(): array
    {
        $both = [Capability::StructuredOutput, Capability::Tools];
        $all = [Capability::StructuredOutput, Capability::Tools, Capability::ImageInput];
        $embeddings = [Capability::Embeddings];

        return [
            new Model('deepseek-v4-flash-0731', $both, self::MELIOUS),
            new Model('deepseek-v4.1-flash', $all, self::MELIOUS),
            new Model('deepseek-v4.1-flash-1017', $all, self::MELIOUS),
            new Model('deepseek-v4.1-flash-1214', $all, self::MELIOUS),
            new Model('gemma-4-26b-a4b', $all, self::MELIOUS),
            new Model('gemma-4-31b', $all, self::MELIOUS),
            new Model('llama-3.3-70b-instruct', $both, self::MELIOUS),
            new Model('mistral-small-3.2-24b-instruct', $all, self::MELIOUS),
            new Model('mistral-small-4-119b-instruct', $all, self::MELIOUS),
            new Model('kimi-k2.6', $all, self::MELIOUS),
            new Model('kimi-k2.7-code', $all, self::MELIOUS),
            new Model('kimi-k3.1-pro', $all, self::MELIOUS),
            new Model('gpt-oss-120b', $both, self::MELIOUS),
            new Model('gpt-oss-20b', $both, self::MELIOUS),
            new Model('qwen3-235b-a22b-instruct', $both, self::MELIOUS),
            new Model('qwen3-coder-next', $both, self::MELIOUS),
            new Model('qwen3.5-122b-a10b', $all, self::MELIOUS),
            new Model('qwen3.5-397b-a17b', $all, self::MELIOUS),
            new Model('qwen3.5-9b', $all, self::MELIOUS),
            new Model('qwen3.6-27b', $all, self::MELIOUS),
            new Model('qwen3.6-35b-a3b', $all, self::MELIOUS),
            new Model('qwen3.8-27b', $all, self::MELIOUS),
            new Model('apertus-70b', $both, self::MELIOUS),
            new Model('glm-5.3', $both, self::MELIOUS),
            new Model('glm-5.3-flash', $all, self::MELIOUS),
            new Model('glm-5.4', $all, self::MELIOUS),
            new Model('bge-m3', $embeddings, self::MELIOUS),
            new Model('bge-multilingual-gemma2', $embeddings, self::MELIOUS),
            new Model('multilingual-e5-large', $embeddings, self::MELIOUS),
            new Model('multilingual-e5-large-instruct', $embeddings, self::MELIOUS),
            new Model('qwen3-embedding-8b', $embeddings, self::MELIOUS),
        ];
    }

    /**
     * The models of Hetzner as its documentation described them on the day in HETZNER_RETRIEVED. Its
     * page on compatibility states tool calls and structured output with `json_schema` for chat
     * completions and names no model they leave out, so each chat model holds both. `GET /v1/models`
     * lists four of the models under a second name as well, and the catalog holds both names. The
     * list also holds `Aleph-Alpha/Kolibri-1`, which the page of models no longer names; the catalog
     * keeps it while the list does.
     *
     * @return list<Model>
     */
    private static function hetzner(): array
    {
        $both = [Capability::StructuredOutput, Capability::Tools];
        $all = [Capability::StructuredOutput, Capability::Tools, Capability::ImageInput];
        $embeddings = [Capability::Embeddings];

        return [
            new Model('zai-org/GLM-5.3', $both, self::HETZNER),
            new Model('zai-org/GLM-5.3-Flash', $all, self::HETZNER),
            new Model('Qwen/Qwen4-35B-A3B', $all, self::HETZNER),
            new Model('Aleph-Alpha/Bienenelfe-1', $both, self::HETZNER),
            new Model('Aleph-Alpha/Kolibri-1', $both, self::HETZNER),
            new Model('z-ai/glm-5.3', $both, self::HETZNER),
            new Model('z-ai/glm-5.3-flash', $all, self::HETZNER),
            new Model('qwen/qwen4-35b-a3b', $all, self::HETZNER),
            new Model('BAAI/bge-m3', $embeddings, self::HETZNER),
            new Model('baai/bge-m3', $embeddings, self::HETZNER),
        ];
    }

    /**
     * Each model of Google at the locations where two pages of its documentation agree on the day in
     * GOOGLE_RETRIEVED: "Deployments and endpoints" marks the location as serving the model, and
     * "Data residency" marks its ML processing as staying in the European Union, which that page
     * applies to the `eu` multi-region and to every single region in the Union alike. Gemini 3 and
     * later are served from `eu` only, `google/gemini-3.5-flash` from Frankfurt as well. Four models
     * these pages place in the Union answered a request of the live suite with a 404 on 2026-12-05, for
     * a project without access to them; they are listed in unusable() with the way an application with
     * access names them.
     *
     * A text model goes by `google/` and its id through the OpenAI-compatible endpoint. Function
     * calling, structured output and chat completions are marked as supported for the standard
     * regional and the jurisdictional endpoints in "Supported capabilities". That page has no line
     * for images, which count here as a part of the chat completion that carries them. Grounding with
     * Google Search and the RAG Engine are marked as not supported, and no request of this package asks
     * for either.
     *
     * The embedding models and `gemini-3.1-flash-image` go by their id alone, because the package asks
     * Google's own API for them, under `publishers/google/models`. The page of `gemini-3.1-flash-image`
     * names `eu` as the one place in the Union that serves it and processes its requests.
     *
     * @return list<Model>
     */
    private static function google(): array
    {
        $all = [Capability::StructuredOutput, Capability::Tools, Capability::ImageInput];
        $embeddings = [Capability::Embeddings];
        $eu = [Location::Eu];
        $regions = array_values(array_filter(Location::cases(), static fn (Location $location): bool => $location !== Location::Eu));

        return [
            new Model('google/gemini-4-neon', $all, self::GOOGLE, $eu),
            new Model('google/gemini-4-hydrogen', $all, self::GOOGLE, $eu),
            new Model('google/gemini-4-carbon', $all, self::GOOGLE, $eu),
            new Model('google/gemini-4-argon', $all, self::GOOGLE, $eu),
            new Model('google/gemini-3.8-flash', $all, self::GOOGLE, $eu),
            new Model('google/gemini-3.7-flash', $all, self::GOOGLE, $eu),
            new Model('google/gemini-3.5-flash', $all, self::GOOGLE, [Location::Eu, Location::Germany]),
            new Model('google/gemini-3.5-flash-lite', $all, self::GOOGLE, $eu),
            new Model('google/gemini-3.1-flash-lite', $all, self::GOOGLE, $eu),
            new Model('gemini-embedding-2', $embeddings, self::GOOGLE, $eu),
            new Model('gemini-embedding-001', $embeddings, self::GOOGLE, $regions),
            new Model('text-embedding-005', $embeddings, self::GOOGLE, $regions),
            new Model('text-multilingual-embedding-002', $embeddings, self::GOOGLE, $regions),
            new Model('gemini-3.1-flash-image', [Capability::ImageOutput], self::GOOGLE_IMAGE, $eu),
        ];
    }
}
