<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Sovereign AI for Laravel
    |--------------------------------------------------------------------------
    |
    | IONOS AI Model Hub, OVHcloud AI Endpoints, Melious and the endpoints of
    | Google Cloud in the European Union as providers of the Laravel AI SDK.
    | Published to config/sovereign-ai.php with
    | `php artisan vendor:publish --tag=sovereign-ai-config`.
    |
    | Read environment values with env() here and nowhere else. Outside a config
    | file env() returns null the moment the host app caches its config, so the
    | value silently collapses to its default in production and nowhere else.
    |
    */

    'providers' => [

        /*
        | The clouds registered in `ai.providers`, each under its own name. An
        | application removes a cloud it has no contract with, which leaves that
        | name free, and adds `google` to send to Google Cloud. A name this
        | package does not know stops the boot.
        */
        'register' => ['ionos', 'ovhcloud', 'melious'],

        /*
        | A request that needs structured output, tool calls or embeddings from a
        | model the catalog does not name is refused before it is sent, because
        | whether the model can do it is not known. Set this to false to send such
        | a request anyway. A model the catalog names without the capability is
        | refused either way.
        */
        'refuse_unknown_models' => true,

        /*
        | The seconds a request waits for its cloud when `laravel/ai` sends it
        | without a timeout, such as the prompt that titles a remembered
        | conversation; `laravel/ai` waits 60 there. Every other request carries a
        | timeout of its own, which this does not change: an agent waits 60 seconds
        | unless `#[Timeout]`, a `timeout()` method or `timeout:` on `prompt()`
        | names another, and embeddings and a transcription wait 30 unless
        | `timeout:` or `->timeout()` names another. Read typed and held to a
        | floor of 1, so a value no timeout can use lands on 60 rather than on no
        | limit.
        */
        'timeout' => is_numeric($timeout = env('SOVEREIGN_AI_TIMEOUT')) && (int) $timeout >= 1
            ? (int) $timeout
            : 60,

    ],

    /*
    | IONOS AI Model Hub, served from its data center in Berlin. The key is a
    | token from the IONOS Token Manager. The URL must be one of the endpoints
    | the package allows for IONOS; any other value stops the boot.
    */
    'ionos' => [
        'key' => env('SOVEREIGN_AI_IONOS_KEY'),
        'url' => 'https://openai.inference.de-txl.ionos.com/v1',
        'models' => [
            'text' => [
                'default' => 'meta-llama/Llama-3.3-70B-Instruct',
            ],
            'embeddings' => [
                'default' => 'BAAI/bge-m3',
            ],
        ],

        /*
        | Models the catalog does not name, or names with less than they can do
        | today, each with the list of its capabilities: structured_output, tools,
        | embeddings. An entry here replaces the catalog's entry of the same model,
        | and an entry the package cannot read, such as a capability by another
        | name, stops the boot.
        |
        |     'vendor/model' => ['structured_output', 'tools'],
        */
        'catalog' => [],
    ],

    /*
    | OVHcloud AI Endpoints. The key is an access key of a Public Cloud project.
    | The URL must be one of the endpoints the package allows for OVHcloud; any
    | other value stops the boot.
    */
    'ovhcloud' => [
        'key' => env('SOVEREIGN_AI_OVHCLOUD_KEY'),
        'url' => 'https://oai.endpoints.kepler.ai.cloud.ovh.net/v1',
        'models' => [
            'text' => [
                'default' => 'Mistral-Small-3.2-24B-Instruct-2506',
            ],
            'embeddings' => [
                'default' => 'bge-m3',
            ],
        ],

        /*
        | Models the catalog does not name, or names with less than they can do
        | today, in the same form as for IONOS above.
        */
        'catalog' => [],
    ],

    /*
    | Google Cloud (Gemini Enterprise Agent Platform), only through its
    | endpoints in the European Union. Google keeps the processing of a
    | request within the Union for the models and locations the catalog
    | names; it is a company under US law, so this is processing in the EU,
    | not a sovereign cloud. Registered only once `google` is added to
    | `sovereign-ai.providers.register`.
    |
    | The project is the id of the Google Cloud project. The location is `eu`,
    | the multi-region that serves Gemini 3 and later, or one of the regions
    | europe-west1, europe-west3, europe-west4, europe-west8, europe-west9,
    | europe-north1, europe-central2 and europe-southwest1, which serve
    | Gemini 2.5; any other location stops the boot. The credentials are the
    | path of the JSON key file of a service account with the role
    | roles/aiplatform.user, which signs in for a token an hour.
    */
    'google' => [
        'project' => env('SOVEREIGN_AI_GOOGLE_PROJECT'),
        'location' => env('SOVEREIGN_AI_GOOGLE_LOCATION', 'eu'),
        'credentials' => env('SOVEREIGN_AI_GOOGLE_CREDENTIALS'),
        'models' => [
            'text' => [
                'default' => 'google/gemini-3.5-flash',
            ],
            'embeddings' => [
                'default' => 'gemini-embedding-2',
            ],
        ],

        /*
        | Models the catalog does not name, each with its capabilities and the
        | locations where Google serves it and keeps its processing in the
        | Union, in one list. An entry without a location stops the boot.
        |
        |     'google/gemini-x' => ['structured_output', 'tools', 'eu'],
        */
        'catalog' => [],
    ],

    /*
    | Melious, a company in Saarbrücken whose inference runs only at the
    | partners its data processing agreement lists, all in the European
    | Union. The key is an API key of a Melious account with that agreement
    | in place. The URL must be the endpoint the package allows for Melious;
    | any other value stops the boot. The catalog holds the models Melious
    | listed on 2026-12-01, and the package names no default model for it:
    | name the default models here or the model in the agent. A tool of the
    | Melious platform, such as web-search, is refused before the request is
    | sent.
    */
    'melious' => [
        'key' => env('SOVEREIGN_AI_MELIOUS_KEY'),
        'url' => 'https://api.melious.ai/v1',
        'models' => [
            'text' => [
                'default' => is_string($model = env('SOVEREIGN_AI_MELIOUS_MODEL')) && trim($model) !== '' ? trim($model) : null,
            ],
            'embeddings' => [
                'default' => is_string($model = env('SOVEREIGN_AI_MELIOUS_EMBEDDINGS_MODEL')) && trim($model) !== '' ? trim($model) : null,
            ],
        ],

        /*
        | Models the catalog does not name, or names with less than they can do
        | today, in the same form as for IONOS above. Melious lists its models
        | with their capabilities on its public hub (melious.ai/hub/models) and
        | its pricing page; only `json_schema` needs the key, in the `_meta` of
        | its model list. A model named with `:speed`, `:price` or `:eco` reads
        | the entry of the model without the suffix unless it has one of its own.
        */
        'catalog' => [],
    ],

];
