<?php

namespace BeeDelivery\BeeMaps\Tests\Feature;

use BeeDelivery\BeeMaps\DTOs\Requests\OptimizeWaypointsRequest;
use BeeDelivery\BeeMaps\Enums\OptimizationObjective;
use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\Exceptions\NoRouteException;
use BeeDelivery\BeeMaps\Exceptions\ProviderRequestException;
use BeeDelivery\BeeMaps\Exceptions\ProviderResponseException;
use BeeDelivery\BeeMaps\MapServiceFactory;
use BeeDelivery\BeeMaps\Support\ValueObjects\Coordinates;
use BeeDelivery\BeeMaps\Tests\TestCase;
use Illuminate\Support\Facades\Http;

final class HereRouteOptimizationTest extends TestCase
{
    private function fake(): void
    {
        Http::fake(['wps.hereapi.com/*' => Http::response(
            json_decode(file_get_contents(__DIR__ . '/../Fixtures/here/findsequence-otimizacao.json'), true),
            200,
        )]);
    }

    private function request(?Coordinates $destination, OptimizationObjective $objective): OptimizeWaypointsRequest
    {
        return new OptimizeWaypointsRequest(
            origin: new Coordinates(-23.5615, -46.6562),
            destination: $destination,
            intermediates: [
                new Coordinates(-23.5505, -46.6333),
                new Coordinates(-23.587, -46.657),
                new Coordinates(-23.532, -46.639),
            ],
            objective: $objective,
        );
    }

    public function test_returns_order_and_totals_in_a_single_call(): void
    {
        $this->fake();

        $result = $this->app->make(MapServiceFactory::class)
            ->routeOptimization(Provider::Here)
            ->optimize($this->request(new Coordinates(-23.598, -46.686), OptimizationObjective::MinDistance));

        // A fixture visita destination3, destination1, destination2 — que sao os
        // intermediarios 2, 0 e 1.
        $this->assertSame([2, 0, 1], $result->order);
        $this->assertSame(23787, $result->distance->meters);
        $this->assertSame(3058, $result->duration->seconds);
        $this->assertSame('here.findsequence', $result->strategy);

        // Diferente do Routing, aqui NAO ha segunda chamada ao /v8/routes: o
        // contrato pede ordem e totais, e o findsequence2 devolve os dois.
        Http::assertSentCount(1);
    }

    public function test_the_objective_goes_in_the_query(): void
    {
        $this->fake();

        $this->app->make(MapServiceFactory::class)
            ->routeOptimization(Provider::Here)
            ->optimize($this->request(new Coordinates(-23.598, -46.686), OptimizationObjective::MinTravelTime));

        Http::assertSent(function ($request): bool {
            $this->assertStringContainsString('improveFor=time', $request->url());

            return true;
        });
    }

    public function test_an_open_tour_sends_no_end(): void
    {
        $this->fake();

        $this->app->make(MapServiceFactory::class)
            ->routeOptimization(Provider::Here)
            ->optimize($this->request(null, OptimizationObjective::MinDistance));

        Http::assertSent(function ($request): bool {
            $this->assertStringNotContainsString('end=', $request->url());

            return true;
        });
    }

    public function test_empty_results_is_no_solution(): void
    {
        // Mesmo corpo vazio que o HereRouting trata como sem rota: aqui tambem
        // e NoRouteException (not_found na cadeia), nao resposta quebrada. O
        // lado Google faz o mesmo com rotas vazias (ParidadeRouteOptimizationTest).
        Http::fake(['wps.hereapi.com/*' => Http::response(['results' => []], 200)]);

        try {
            $this->app->make(MapServiceFactory::class)
                ->routeOptimization(Provider::Here)
                ->optimize($this->request(new Coordinates(-23.598, -46.686), OptimizationObjective::MinDistance));

            $this->fail('resposta sem resultado devia ter lancado');
        } catch (NoRouteException $e) {
            $this->assertStringContainsString('sequencia', $e->getMessage());
        }
    }

    public function test_an_incomplete_order_becomes_a_provider_exception(): void
    {
        Http::fake(['wps.hereapi.com/*' => Http::response(['results' => [[
            'waypoints' => [
                ['id' => 'start', 'sequence' => 0],
                ['id' => 'destination1', 'sequence' => 1],
                ['id' => 'destination2', 'sequence' => 2],
                ['id' => 'end', 'sequence' => 3],
            ],
            'distance' => '1000',
            'time' => '100',
        ]]], 200)]);

        $this->expectException(ProviderResponseException::class);
        $this->expectExceptionMessageMatches('/2 de 3/');

        $this->app->make(MapServiceFactory::class)
            ->routeOptimization(Provider::Here)
            ->optimize($this->request(new Coordinates(-23.598, -46.686), OptimizationObjective::MinDistance));
    }

    public function test_missing_totals_become_a_provider_exception(): void
    {
        Http::fake(['wps.hereapi.com/*' => Http::response(['results' => [[
            'waypoints' => [
                ['id' => 'start', 'sequence' => 0],
                ['id' => 'destination1', 'sequence' => 1],
                ['id' => 'destination2', 'sequence' => 2],
                ['id' => 'destination3', 'sequence' => 3],
                ['id' => 'end', 'sequence' => 4],
            ],
        ]]], 200)]);

        $this->expectException(ProviderResponseException::class);

        $this->app->make(MapServiceFactory::class)
            ->routeOptimization(Provider::Here)
            ->optimize($this->request(new Coordinates(-23.598, -46.686), OptimizationObjective::MinDistance));
    }

    public function test_a_broken_response_keeps_provider_service_and_status(): void
    {
        // Sequencia completa, sem os totais: corpo fora do contrato.
        Http::fake(['wps.hereapi.com/*' => Http::response(['results' => [[
            'waypoints' => [
                ['id' => 'start', 'sequence' => 0],
                ['id' => 'destination1', 'sequence' => 1],
                ['id' => 'destination2', 'sequence' => 2],
                ['id' => 'destination3', 'sequence' => 3],
                ['id' => 'end', 'sequence' => 4],
            ],
        ]]], 200)]);

        try {
            $this->app->make(MapServiceFactory::class)
                ->routeOptimization(Provider::Here)
                ->optimize($this->request(new Coordinates(-23.598, -46.686), OptimizationObjective::MinDistance));

            $this->fail('Devia lancar ProviderResponseException.');
        } catch (ProviderResponseException $e) {
            $this->assertSame(Service::RouteOptimization, $e->service());
            $this->assertSame(200, $e->httpStatus());
        }
    }

    public function test_totals_without_a_sequence_is_no_solution(): void
    {
        Http::fake(['wps.hereapi.com/*' => Http::response(['results' => [[
            'waypoints' => [],
            'distance' => '1000',
            'time' => '100',
        ]]], 200)]);

        $this->expectException(NoRouteException::class);

        $this->app->make(MapServiceFactory::class)
            ->routeOptimization(Provider::Here)
            ->optimize($this->request(new Coordinates(-23.598, -46.686), OptimizationObjective::MinDistance));
    }
}
