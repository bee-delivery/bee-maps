<?php

namespace BeeDelivery\BeeMaps\Tests\Unit\Fallback;

use BeeDelivery\BeeMaps\Contracts\Services\Autocomplete;
use BeeDelivery\BeeMaps\Contracts\Services\Geocoding;
use BeeDelivery\BeeMaps\Contracts\Services\PlaceSearch;
use BeeDelivery\BeeMaps\Contracts\Services\RouteMatrix;
use BeeDelivery\BeeMaps\Contracts\Services\RouteOptimization;
use BeeDelivery\BeeMaps\Contracts\Services\Routing;
use BeeDelivery\BeeMaps\DTOs\Requests\AutocompleteRequest;
use BeeDelivery\BeeMaps\DTOs\Requests\OptimizeWaypointsRequest;
use BeeDelivery\BeeMaps\DTOs\Requests\PlaceSearchRequest;
use BeeDelivery\BeeMaps\DTOs\Requests\RouteMatrixRequest;
use BeeDelivery\BeeMaps\DTOs\Requests\RouteRequest;
use BeeDelivery\BeeMaps\DTOs\Responses\OptimizedWaypoints;
use BeeDelivery\BeeMaps\DTOs\Responses\Place;
use BeeDelivery\BeeMaps\DTOs\Responses\PlaceCollection;
use BeeDelivery\BeeMaps\DTOs\Responses\Route;
use BeeDelivery\BeeMaps\DTOs\Responses\RouteMatrixEntry;
use BeeDelivery\BeeMaps\DTOs\Responses\RouteMatrixEntryCollection;
use BeeDelivery\BeeMaps\DTOs\Responses\Suggestion;
use BeeDelivery\BeeMaps\DTOs\Responses\SuggestionCollection;
use BeeDelivery\BeeMaps\Enums\OptimizationObjective;
use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\Exceptions\InvalidRequestException;
use BeeDelivery\BeeMaps\Exceptions\NoRouteException;
use BeeDelivery\BeeMaps\Exceptions\ProviderUnavailableException;
use BeeDelivery\BeeMaps\Fallback\FallbackReason;
use BeeDelivery\BeeMaps\Fallback\FallbackReport;
use BeeDelivery\BeeMaps\Fallback\FallbackServices;
use BeeDelivery\BeeMaps\Fallback\ProviderChain;
use BeeDelivery\BeeMaps\MapServiceFactory;
use BeeDelivery\BeeMaps\Providers\ProviderRegistry;
use BeeDelivery\BeeMaps\Support\ValueObjects\Address;
use BeeDelivery\BeeMaps\Support\ValueObjects\Coordinates;
use BeeDelivery\BeeMaps\Support\ValueObjects\Distance;
use BeeDelivery\BeeMaps\Support\ValueObjects\Duration;
use BeeDelivery\BeeMaps\Tests\Doubles\Fallback\ScriptedProvider;
use BeeDelivery\BeeMaps\Tests\TestCase;

final class FallbackServicesTest extends TestCase
{
    private ScriptedProvider $here;

    private ScriptedProvider $google;

