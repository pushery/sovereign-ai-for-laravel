<?php

declare(strict_types=1);

namespace Pushery\SovereignAi\Concerns;

use Generator;
use Laravel\Ai\Gateway\StepContext;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Gateway\TextGenerationOptions;
use Laravel\Ai\Providers\Provider;
use Laravel\Ai\Responses\Data\ToolCall;
use Override;
use Pushery\SovereignAi\Cloud;
use Pushery\SovereignAi\Exceptions\UnsupportedCapability;
use Pushery\SovereignAi\SovereignAiProvider;

/**
 * The thought signature of a tool call, through an OpenAI-compatible gateway of `laravel/ai`.
 *
 * Google's OpenAI-compatible endpoint returns a Gemini model's tool call with a thought signature
 * in `extra_content.google.thought_signature`, and refuses the request that carries the results
 * of the tools with a 400 unless the call comes back with its signature. Of calls made in
 * parallel, only the first carries one. `laravel/ai` builds a tool call from its id, name and
 * arguments, so the signature is kept on the tool call here, in an answer and in a stream, and a
 * request to Google carries it back. A request to any other cloud carries the call as `laravel/ai`
 * writes it, since the field is Google's.
 */
trait CarriesThoughtSignatures
{
    /**
     * Whether the body `laravel/ai` is building goes to Google. It is set only while
     * buildStepBody() runs, because serializeToolCallToChat() is called without the provider.
     */
    private bool $buildsForGoogle = false;

    /**
     * The thought signatures of the tool calls in each stream being read, by the stream and by
     * the id of the call, until processTextStream() hands them to the calls of its step.
     *
     * @var array<int, array<array-key, string>>
     */
    private array $streamedSignatures = [];

    /**
     * @param  array<array-key, mixed>  $data
     */
    #[Override]
    protected function parseTextResponse(array $data, Provider $provider, bool $structured): StepResponse
    {
        return self::signToolCalls(
            parent::parseTextResponse($data, $provider, $structured),
            self::thoughtSignatures(self::dig($data, 'choices', 0, 'message', 'tool_calls')),
        );
    }

    /**
     * A stream writes a tool call in deltas, and `laravel/ai` keeps their id, name and arguments.
     * The signature of a call is noted here from the delta that carries it together with the id,
     * by the stream it came from.
     *
     * @param  mixed  $streamBody  the body of the answer as `laravel/ai` hands it on, whose declaration this override keeps
     * @return Generator<int, mixed, mixed, void>
     */
    #[Override]
    protected function parseServerSentEvents(mixed $streamBody): Generator
    {
        $stream = is_object($streamBody) ? spl_object_id($streamBody) : 0;

        foreach (parent::parseServerSentEvents($streamBody) as $data) {
            $calls = self::dig($data, 'choices', 0, 'delta', 'tool_calls');
            $this->streamedSignatures[$stream] = self::thoughtSignatures($calls) + ($this->streamedSignatures[$stream] ?? []);

            yield $data;
        }
    }

    /**
     * Hands each tool call of a streamed step the signature its stream carried. The calls are the
     * ones `laravel/ai` yielded as events and continues the conversation with.
     *
     * @param  mixed  $streamBody  the body of the answer as `laravel/ai` hands it on, whose declaration this override keeps
     * @return Generator<mixed, mixed, mixed, mixed>
     */
    #[Override]
    protected function processTextStream(string $invocationId, Provider $provider, string $model, mixed $streamBody): Generator
    {
        $stream = is_object($streamBody) ? spl_object_id($streamBody) : 0;

        try {
            $response = yield from parent::processTextStream($invocationId, $provider, $model, $streamBody);
        } finally {
            $signatures = $this->streamedSignatures[$stream] ?? [];
            unset($this->streamedSignatures[$stream]);
        }

        return $response instanceof StepResponse ? self::signToolCalls($response, $signatures) : $response;
    }

    /**
     * The body of a request, which HoldsRequests holds to the model it was built for.
     *
     * @param  array<array-key, mixed>  $messages
     * @param  array<array-key, mixed>  $tools
     * @param  array<array-key, mixed>|null  $schema
     * @return array<array-key, mixed>
     *
     * @throws UnsupportedCapability
     */
    #[Override]
    protected function buildStepBody(
        Provider $provider,
        string $model,
        ?string $instructions,
        array $messages,
        array $tools,
        ?array $schema,
        ?TextGenerationOptions $options,
        StepContext $stepContext,
    ): array {
        $this->buildsForGoogle = $provider instanceof SovereignAiProvider && $provider->cloud() === Cloud::Google;

        try {
            $body = parent::buildStepBody($provider, $model, $instructions, $messages, $tools, $schema, $options, $stepContext);
        } finally {
            $this->buildsForGoogle = false;
        }

        self::holdToTheModel($provider, $model, $body);

        return $body;
    }

    /**
     * @return array<array-key, mixed>
     */
    #[Override]
    protected function serializeToolCallToChat(ToolCall $toolCall): array
    {
        $call = parent::serializeToolCallToChat($toolCall);

        if (! $this->buildsForGoogle || $toolCall->thoughtSignature === null) {
            return $call;
        }

        return [...$call, 'extra_content' => ['google' => ['thought_signature' => $toolCall->thoughtSignature]]];
    }

    /**
     * The thought signature of each tool call in a list of calls as Google writes them, by the id
     * of the call. A call without an id or without a signature has none.
     *
     * @param  mixed  $calls  the value the answer holds where the calls stand, decoded from JSON, which can be of any shape
     * @return array<array-key, string>
     */
    private static function thoughtSignatures(mixed $calls): array
    {
        $signatures = [];

        foreach (is_array($calls) ? $calls : [] as $call) {
            $id = self::dig($call, 'id');
            $signature = self::dig($call, 'extra_content', 'google', 'thought_signature');

            if (is_string($id) && is_string($signature)) {
                $signatures[$id] = $signature;
            }
        }

        return $signatures;
    }

    /**
     * The value under the keys in turn, or null where one of them is missing or a value on the way
     * is no array.
     *
     * @param  mixed  $value  a value decoded from JSON, which can be of any shape
     * @return mixed the value under the last key, of whatever type the JSON holds there
     */
    private static function dig(mixed $value, int|string ...$keys): mixed
    {
        foreach ($keys as $key) {
            $value = is_array($value) ? ($value[$key] ?? null) : null;
        }

        return $value;
    }

    /**
     * @param  array<array-key, string>  $signatures
     */
    private static function signToolCalls(StepResponse $response, array $signatures): StepResponse
    {
        foreach ($response->toolCalls as $toolCall) {
            $toolCall->thoughtSignature = $signatures[$toolCall->id] ?? $toolCall->thoughtSignature;
        }

        return $response;
    }
}
