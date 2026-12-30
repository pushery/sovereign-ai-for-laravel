# Changelog

All notable changes to `pushery/sovereign-ai-for-laravel` are documented here. The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

A release carries only the sections that have an entry, in this order: `### ⚠️ Breaking`, `### ✨ Added`, `### 🔧 Changed`, `### ⚡ Performance`, `### 🐛 Fixed`, `### 🔒 Security`, `### 🧹 Deprecated`, `### 🗑️ Removed` and `### 📚 Documentation`.

## [0.9.0] - 2026-12-30

### ⚠️ Breaking

- **`Pushery\SovereignAi\Catalog\Capability` has the case `ImageOutput`.** It stands for a model that generates images.

  **Upgrade:** a `match` over `Capability` without a default needs an arm for `Capability::ImageOutput`. Without one, nothing to do.

### ✨ Added

- **Google Cloud generates images in the European Union.** `Image::of(...)->generate('google')` of `laravel/ai` sends a text, with or without reference images, to `gemini-3.1-flash-image` at the location `eu`. `quality()` stands for 1K, 2K or 4K, the provider option `image_size` also takes 512, and `size()` takes an aspect ratio such as `4:1`. The response is a `Pushery\SovereignAi\Google\SizedImageResponse` with the size and the aspect ratio beside the model and the number of images. An answer without an image ends in an `AiException` that names Google's reason. IONOS, OVHcloud, Melious and Hetzner refuse an image request before it is sent.

  **Upgrade:** nothing to do, also with a published `config/sovereign-ai.php`. An application that writes its own `models` under `ai.providers.google` in `config/ai.php` adds `'image' => ['default' => 'gemini-3.1-flash-image']` there, or names the model in the call to `generate()`.
- **A catalog entry of the application can name `image_output`.** It lets an image request through to a model of Google that the catalog does not list, at the locations the entry names.

## [0.8.0] - 2026-12-29

### 🔧 Changed

- **The catalog of Melious follows its model list of 2026-12-29.** Melious lists `glm-5.4`, and the catalog holds it with structured output, tools and image input. An agent with a schema, tools or an image can use it without an entry under `sovereign-ai.melious.catalog`.

### 🐛 Fixed

- **A request goes to no other model than the one it was checked for.** An agent can hand `laravel/ai` provider options of its own (`Laravel\Ai\Contracts\HasProviderOptions`), and a `model` among them replaced the model the catalog had been asked about: at Google one that the catalog does not place at the configured location, anywhere one without the capability the request needs. Such a request is refused with `UnsupportedCapability` before it is sent, a streamed one as well.

  **Upgrade:** a model named in the provider options moves out of them, into the attribute `#[Model]` or into `model` of the prompt. For a list of providers `laravel/ai` reads neither of them. Name the model with each provider there: `provider: ['ionos' => 'openai/gpt-oss-120b', 'ovhcloud' => 'gpt-oss-120b']`.

## [0.7.0] - 2026-12-24

### ⚠️ Breaking

- **An image goes only to a model that is known to read images.** A prompt with an image to any other model is refused with `UnsupportedCapability` before it is sent, and so is a later prompt of a conversation that holds one, since the image goes out with the conversation again. Until now such a request reached the cloud. The models that write out the text of an image, `lightonai/LightOnOCR-2-1B` of IONOS and `unlimited-ocr-2` of Melious, take images as before.

  **Upgrade:** an application that sends images to a model it names under `sovereign-ai.<cloud>.catalog`, or to one the catalog does not name, adds `image_input` to the entry of that model, as in `'Qwen/Qwen3.5-397B-A17B' => ['structured_output', 'tools', 'image_input']`. A `match` over `Pushery\SovereignAi\Catalog\Capability` without a default needs an arm for `Capability::ImageInput`.

### ✨ Added

- **The model catalog names the models that read images.** Each cloud states it for its models, and the catalog holds it as the capability `image_input`, `Capability::ImageInput`: four models of IONOS, seven of OVHcloud, seventeen of Melious, all nine Gemini models and, at Hetzner, GLM 5.3 Flash and Qwen4 35B. The tables of the model catalog have a column for it. `Shipped::IMAGE_INPUT_RETRIEVED` is the day the statements were read.

