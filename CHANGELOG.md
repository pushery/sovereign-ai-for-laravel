# Changelog

All notable changes to `pushery/sovereign-ai-for-laravel` are documented here. The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

A release carries only the sections that have an entry, in this order: `### ⚠️ Breaking`, `### ✨ Added`, `### 🔧 Changed`, `### ⚡ Performance`, `### 🐛 Fixed`, `### 🔒 Security`, `### 🧹 Deprecated`, `### 🗑️ Removed` and `### 📚 Documentation`.

## [0.3.0] - 2026-12-04

### ⚠️ Breaking

- **`Qwen3.5-9B` of OVHcloud no longer takes a request against a JSON schema.** OVHcloud states structured output for it, and it answered two requests against a schema in a row with an empty object, where earlier checks got an answer. An answer that may come back empty is no structured output an application can rely on, so the catalog holds tool calls alone for it, as for `qwen3.6-35b-a3b` and `qwen3-vl-30b-a3b`, and a request with a schema to it is refused with `UnsupportedCapability` before it is sent.

  **Upgrade:** an application that sends schemas to this model and checks the answers itself names it in `sovereign-ai.ovhcloud.catalog`: `'Qwen3.5-9B' => ['structured_output', 'tools']`.

### ✨ Added

- **The catalog holds every model OVHcloud AI Endpoints serves today, as its catalog API stated them on 2026-12-01.** Six text models arrive with structured output and tool calls: `DeepSeek-V4.1-Flash-1017`, `gemma-4-26b-a4b`, `laguna-xs-2.1`, `nemotron3-nano-30b`, `nemotron3-omni-30b` and `Olala-v1.0-mini-7A1B`. `qwen3.6-35b-a3b` and `qwen3-vl-30b-a3b` arrive with tool calls alone: OVHcloud states structured output for them as well, and they answered requests against a schema with no JSON or with an empty object. `Olala-v1.0-summarise` arrives with structured output alone: OVHcloud states tool calls for it as well, and it answered a request with a tool without calling it. A request with a schema or with tools to one of these models is sent instead of refused as a model the catalog does not know.
- **The catalog holds the models of Melious, as its model list stated them on 2026-12-01.** Melious lists its models on its public hub and states `json_schema` in the `_meta` of `GET /v1/models?include_meta=true`, which needs an API key. The catalog now holds its 24 chat models with structured output and tool calls, its guardrail model `qwen3guard-gen-8b` for text and its five embeddings models. A request with a schema, with tools or for embeddings to one of them is sent without an entry under `sovereign-ai.melious.catalog`, which a model Melious lists only after that day still needs.
- **`Shipped::transcription()`, `Shipped::imageReaders()` and `Shipped::unusable()` name the rest of what each cloud lists.** The first names the speech models: `openai/whisper-large-v3` of IONOS, `whisper-large-v3` and `whisper-large-v3-turbo` of OVHcloud, and these two with `faster-whisper-large-v3` of Melious. The second names `unlimited-ocr-2` of Melious, which writes out the text of an image, answers a prompt only with an image attached and wrote the text out for the prompt `Free OCR.` alone. The third names each model a cloud lists that the package sends no request to, with the reason: the reranker and the image models of IONOS and the two models it retired on 2026-11-30; of OVHcloud the four text-to-speech models, the decision model `clef-flash`, `Olala-v1.0-translate`, which needs a `source_language` field of its own, and `solaria-3`, which OVHcloud serves through the API of Gladia rather than the one the package speaks; and of Melious its three image models, its reranker and its decision models `clef` and `clef-flash`.
- **A model of Melious named with a routing suffix reads its entry in the catalog without it.** `:speed`, `:price` and `:eco` steer which partner of Melious serves a request, and the model behind them is the same. A request with a schema, with tools or for embeddings to `gpt-oss-20b:speed` is checked against the entry of `gpt-oss-20b` and sent with the suffix. An entry the application names for the suffixed model still comes first.

### 📚 Documentation

- **The Melious section names its public hub, the routing suffixes and a longer timeout for a model that reasons.** Melious lists its models on its hub and pricing page, and only `json_schema` needs the key. A model that reasons before it answers, such as `gpt-oss-120b` with `reasoning_effort: high`, can need more than the 60 seconds `laravel/ai` gives a prompt, and the section shows `#[Timeout(180)]` and `timeout:` on `prompt()` for it.
- **The model catalog shows every model of each cloud with what the package uses it for and how it is checked.** Each table gains the use of the model and the requests that check it against the real API of the cloud before each release, and lists the speech models. The models the package sends nothing to follow each table with the reason. Melious gets a table of its own, each table shows the context window the cloud states for each model, and the section names the day the checks last ran and the cloud whose models they have not reached yet.

## [0.2.0] - 2026-12-01

### ✨ Added

