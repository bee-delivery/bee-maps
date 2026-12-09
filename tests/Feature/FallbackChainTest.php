<?php

namespace BeeDelivery\BeeMaps\Tests\Feature;

use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Facades\BeeMaps;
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
}