### 🔧 Changed

- **The catalog of Melious follows its model list of 2026-12-24.** Melious lists `qwen3.6-27b` and the speech model `whisper-large-v3-turbo` again. Both are back, the first in the catalog with structured output and tools, so an agent with a schema or tools can use it without an entry under `sovereign-ai.melious.catalog`, and the second in `Shipped::transcription()`. Melious no longer lists `amazon-ergo`, which leaves the catalog, so a request with structured output or tools to that model is refused before it is sent.

  **Upgrade:** an application that names `amazon-ergo` as its model of Melious moves to another model Melious lists, such as `kimi-k3.1-pro`.
- **The models IONOS lists were read again on 2026-12-24.** IONOS retired `black-forest-labs/FLUX.1-schnell` and `sentence-transformers/paraphrase-multilingual-mpnet-base-v2` on 2026-11-30, and its list no longer names them. The page of the model catalog and `Shipped::unusable()`, which name what a cloud lists beside the catalog, leave them out as well. The catalog held neither.

### 🐛 Fixed

- **A step that a middleware sends to another model is held to the catalog.** The middleware of an agent runs before each step of its run and can name another model than the prompt does, and only the model of the prompt was checked. So a step could reach a model of Google that the catalog does not place at the location of the provider, and an agent with a schema a model without structured output. Both end in an `UnsupportedCapability` now, before the step is sent, and an image is held to the model of the step as well. Tools are still held to the model of the prompt.

  **Upgrade:** an application whose middleware names a model the catalog does not place at the location of its Google provider names one that it does, or adds the model with its locations and every capability it keeps under `sovereign-ai.google.catalog`. One whose middleware sends a step with a schema to a model the catalog holds without structured output, or does not name, uses a model that has it, or adds the model under `sovereign-ai.<cloud>.catalog` with `structured_output` and every other capability it keeps.

## [0.6.0] - 2026-12-19

### ✨ Added

- **The Hetzner Inference API as a provider, registered by default as `hetzner`.** Hetzner runs the models on its own servers in Germany and Finland, and the package sends only to its one endpoint, `https://inference.hetzner.com/v1`; any other URL stops the boot, the base URL of its Anthropic-compatible endpoint included. Put the inference token into `SOVEREIGN_AI_HETZNER_KEY`. The default models are `zai-org/GLM-5.3-Flash` for text and `BAAI/bge-m3` for embeddings, and the catalog holds the six models Hetzner's model list names, `zai-org/GLM-5.3`, `zai-org/GLM-5.3-Flash`, `Qwen/Qwen4-35B-A3B`, `Aleph-Alpha/Bienenelfe-1`, `Aleph-Alpha/Kolibri-1` and `BAAI/bge-m3`, under both names the list gives four of them. A token at its monthly spending limit answers with a 429 that the package ends in the `InsufficientCreditsException` of `laravel/ai`, which is not sent again and moves an agent with more than one provider on to the next, and a throttle stays a rate limit. A transcription to Hetzner is refused before it is sent. The documentation names what Hetzner states about processing, training and retention, and the reasoning levels of its models.

  **Upgrade:** an application with an entry named `hetzner` of its own in `config/ai.php` removes `hetzner` from `sovereign-ai.providers.register`, since the name belongs to the package while it registers the cloud.

- **`qwen3-coder-next` of Melious is back in the catalog, with structured output and tools.** On 2026-12-05 it answered every request with `overloaded`, so 0.4.0 took it out of the catalog. It answers text, an answer against a JSON schema and a tool call again, and Melious states `json_schema` and `function_calling` for it in its model list. An entry for it under `sovereign-ai.melious.catalog`, which 0.4.0 suggested for an application that got an answer from it, can go: the catalog holds the same capabilities.

