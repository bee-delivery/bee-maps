<?php

namespace BeeDelivery\BeeMaps\Tests\Feature;

use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\Exceptions\ProviderUnavailableException;
use BeeDelivery\BeeMaps\Facades\BeeMaps;
use BeeDelivery\BeeMaps\Fallback\FallbackReason;
use BeeDelivery\BeeMaps\Fallback\FallbackReport;
use BeeDelivery\BeeMaps\Fallback\ProviderChain;
use BeeDelivery\BeeMaps\Support\Events\MapRequestCompleted;
use BeeDelivery\BeeMaps\Tests\TestCase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

final class FallbackChainTest extends TestCase
{
    public function test_here_without_results_falls_back_to_google_with_real_providers(): void
    {
        Event::fake([MapRequestCompleted::class]);

        Http::fake([
            'geocode.search.hereapi.com/*' => Http::response(['items' => []]),
            'maps.googleapis.com/*' => Http::response(
                json_decode((string) file_get_contents(__DIR__.'/../Fixtures/google/geocode.json'), true),
            ),
        ]);

        $reports = [];

        $results = BeeMaps::withFallback(
            ProviderChain::of(Provider::Here, Provider::Google),
            onReport: function (FallbackReport $report) use (&$reports) {
                $reports[] = $report;
            },
        )->geocoding()->geocode('Avenida Paulista, 1000, Sao Paulo');

        $this->assertFalse($results->isEmpty());
        $this->assertSame(Provider::Google, $reports[0]->answeredBy);

        // As duas tentativas continuam aparecendo nas metricas: o fallback
        // nao esconde a chamada ao HERE.
        Event::assertDispatched(MapRequestCompleted::class, fn ($e) => $e->provider === Provider::Here);
        Event::assertDispatched(MapRequestCompleted::class, fn ($e) => $e->provider === Provider::Google);
    }

    public function test_jorzel_scenario_2_google_down_and_here_empty_rethrows_the_google_error(): void
    {
        // Cenario 2 do Jorzel, de ponta a ponta: provedores reais, juiz real e
        // colecao real. O Google cai (503) e o HERE responde sem itens. A queda
        // vence o vazio: a chamada sobe a excecao do Google, e nao uma colecao
        // vazia que o app leria como "endereco nao existe".
        Event::fake([MapRequestCompleted::class]);

        Http::fake([
            'maps.googleapis.com/*' => Http::response(['error_message' => 'indisponivel'], 503),
            'geocode.search.hereapi.com/*' => Http::response(['items' => []]),
        ]);

        $services = BeeMaps::withFallback(ProviderChain::of(Provider::Google, Provider::Here));

        try {
            $services->geocoding()->geocode('Avenida Paulista, 1000, Sao Paulo');

            $this->fail('A cadeia devia relancar a queda do Google.');
        } catch (ProviderUnavailableException $e) {
            $this->assertSame(Provider::Google, $e->provider());
            $this->assertSame(Service::Geocoding, $e->service());
            $this->assertSame(503, $e->httpStatus());
        }

        $report = $services->lastReport();

        $this->assertNotNull($report);
        $this->assertNull($report->answeredBy);
        $this->assertCount(2, $report->attempts);
        $this->assertSame(Provider::Google, $report->attempts[0]->provider);
        $this->assertSame(FallbackReason::Error, $report->attempts[0]->failure);
        $this->assertSame(Provider::Here, $report->attempts[1]->provider);
        $this->assertSame(FallbackReason::NotFound, $report->attempts[1]->failure);
    }
}