- **Melious as a provider, registered by default as `melious`.** Melious AI GmbH runs its inference only at the partners its data processing agreement lists, all in the European Union, and the package sends only to its one endpoint, `https://api.melious.ai/v1`; any other URL stops the boot. Put the key into `SOVEREIGN_AI_MELIOUS_KEY` and the default models of the account into `SOVEREIGN_AI_MELIOUS_MODEL` and `SOVEREIGN_AI_MELIOUS_EMBEDDINGS_MODEL`: Melious names its models only to a request with a key, so none ships, and structured output, tools and embeddings need their model under `sovereign-ai.melious.catalog`. A request that switches on a tool of the Melious platform, such as `web-search`, is refused before it is sent, and an account without balance ends in the `InsufficientCreditsException` that `laravel/ai` fails over on.

  **Upgrade:** an application with an entry named `melious` of its own in `config/ai.php` removes `melious` from `sovereign-ai.providers.register`, since the name belongs to the package while it registers the cloud.
- **Google Cloud as a further provider, held to its endpoints in the European Union.** An application adds `google` to `sovereign-ai.providers.register` and names the project, the location and the key file of a service account in `SOVEREIGN_AI_GOOGLE_PROJECT`, `SOVEREIGN_AI_GOOGLE_LOCATION` and `SOVEREIGN_AI_GOOGLE_CREDENTIALS`. Text, streaming, tools and structured output go through Google's OpenAI-compatible endpoint, embeddings through `predict`, and the access token of the service account stays in the cache, encrypted, until five minutes before it expires. The catalog places each model at the locations where Google serves it and keeps its processing in the Union, and a request to another pair is refused before it is sent, as is a request with `extra_body`, `web_search_options` or a tool that is not a function.

## [0.1.1] - 2026-11-26

### 📚 Documentation

- **The requirements name the versions the package is tested on.** PHP 8.4.27, 8.5.x and 8.6.x, PostgreSQL 18.7 and MySQL 8.4.13, in the README and on the start page of the documentation.

## [0.1.0] - 2026-11-20

### ✨ Added

- **IONOS AI Model Hub and OVHcloud AI Endpoints as providers of the Laravel AI SDK.** The package registers `ionos` and `ovhcloud` under `ai.providers`, each on a driver of its own name that builds the OpenAI-compatible provider of `laravel/ai`. The keys come from `SOVEREIGN_AI_IONOS_KEY` and `SOVEREIGN_AI_OVHCLOUD_KEY`, and the default models are `meta-llama/Llama-3.3-70B-Instruct` and `BAAI/bge-m3` at IONOS, `Mistral-Small-3.2-24B-Instruct-2506` and `bge-m3` at OVHcloud. A request keeps the timeout `laravel/ai` gives it, 60 seconds for an agent and 30 for embeddings unless the application names another, and `SOVEREIGN_AI_TIMEOUT` sets the wait of a request `laravel/ai` sends without one, such as the prompt that titles a remembered conversation.
- **Every request held to the endpoints of its cloud.** `https://openai.inference.de-txl.ionos.com/v1` for IONOS and `https://oai.endpoints.kepler.ai.cloud.ovh.net/v1` for OVHcloud. An entry of `ai.providers` with one of the two drivers and another URL stops the boot with `EndpointNotAllowed`, which names the provider and the value, and the gateway checks the URL again before every request. A redirect is not followed: an endpoint that answers with one ends the request in `ProviderRequestFailed`, which names the status.
- **A catalog of the models of both clouds with what each can do.** Structured output, tool calls and embeddings, as the documentation of each cloud states them, with the source of every entry. A request that needs a capability its model lacks is refused with `UnsupportedCapability` before it is sent, and so is a model the catalog does not name, unless the application names it under the catalog key of its cloud or switches the refusal off. An entry under that key the package cannot read, such as a capability by another name, stops the boot with `InvalidCatalog`, which names the cloud, the model and the value.
- **Errors that name the provider and the cause.** A rejected key, an unknown model, a refused request or any other error status, a 500 included, ends in `ProviderRequestFailed` with the status and the cloud's own message. A rate limit, exhausted credits or quota, an overload and a connection that is refused or times out keep the exceptions of `laravel/ai`, the four its failover between providers acts on, and the status 529 of an overloaded IONOS counts as an overload like a 503: tried once more after a `Retry-After` of up to ten seconds, and otherwise the same exception.
- **The tokens of a streamed answer.** A stream carries the input and output tokens of its cloud once it has ended, because the package asks both clouds for them with `stream_options`, which `laravel/ai` sends to an OpenAI-compatible provider only where its configuration names them.
- **A classification refused before it is sent.** Neither cloud offers one: IONOS serves no route for it, and OVHcloud serves the route for none of its models. A classification on `ionos` or `ovhcloud` ends in `UnsupportedCapability`, with a model as without one, and nothing is sent.

[Unreleased]: https://github.com/pushery/sovereign-ai-for-laravel/compare/v0.3.0...HEAD
[0.3.0]: https://github.com/pushery/sovereign-ai-for-laravel/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/pushery/sovereign-ai-for-laravel/compare/v0.1.1...v0.2.0
[0.1.1]: https://github.com/pushery/sovereign-ai-for-laravel/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/pushery/sovereign-ai-for-laravel/releases/tag/v0.1.0