- **Request options per provider, for a middleware of the application to read.** Every request of a provider carries the options under `sovereign-ai.<cloud>.options`, or under `options` in its entry of `config/ai.php`, the request for a token of Google included, and a middleware registered with `Http::globalMiddleware()` reads them from the options of the request. The client sends none of them, so a name such as `purpose` tells the application what a request is for without reaching the cloud, as a header would. A name the HTTP client reads itself, such as `proxy`, `verify`, `allow_redirects`, `timeout` or `curl`, stops the boot with `InvalidRequestOptions`, because it could change where a request goes, what it sends or how its answer is read, and so does a value without a name; an entry that gains such an option after the boot is refused before its request is sent.

### 🔧 Changed

- **The catalog of Melious follows its model list of 2026-12-19.** Melious no longer lists `qwen3.6-27b`, `qwen3.8-max`, the guardrail model `qwen3guard-gen-8b` and the speech model `whisper-large-v3-turbo`, and it answered a request to `qwen3.6-27b`, `qwen3.8-max` and `whisper-large-v3-turbo` with a 404. They leave the catalog, `Shipped::transcription()` and `Shipped::guards()`, so a request with a schema, tools or embeddings to one of them is refused before it is sent, as for any model the catalog does not know. The README, the Boost skill, the comment of the config file and the documentation give 2026-12-19 as the day the catalog read the models of Melious.

  **Upgrade:** an application that names `qwen3.6-27b` or `qwen3.8-max` as its model of Melious moves to another model Melious lists, such as `qwen3.8-27b`.

- **`guzzlehttp/guzzle` is a requirement of the package, at `^7.0 || ^8.0`.** The refusal of an option the HTTP client reads itself takes the names of those options from the `RequestOptions` class of Guzzle, so the package declares Guzzle instead of relying on Laravel to install it. Every release of Laravel 13 requires Guzzle already, so an application installs nothing new.
- **An error written as plain text names that text as the cloud's message.** `ProviderRequestFailed` quoted the message of an error in JSON and nothing of a body in plain text, which is how Hetzner answers a rejected token, an unknown model or a path it does not serve. It now ends with `The provider said:` and that text, cut after 300 characters, at every cloud; a body of markup or JSON without a message adds nothing, as before.

### 📚 Documentation

- **The data processing agreement of Hetzner is created in its customer account.** Hetzner's page on data protection, read again on 2026-12-19, says a customer creates and downloads it there; the documentation had said Hetzner sent one by mail on request.
- **The model catalog says which name the page of limits of Hetzner gives Qwen4 35B.** It writes `Qwen/Qwen4-35B-A3B-FP8`, and the window it names there is the one of `Qwen/Qwen4-35B-A3B`, the name of the model in the API.
- **The model catalog says where Melious states the capabilities and the maximum output of its models.** Its model list gives the `_meta` of each model without an API key as well, and the hub states a maximum output for `deepseek-v4.1-flash-1017`, `deepseek-v4.1-flash-1214` and `amazon-ergo`, where the page named only the first.

## [0.5.0] - 2026-12-15

### 🔧 Changed

- **The catalog of Melious follows its model list of 2026-12-15.** Melious lists `gemma-4-26b-a4b`, `qwen3-235b-a22b-instruct`, `qwen3.6-35b-a3b`, the guardrail model `qwen3guard-gen-8b` and the speech model `whisper-large-v3-turbo` again, which 0.4.0 took out of the catalog when its list of 2026-12-05 left them out, and the catalog holds them again. `qwen3guard-gen-8b` counts among the guardrail models now, which answer with a verdict on the safety of a prompt. The list also names three new models with tools and structured output: `kimi-k3.1-pro` and `amazon-ergo`, reasoning models Melious offers as a preview with limited capacity, and `deepseek-v4.1-flash-1214`. Google lists `gemini-transcribe-1` and `gemini-transcribe-live-1`, which the catalog names among the models the package sends nothing, since it sends Google no transcription.
- **The catalog names every model Google lists in the EU.** Six models on that list stood in none of the catalog's lists: `google/gemini-3.1-flash-image`, `google/gemini-3.8-live`, `google/gemini-3.8-flash-tts`, `google/gemini-3.8-flash-lite-tts`, `google/gemini-3.5-transcribe` and `google/gemini-3.5-transcribe-live`. `Shipped::unusable()` now names each one with the reason the package sends it no request: image generation, a live session, text to speech and speech to text. The model catalog lists them after the table of Google.

