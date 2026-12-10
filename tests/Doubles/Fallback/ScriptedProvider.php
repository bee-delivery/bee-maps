<?php

namespace BeeDelivery\BeeMaps\Tests\Doubles\Fallback;

use BeeDelivery\BeeMaps\Contracts\Capabilities\ProvidesAutocomplete;
use BeeDelivery\BeeMaps\Contracts\Capabilities\ProvidesGeocoding;
use BeeDelivery\BeeMaps\Contracts\Capabilities\ProvidesPlaceSearch;
use BeeDelivery\BeeMaps\Contracts\Capabilities\ProvidesRouteMatrix;
use BeeDelivery\BeeMaps\Contracts\Capabilities\ProvidesRouteOptimization;
use BeeDelivery\BeeMaps\Contracts\Capabilities\ProvidesRouting;
use BeeDelivery\BeeMaps\Contracts\MapProvider;
use BeeDelivery\BeeMaps\Contracts\Services\Autocomplete;
use BeeDelivery\BeeMaps\Contracts\Services\Geocoding;
use BeeDelivery\BeeMaps\Contracts\Services\PlaceSearch;
use BeeDelivery\BeeMaps\Contracts\Services\RouteMatrix;
use BeeDelivery\BeeMaps\Contracts\Services\RouteOptimization;
use BeeDelivery\BeeMaps\Contracts\Services\Routing;
use BeeDelivery\BeeMaps\Enums\Provider;

final class ScriptedProvider implements MapProvider, ProvidesAutocomplete, ProvidesGeocoding, ProvidesPlaceSearch, ProvidesRouteMatrix, ProvidesRouteOptimization, ProvidesRouting
{
    public function __construct(
        private readonly Provider $slug,
        public readonly ScriptedServices $services = new ScriptedServices(),
    ) {
    }

    public function slug(): Provider
    {
        return $this->slug;
    }

    public function autocomplete(): Autocomplete
    {
        return $this->services;
    }

    public function geocoding(): Geocoding
    {
        return $this->services;
    }

    public function placeSearch(): PlaceSearch
    {
        return $this->services;
    }

    public function routeMatrix(): RouteMatrix
    {
        return $this->services;
    }

    public function routeOptimization(): RouteOptimization
    {
        return $this->services;
    }

    public function routing(): Routing
    {
        return $this->services;
    }
}
