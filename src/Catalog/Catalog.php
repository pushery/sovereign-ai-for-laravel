<?php

declare(strict_types=1);

namespace Pushery\SovereignAi\Catalog;

use Illuminate\Contracts\Config\Repository;
use Pushery\SovereignAi\Cloud;
use Pushery\SovereignAi\Exceptions\InvalidCatalog;
use Pushery\SovereignAi\Exceptions\UnsupportedCapability;
use Pushery\SovereignAi\Google\Location;

/**
 * The models of one cloud with what each can do: the ones the package ships, and the ones the
 * application names under `sovereign-ai.<cloud>.catalog`, which replace a shipped entry of the
 * same id.
 */
final readonly class Catalog
{
    /**
     * @param  array<string, Model>  $models
     */
    private function __construct(
        public Cloud $cloud,
        private array $models,
        private bool $refusesUnknownModels,
    ) {}

    /**
     * The catalog of the cloud, with the models the application adds under
     * `sovereign-ai.<cloud>.catalog`.
     *
     * An entry is read whole or refused: a key that is no model id, a value that is no list and a
     * capability the package does not know each throw. Skipped, a misspelled capability would leave
     * its model without it, over the shipped entry of the same id, and the refusal of the next
     * request that needs it would send its reader back to this setting. A setting that is missing
     * adds no model, as a cached configuration without the key has none.
     *
     * @throws InvalidCatalog
     */
    public static function for(Cloud $cloud, Repository $config): self
    {
        $models = [];

        foreach ($cloud->models() as $model) {
            $models[$model->id] = $model;
        }

        $added = $config->get("sovereign-ai.{$cloud->value}.catalog");

        if ($added !== null && ! is_array($added)) {
            throw InvalidCatalog::setting($cloud, $added);
        }

        foreach ($added ?? [] as $id => $names) {
            if (! is_string($id) || $id === '') {
                throw InvalidCatalog::modelId($cloud, $id, $names);
            }

            if (! is_array($names)) {
                throw InvalidCatalog::capabilityList($cloud, $id, $names);
            }

            $capabilities = [];
            $locations = [];

            foreach ($names as $name) {
                // A model of Google names its locations in the same list as its capabilities.
                $location = $cloud === Cloud::Google && is_string($name) ? Location::tryFrom($name) : null;

                if ($location instanceof Location) {
                    if (! in_array($location, $locations, true)) {
                        $locations[] = $location;
                    }

                    continue;
                }

                $capability = is_string($name) ? Capability::tryFrom($name) : null;

                if (! $capability instanceof Capability) {
                    throw InvalidCatalog::unknownCapability($cloud, $id, $name);
                }

                if (! in_array($capability, $capabilities, true)) {
                    $capabilities[] = $capability;
                }
            }

            if ($cloud === Cloud::Google && $locations === []) {
                throw InvalidCatalog::noLocation($cloud, $id);
            }

            $models[$id] = new Model($id, $capabilities, 'config', $cloud === Cloud::Google ? $locations : null);
        }

        return new self($cloud, $models, $config->get('sovereign-ai.providers.refuse_unknown_models') !== false);
    }

    /**
     * The entry of a model, or null where the catalog names none.
     *
     * Melious steers the routing of a request with a suffix on the model: `:speed`, `:price` or
     * `:eco`. The model behind it is the same, so such an id reads the entry of the model without
     * the suffix where it has no entry of its own. The request still names the suffix.
     */
    public function model(string $id): ?Model
    {
        return $this->models[$id] ?? $this->models[$this->withoutRouting($id)] ?? null;
    }

    /**
     * Refuse a request that needs a capability the model does not have, before it is sent.
     *
     * A model the catalog does not name is refused as well, unless the application switched that
     * off with `sovereign-ai.providers.refuse_unknown_models`: whether it can do what the request
     * needs is then not known. The models of Shipped::imageReaders() stand beside the catalog, and
     * an image is what they take.
     *
     * @throws UnsupportedCapability
     */
    public function assertSupports(string $model, Capability $capability): void
    {
        $entry = $this->model($model);

        if (! $entry instanceof Model) {
            $readsImages = in_array($this->withoutRouting($model), Shipped::imageReaders($this->cloud), true);

            if ($this->refusesUnknownModels && (! $readsImages || $capability !== Capability::ImageInput)) {
                throw UnsupportedCapability::unknownModel($this->cloud, $model, $capability);
            }

            return;
        }

        if (! $entry->supports($capability)) {
            throw UnsupportedCapability::missing($this->cloud, $entry, $capability);
        }
    }

    /**
     * Refuse a request to a model at a location where the catalog does not place it, before it is
     * sent: Google does not serve the model there, or does not say that its processing there stays
     * in the European Union.
     *
     * A model the catalog does not name is refused whatever
     * `sovereign-ai.providers.refuse_unknown_models` says, because where its processing happens is
     * not known.
     *
     * @throws UnsupportedCapability
     */
    public function assertServedAt(string $model, Location $location): void
    {
        $entry = $this->model($model);

        if (! $entry instanceof Model) {
            throw UnsupportedCapability::unplacedModel($this->cloud, $model, $location);
        }

        if (! $entry->servedAt($location)) {
            throw UnsupportedCapability::location($this->cloud, $entry, $location);
        }
    }

    /**
     * The id of a model without the suffix that steers the routing of Melious.
     */
    private function withoutRouting(string $id): string
    {
        if ($this->cloud === Cloud::Melious && preg_match('/^(.+):(?:speed|price|eco)$/D', $id, $routed) === 1) {
            return $routed[1];
        }

        return $id;
    }
}