### 📚 Documentation

- **The model catalog names the live checks of all four clouds.** Its paragraph above the tables said the checks last ran on 2026-12-01 and had not reached Google yet. They ran on 2026-12-15 against IONOS, OVHcloud, Google and Melious, as the column `Checked live` of each table already showed.
- **The model catalog names the maximum output of each model where its cloud states one.** A column `Max output` stands beside `Context` in each table, read on 2026-12-06 from the catalog API of OVHcloud, the model pages of IONOS and Google and the hub of Melious. IONOS states no maximum output, and Melious states one for a single model. For the four Gemini 4 models the page says that the 1M Google states is a limit the answer shares with the input, and how much one segment of an answer holds. For an embeddings model, `Context` now names the longest input its source states, where it was empty before: `BAAI/bge-m3` and `Qwen/Qwen3-VL-Embedding-8B` at IONOS, `bge-m3` at OVHcloud, and `gemini-embedding-001`, `text-embedding-005` and `text-multilingual-embedding-002` at Google.
- **The endpoints page says how much of the cache the Google access tokens take.** One entry of the default store per service account, under `sovereign-ai:google-token:` and a hash of the account, which the next request through the account replaces once it has expired. A database or a file store therefore holds at most one token per account and needs no daily pruning for them.
- **The errors page names `InvalidCredentials` and every refusal the package makes before a request.** A key file of the Google Cloud service account that cannot be read or sign, a missing extension `openssl` and a token Google refuses end in `InvalidCredentials`, which no page named. The page also names the triggers of `EndpointNotAllowed` at the boot and the cases of `UnsupportedCapability` it left out: a model the catalog does not list or place, a task type or a transcription at Google Cloud, a request outside what Google commits to for the European Union, and a platform tool of Melious. The endpoints page and the Boost skill name `InvalidCredentials` as well.
- **The README, the Boost skill and the comment of the config file give 2026-12-15 as the day the catalog read the models of Melious**, as the catalog itself does.
- **The Boost skill names `ProviderRequestFailed`.** A cloud that answers with an error other than a rate limit, exhausted credits or quota, an overload or a failed connection, such as 401 for a missing or rejected key or 404 for an unknown model, ends the request in `ProviderRequestFailed`, and a list of providers does not fall over on it. The skill said only when a list falls over.

## [0.4.0] - 2026-12-05

### ⚠️ Breaking

- **Four models of Google leave the catalog: `google/gemini-3.6-flash`, `google/gemini-2.5-pro`, `google/gemini-2.5-flash` and `google/gemini-2.5-flash-lite`.** The documentation of Google places them in the Union, and on 2026-12-05 Google answered a request to each with a 404 for a project without access to it, `gemini-3.6-flash` at `eu` and the three of Gemini 2.5 at `europe-west1`. The catalog holds only what a request reaches, so a request to one of them is refused before it is sent, and `Shipped::unusable()` names each with the reason.

  **Upgrade:** an application whose project has access to one of them names it under `sovereign-ai.google.catalog` with its capabilities and locations, such as `'google/gemini-2.5-flash' => ['structured_output', 'tools', 'europe-west1']`.

- **`qwen3-coder-next` of Melious leaves the catalog.** Melious lists it, and on 2026-12-05 it answered every request with `overloaded`, at 03:13 and again at 05:41 UTC, also when asked again after 30, 60 and 90 seconds. Every other model of Melious answered. `Shipped::unusable()` names it with the reason, so a request with a schema, tools or embeddings to it is refused before it is sent, as for any model the catalog does not know.

  **Upgrade:** an application that gets an answer from it names it under `sovereign-ai.melious.catalog` with what it can do, such as `'qwen3-coder-next' => ['structured_output', 'tools']`.

### ✨ Added

