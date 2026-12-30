---
name: sovereign-ai-for-laravel
description: >
  Install, configure, and apply the Sovereign AI for Laravel package in a Laravel
  application.
license: MIT
metadata:
  author: "PUSHERY"
---

# Sovereign AI for Laravel

Use this skill when a Laravel application installs or integrates the
`pushery/sovereign-ai-for-laravel` package. The full reference is at
<https://docs.pushery.com/sovereign-ai-for-laravel/>.

## Primary Goal

Apply the package's public API in the smallest correct way for the consuming
application.

## Workflow

### 1. Install

```bash
composer require pushery/sovereign-ai-for-laravel
```

The service provider is registered automatically through package discovery. It needs
`laravel/ai` 1.4 or later, which Composer installs with it.

### 2. Configure

Set the key of each cloud the application uses:

```dotenv
SOVEREIGN_AI_IONOS_KEY=
SOVEREIGN_AI_OVHCLOUD_KEY=
SOVEREIGN_AI_MELIOUS_KEY=
SOVEREIGN_AI_MELIOUS_MODEL=
SOVEREIGN_AI_MELIOUS_EMBEDDINGS_MODEL=
SOVEREIGN_AI_HETZNER_KEY=
```

Publish the configuration file, with the umbrella tag or with its own:

```bash
php artisan vendor:publish --tag="sovereign-ai"
php artisan vendor:publish --tag="sovereign-ai-config"
```

Every option in `config/sovereign-ai.php` is documented inline. The package ships no
migrations, routes, views or translations.

### 3. Apply the package

The package registers four providers of `laravel/ai`: `ionos` for the IONOS AI Model Hub,
`ovhcloud` for OVHcloud AI Endpoints, `melious` for Melious and `hetzner` for the Hetzner Inference
API. Pass one of the names as the
`provider` of a prompt, or several as a list to fall over to the next when one is rate limited, out of
credits or quota, overloaded, or cannot be reached because the connection is refused or times
out. Any other error the cloud answers with, such as 401 for a missing or rejected key or 404 for an
unknown model, and a redirect throw `Pushery\SovereignAi\Exceptions\ProviderRequestFailed` with the
provider, the status and what the cloud said; the list does not fall over on them. Name a model
with `model`, or leave it out to use the default model of the provider.
Embeddings come from `Laravel\Ai\Ai::embeddingProvider('ionos')->embeddings([...])`.

The catalog holds the models Melious listed on 2026-12-29, and no default model of Melious ships:
set `SOVEREIGN_AI_MELIOUS_MODEL` and `SOVEREIGN_AI_MELIOUS_EMBEDDINGS_MODEL`. A model Melious lists
only later goes under `sovereign-ai.melious.catalog` before it is sent a schema, tools, an image or a
text to embed. A model named with a routing suffix of Melious (`:speed`, `:price`, `:eco`) is looked
up without it. A model that reasons before it answers can need more than the 60 seconds a prompt
gets: give its agent `#[Timeout(180)]` or pass `timeout:` to `prompt()`.

The default models of Hetzner are `zai-org/GLM-5.3-Flash` and `BAAI/bge-m3`. GLM 5.3 and GLM 5.3
Flash reason at the level `max` unless the agent implements `Laravel\Ai\Contracts\HasProviderOptions`
and returns `['reasoning_effort' => 'low']` for `hetzner`, and Hetzner counts the reasoning against
`max_tokens`, so a low `#[MaxTokens]` can leave the answer without text. A token at its monthly
spending limit ends in `InsufficientCreditsException`, which moves a list of providers on to the
next at once.

Google Cloud is the provider `google`, registered only once `google` is in
`sovereign-ai.providers.register`, with `SOVEREIGN_AI_GOOGLE_PROJECT`, `SOVEREIGN_AI_GOOGLE_LOCATION`
and `SOVEREIGN_AI_GOOGLE_CREDENTIALS` (the path of the JSON key file of a service account). Pick a
model the catalog places at that location: `google/gemini-3.5-flash` and `gemini-embedding-2` at
`eu`, `google/gemini-3.5-flash` at `europe-west3` as well, and `gemini-embedding-001` at a region
such as `europe-west4`.

