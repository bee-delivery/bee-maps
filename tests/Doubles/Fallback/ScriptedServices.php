<?php

namespace BeeDelivery\BeeMaps\Tests\Doubles\Fallback;

use BeeDelivery\BeeMaps\Contracts\Services\Autocomplete;
use BeeDelivery\BeeMaps\Contracts\Services\Geocoding;
use BeeDelivery\BeeMaps\Contracts\Services\PlaceSearch;
use BeeDelivery\BeeMaps\Contracts\Services\RouteMatrix;
use BeeDelivery\BeeMaps\Contracts\Services\RouteOptimization;
use BeeDelivery\BeeMaps\Contracts\Services\Routing;
use BeeDelivery\BeeMaps\DTOs\Requests\AutocompleteRequest;
use BeeDelivery\BeeMaps\DTOs\Requests\GeocodeFilters;
use BeeDelivery\BeeMaps\DTOs\Requests\OptimizeWaypointsRequest;
use BeeDelivery\BeeMaps\DTOs\Requests\PlaceSearchRequest;
use BeeDelivery\BeeMaps\DTOs\Requests\RouteMatrixRequest;
use BeeDelivery\BeeMaps\DTOs\Requests\RouteRequest;
use BeeDelivery\BeeMaps\DTOs\Responses\GeocodeResult;
use BeeDelivery\BeeMaps\DTOs\Responses\GeocodeResultCollection;
use BeeDelivery\BeeMaps\DTOs\Responses\OptimizedWaypoints;
use BeeDelivery\BeeMaps\DTOs\Responses\PlaceCollection;
use BeeDelivery\BeeMaps\DTOs\Responses\Route;
use BeeDelivery\BeeMaps\DTOs\Responses\RouteMatrixEntryCollection;
use BeeDelivery\BeeMaps\DTOs\Responses\SuggestionCollection;
use BeeDelivery\BeeMaps\Support\ValueObjects\Coordinates;
use BeeDelivery\BeeMaps\Support\ValueObjects\PlaceReference;
use Closure;
use LogicException;

/**
 * Implementa os seis contratos com respostas programadas por metodo. Cada
 * handler recebe os argumentos da chamada e devolve o resultado ou lanca.
 */
final class ScriptedServices implements Autocomplete, Geocoding, PlaceSearch, RouteMatrix, RouteOptimization, Routing
{
    /** @var array<string, Closure> */
    public array $handlers = [];

    /** @var array<string, int> */
    public array $calls = [];

    private function handle(string $method, mixed ...$args): mixed
    {
        $this->calls[$method] = ($this->calls[$method] ?? 0) + 1;

        $handler = $this->handlers[$method] ?? throw new LogicException("Sem handler para {$method}.");

        return $handler(...$args);
    }

    public function suggest(AutocompleteRequest $request): SuggestionCollection
    {
        return $this->handle('suggest', $request);
    }

    public function geocode(string $query, ?GeocodeFilters $filters = null): GeocodeResultCollection
    {
        return $this->handle('geocode', $query, $filters);
    }

    public function reverse(Coordinates $coordinates): GeocodeResultCollection
    {
        return $this->handle('reverse', $coordinates);
    }

    public function lookup(PlaceReference $place): ?GeocodeResult
    {
        return $this->handle('lookup', $place);
    }

    public function search(PlaceSearchRequest $request): PlaceCollection
    {
        return $this->handle('search', $request);
    }

    public function matrix(RouteMatrixRequest $request): RouteMatrixEntryCollection
    {
        return $this->handle('matrix', $request);
    }

    public function optimize(OptimizeWaypointsRequest $request): OptimizedWaypoints
    {
        return $this->handle('optimize', $request);
    }

    public function route(RouteRequest $request): Route
    {
        return $this->handle('route', $request);
    }
}
