<?php

declare(strict_types=1);

namespace Pushery\SovereignAi\Catalog;

use Pushery\SovereignAi\Google\Location;

/**
 * A model one of the clouds serves, with the capabilities it has and where that is written down.
 */
final readonly class Model
{
    /**
     * @param  string  $id  The id a request names in its `model` field.
     * @param  list<Capability>  $capabilities
     * @param  string  $source  The page the capabilities were read from, or `config` for a model the application added.
     * @param  list<Location>|null  $locations  The locations of Google where the model is served and its processing stays in the European Union, or null for a cloud that serves from one place.
     */
    public function __construct(
        public string $id,
        public array $capabilities,
        public string $source,
        public ?array $locations = null,
    ) {}

    public function supports(Capability $capability): bool
    {
        return in_array($capability, $this->capabilities, true);
    }

    /**
     * Whether a request to the model may go to the location. A model without locations is served
     * from the one place of its cloud.
     */
    public function servedAt(Location $location): bool
    {
        return $this->locations === null || in_array($location, $this->locations, true);
    }
}