    /** @var list<FallbackReport> */
    private array $reports = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->here = new ScriptedProvider(Provider::Here);
        $this->google = new ScriptedProvider(Provider::Google);
    }

    private function services(): FallbackServices
    {
        return (new MapServiceFactory(new ProviderRegistry([$this->here, $this->google])))
            ->withFallback(
                ProviderChain::of(Provider::Here, Provider::Google),
                onReport: function (FallbackReport $report) {
                    $this->reports[] = $report;
                },
            );
    }

    private static function point(): Coordinates
    {
        return new Coordinates(-23.5, -46.6);
    }

    private static function route(int $meters): Route
    {
        return new Route(new Distance($meters), new Duration(60), null);
    }

    private static function matrix(bool $reachable): RouteMatrixEntryCollection
    {
        return new RouteMatrixEntryCollection(
            new RouteMatrixEntry(0, 0, new Distance(0), new Duration(0), $reachable),
        );
    }

    public function test_every_service_implements_its_contract(): void
    {
        $services = $this->services();

        $this->assertInstanceOf(Autocomplete::class, $services->autocomplete());
        $this->assertInstanceOf(Geocoding::class, $services->geocoding());
        $this->assertInstanceOf(PlaceSearch::class, $services->placeSearch());
        $this->assertInstanceOf(Routing::class, $services->routing());
        $this->assertInstanceOf(RouteMatrix::class, $services->routeMatrix());
        $this->assertInstanceOf(RouteOptimization::class, $services->routeOptimization());
    }

    public function test_empty_autocomplete_falls_back(): void
    {
        $this->here->services->handlers['suggest'] = fn () => new SuggestionCollection();
        $this->google->services->handlers['suggest'] = fn () => new SuggestionCollection(
            new Suggestion(null, 'Rua A', 'Rua A', 'Sao Paulo', false, null),
        );

        $result = $this->services()->autocomplete()->suggest(new AutocompleteRequest('Rua A'));

        $this->assertSame('Rua A', $result->first()?->description);
        $this->assertSame(Service::Autocomplete, $this->reports[0]->service);
        $this->assertSame(Provider::Google, $this->reports[0]->answeredBy);
    }

    public function test_empty_place_search_falls_back(): void
    {
        $this->here->services->handlers['search'] = fn () => new PlaceCollection();
        $this->google->services->handlers['search'] = fn () => new PlaceCollection(new Place(
            null,
            'Farmacia',
            new Address(null, null, null, null, null, null, null, 'Rua A'),
            self::point(),
        ));

        $result = $this->services()->placeSearch()->search(new PlaceSearchRequest('farmacia', self::point()));

        $this->assertCount(1, $result);
        $this->assertSame(Service::PlaceSearch, $this->reports[0]->service);
    }

    public function test_routing_without_route_falls_back(): void
    {
        $this->here->services->handlers['route'] = fn () => throw new NoRouteException('sem rota');
        $this->google->services->handlers['route'] = fn () => self::route(1500);

        $route = $this->services()->routing()->route(new RouteRequest(self::point(), self::point()));

        $this->assertSame(1500, $route->distance->meters);
        $this->assertSame(Service::Routing, $this->reports[0]->service);
        $this->assertSame(FallbackReason::NotFound, $this->reports[0]->attempts[0]->failure);
    }

    public function test_routing_with_a_malformed_request_is_invalid_request(): void
    {
        $this->here->services->handlers['route'] = fn () => throw new InvalidRequestException('malformada');
        $this->google->services->handlers['route'] = fn () => self::route(1500);

        $this->services()->routing()->route(new RouteRequest(self::point(), self::point()));

        $this->assertSame(FallbackReason::InvalidRequest, $this->reports[0]->attempts[0]->failure);
    }

    public function test_routing_with_provider_down_falls_back(): void
    {
        $this->here->services->handlers['route'] = fn () => throw new ProviderUnavailableException(Provider::Here, Service::Routing, 'timeout', 0);
        $this->google->services->handlers['route'] = fn () => self::route(900);

        $route = $this->services()->routing()->route(new RouteRequest(self::point(), self::point()));

        $this->assertSame(900, $route->distance->meters);
        $this->assertSame(Service::Routing, $this->reports[0]->service);
        $this->assertSame(FallbackReason::Error, $this->reports[0]->attempts[0]->failure);
    }

    public function test_matrix_without_any_reachable_cell_falls_back(): void
    {
        $this->here->services->handlers['matrix'] = fn () => self::matrix(false);
        $this->google->services->handlers['matrix'] = fn () => self::matrix(true);

        $result = $this->services()->routeMatrix()->matrix(new RouteMatrixRequest([self::point()], [self::point()]));

        $this->assertTrue($result->all()[0]->reachable);
        $this->assertSame(Service::RouteMatrix, $this->reports[0]->service);
        $this->assertSame(Provider::Google, $this->reports[0]->answeredBy);
    }

    public function test_matrix_with_some_reachable_cell_does_not_fall_back(): void
    {
        $this->here->services->handlers['matrix'] = fn () => new RouteMatrixEntryCollection(
            new RouteMatrixEntry(0, 0, new Distance(0), new Duration(0), true),
            new RouteMatrixEntry(0, 1, new Distance(0), new Duration(0), false),
        );

        $this->services()->routeMatrix()->matrix(new RouteMatrixRequest([self::point()], [self::point(), self::point()]));

        $this->assertArrayNotHasKey('matrix', $this->google->services->calls);
        $this->assertSame(Service::RouteMatrix, $this->reports[0]->service);
        $this->assertSame(Provider::Here, $this->reports[0]->answeredBy);
    }

    public function test_optimization_without_solution_falls_back(): void
    {
        $this->here->services->handlers['optimize'] = fn () => throw new NoRouteException('sem solucao');
        $this->google->services->handlers['optimize'] = fn () => new OptimizedWaypoints(
            [0],
            new Distance(100),
            new Duration(10),
            OptimizationObjective::MinTravelTime,
            'google.routes',
        );

        $result = $this->services()->routeOptimization()->optimize(
            new OptimizeWaypointsRequest(self::point(), null, [self::point()]),
        );

        $this->assertSame('google.routes', $result->strategy);
        $this->assertSame(Service::RouteOptimization, $this->reports[0]->service);
        $this->assertSame(FallbackReason::NotFound, $this->reports[0]->attempts[0]->failure);
    }

    public function test_last_report_is_null_before_any_call_and_follows_the_latest_call(): void
    {
        $this->google->services->handlers['route'] = fn () => self::route(900);
        $services = $this->services();

        $this->assertNull($services->lastReport());

        $this->here->services->handlers['route'] = fn () => self::route(100);
        $services->routing()->route(new RouteRequest(self::point(), self::point()));
        $this->assertSame(Provider::Here, $services->lastReport()?->answeredBy);

        $this->here->services->handlers['route'] = fn () => throw new ProviderUnavailableException(Provider::Here, Service::Routing, 'timeout', 0);
        $services->routing()->route(new RouteRequest(self::point(), self::point()));
        $this->assertSame(Provider::Google, $services->lastReport()?->answeredBy);
        $this->assertSame($this->reports[1], $services->lastReport());
    }

    public function test_on_report_is_optional(): void
    {
        $this->here->services->handlers['route'] = fn () => self::route(10);

        $route = (new MapServiceFactory(new ProviderRegistry([$this->here])))
            ->withFallback(ProviderChain::of(Provider::Here))
            ->routing()
            ->route(new RouteRequest(self::point(), self::point()));

        $this->assertSame(10, $route->distance->meters);
    }

    public function test_provider_missing_from_the_registry_is_a_config_error_and_falls_back(): void
    {
        // Cadeia configurada com um provedor que este ambiente nao registrou
        // (ex.: OSRM ligado no Redis antes do deploy): nao pode derrubar a chamada.
        $this->google->services->handlers['route'] = fn () => self::route(700);

        $route = (new MapServiceFactory(new ProviderRegistry([$this->google])))
            ->withFallback(ProviderChain::of(Provider::Here, Provider::Google), onReport: function (FallbackReport $report) {
                $this->reports[] = $report;
            })
            ->routing()
            ->route(new RouteRequest(self::point(), self::point()));

        $this->assertSame(700, $route->distance->meters);
        $this->assertSame(FallbackReason::ConfigError, $this->reports[0]->attempts[0]->failure);
    }
}