Images come from Google alone, at `eu`: `Laravel\Ai\Image::of($text)->size('4:1')->quality('medium')->generate('google')`.
`low` or no quality is 1K, `medium` 2K and `high` 4K, and `->withProviderOptions(['image_size' => '512'])` asks for
the smallest. There is no 3:1: ask for 4:1 and crop. A reference image goes into `->attachments([...])` from a path,
a disk, an upload or Base64, never by its URL. The response names `imageSize` and `aspectRatio` beside
`meta->model` and `count()`, and an answer without an image throws `Laravel\Ai\Exceptions\AiException`. The other clouds refuse an
image before it is sent.

Before a request that needs structured output, tools, image input, embeddings or an image, the package checks
its model against a catalog and throws `Pushery\SovereignAi\Exceptions\UnsupportedCapability` when
the model lacks the capability. An agent whose provider options name another `model` than the prompt
is refused the same way, so take the model out of the options and name it in the attribute
`#[Model]` or as `model` of the prompt. For a list of providers `laravel/ai` reads neither, so
put the model behind each provider: `provider: ['ionos' => 'openai/gpt-oss-120b', 'ovhcloud' =>
'gpt-oss-120b']`. Pick a model the documentation lists with the capability, or name
the model with its capabilities under `sovereign-ai.ionos.catalog`, `sovereign-ai.ovhcloud.catalog`,
`sovereign-ai.melious.catalog` or `sovereign-ai.hetzner.catalog` when the application knows it can
do more than the catalog says. An entry there is the model id with a list of `structured_output`,
`tools`, `image_input`, `embeddings` and `image_output`, and it replaces the entry of the catalog, so it names every
capability the model keeps; an entry the package cannot read stops the boot with
`Pushery\SovereignAi\Exceptions\InvalidCatalog`. A key file of the Google Cloud service account the
package cannot read or sign with, a missing extension `openssl` or a token Google refuses throws
`Pushery\SovereignAi\Exceptions\InvalidCredentials` before the request is sent.

An image goes beside a prompt in `attachments`, such as `Image::fromStorage('receipts/2026-114.png')`
of `Laravel\Ai\Files\Image`, to a model the documentation marks for images. An image earlier in a
conversation counts for every later prompt of it. The default model of IONOS,
`meta-llama/Llama-3.3-70B-Instruct`, reads none; `Qwen/Qwen3.8-27B` does.

A middleware of the application reads request options of its own from every request of a provider: name them under `sovereign-ai.<cloud>.options`, such as `'options' => ['purpose' => 'assistance']`. The client sends none of them. A name the HTTP client reads itself, such as `proxy`, `verify` or `timeout`, stops the boot with `Pushery\SovereignAi\Exceptions\InvalidRequestOptions`.

## Examples

```php
use function Laravel\Ai\agent;

$answer = agent('You answer in one sentence.')
    ->prompt('What is the capital of France?', provider: ['ionos', 'ovhcloud'])
    ->text;
```

```php
use Laravel\Ai\Ai;

$vectors = Ai::embeddingProvider('ovhcloud')->embeddings(['Invoice 2026-114 is overdue.'])->embeddings;
```

## Anti-Patterns

- Pointing `ai.providers.ionos.url`, `ai.providers.ovhcloud.url`, `ai.providers.melious.url` or
  `ai.providers.hetzner.url` at another address, such as a proxy or the base URL of the
  Anthropic-compatible endpoint of Hetzner: the package stops the boot with `EndpointNotAllowed`. Only the endpoints listed in the
  documentation are accepted.
- Sending `extra_body`, `web_search_options` or a tool that is not a function to `google`: the
  package refuses the request before it is sent, because Google does not keep their processing in
  the European Union.
- Sending a tool slug such as `web-search`, a tool that is not a function, or `web_search_options`
  to `melious`: the package refuses the request before it is sent, because a tool of the Melious
  platform searches or fetches the open web through services of its own.
- Defining an entry named `ionos`, `ovhcloud`, `melious` or `hetzner` in `config/ai.php` with the
  `openai-compatible` driver: the names belong to the package while it registers them. Use the
  drivers of the same names, or remove the cloud from `sovereign-ai.providers.register`.
- Sending an agent with a schema to a model whose structured output the catalog does not list,
  and catching the exception to retry elsewhere: choose a model with the capability instead.
- Reading cache or reasoning tokens from the usage to bill a customer: of the five clouds only
  Melious reports cache tokens, so for the others those counts stay empty, and IONOS and Hetzner
  count their reasoning tokens in the completion tokens.