- **`Shipped::guards()` names the guardrail models of each cloud.** `Qwen3Guard-Gen-0.6B` and `Qwen3Guard-Gen-8B` of OVHcloud answer a prompt with a verdict on its safety, such as `Safety: Safe`, rather than with an answer. They leave `Shipped::models()`, where they stood without a capability, and a prompt to them goes through as before.

### 🔧 Changed

- **The catalog of Melious follows its model list of 2026-12-05.** Melious no longer lists `gemma-4-26b-a4b`, `qwen3-235b-a22b-instruct`, `qwen3.6-35b-a3b`, the guardrail model `qwen3guard-gen-8b` and the speech model `whisper-large-v3-turbo`, and answers a request to any of them with a 404. They leave the catalog and `Shipped::transcription()`, so a request with a schema, tools or embeddings to one of them is refused before it is sent, as for any model the catalog does not know.
- **`lightonai/LightOnOCR-2-1B` of IONOS stands among the image readers.** IONOS serves it for the text of an image and says a text in the message does not condition its output, so it answered a text prompt with the prompt itself. `Shipped::imageReaders()` names it and `Shipped::models()` no longer does, and a request that needs a capability is refused as before.

### 🐛 Fixed

- **A request that Google refuses at its OpenAI-compatible endpoint names what Google said.** That endpoint writes an error as a list of one object, and the exception named only the status and its cause. `ProviderRequestFailed` now reads the message from that list as well, after the shapes of the other clouds.
- **`gemini-embedding-2` at Google answers with a vector.** Google serves this model at `embedContent` only, and the provider `google` sent it to `predict`, which Google refused with a 400. It now goes to `embedContent`, one text a request. The model takes no task type, since Google reads its task from the start of the text, so a `task_type` for it is refused with `UnsupportedCapability` before it is sent. Google cuts a text longer than the model takes, and such a text ends in an error rather than a vector of its first part, as it does at `predict`.
- **A Gemini model at Google gets the results of the tools it called.** Google's OpenAI-compatible endpoint returns a tool call of a Gemini model with a thought signature, and refuses the request that carries the results with a 400 unless the call comes back with its signature. The provider `google` keeps the signature on the tool call, in a streamed answer as well, and sends it back to Google only.
- **A refused classification no longer says that the cloud offers none.** OVHcloud and Melious list decision models, so for them the message of `UnsupportedCapability` was not true. It now reads `The package sends no classification to <cloud>, so the request was not sent.`, followed by the advice to ask one of its text models for structured output, as before.

### 📚 Documentation

- **The documentation has a page for each topic.** The start page keeps what the package does, what it needs and how it is installed, and links seven pages: sending a request, the endpoints with Google Cloud and Melious, the model catalog, the errors, token usage, the configuration, and data processing and training. Each page has its own entry in the sidebar and its own search result.
- **The pages on sending a request, errors and token usage name all four providers.** Sending a request names `melious` and `google` with their default models, the errors name the catalog key of every cloud, and token usage says that Melious reports the tokens read from a cache and the reasoning tokens, which `laravel/ai` carries as `cacheReadInputTokens` and `reasoningTokens`.
- **The section on Melious says what a model there does with a schema whose fields nobody explained.** `gpt-oss-20b` kept to the shape and answered with a question, so the instructions of an agent with structured output say what goes into each field.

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

[Unreleased]: https://github.com/pushery/sovereign-ai-for-laravel/compare/v0.9.0...HEAD
[0.9.0]: https://github.com/pushery/sovereign-ai-for-laravel/compare/v0.8.0...v0.9.0
[0.8.0]: https://github.com/pushery/sovereign-ai-for-laravel/compare/v0.7.0...v0.8.0
[0.7.0]: https://github.com/pushery/sovereign-ai-for-laravel/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/pushery/sovereign-ai-for-laravel/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/pushery/sovereign-ai-for-laravel/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/pushery/sovereign-ai-for-laravel/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/pushery/sovereign-ai-for-laravel/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/pushery/sovereign-ai-for-laravel/compare/v0.1.1...v0.2.0
[0.1.1]: https://github.com/pushery/sovereign-ai-for-laravel/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/pushery/sovereign-ai-for-laravel/releases/tag/v0.1.0
