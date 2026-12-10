<?php

namespace BeeDelivery\BeeMaps\Tests\Unit\Fallback;

use BeeDelivery\BeeMaps\DTOs\Responses\GeocodeResult;
use BeeDelivery\BeeMaps\DTOs\Responses\GeocodeResultCollection;
use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\Fallback\FallbackGeocoding;
use BeeDelivery\BeeMaps\Fallback\FallbackPolicy;
use BeeDelivery\BeeMaps\Fallback\FallbackReason;
use BeeDelivery\BeeMaps\Fallback\FallbackReport;
use BeeDelivery\BeeMaps\Fallback\FallbackRunner;
use BeeDelivery\BeeMaps\Fallback\ProviderChain;
use BeeDelivery\BeeMaps\MapServiceFactory;
use BeeDelivery\BeeMaps\Providers\ProviderRegistry;
use BeeDelivery\BeeMaps\Support\ValueObjects\Address;
use BeeDelivery\BeeMaps\Support\ValueObjects\Coordinates;
use BeeDelivery\BeeMaps\Support\ValueObjects\PlaceReference;
use BeeDelivery\BeeMaps\Tests\Doubles\Fallback\ScriptedProvider;
use BeeDelivery\BeeMaps\Tests\TestCase;

final class FallbackGeocodingTest extends TestCase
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

    private function geocoding(?float $minScore = null): FallbackGeocoding
    {
        return new FallbackGeocoding(
            new MapServiceFactory(new ProviderRegistry([$this->here, $this->google])),
            ProviderChain::of(Provider::Here, Provider::Google),
            new FallbackPolicy($minScore),
            new FallbackRunner(function (FallbackReport $report) {
                $this->reports[] = $report;
            }),
        );
    }

    private static function geocodeResult(string $label, ?float $score = null): GeocodeResult
    {
        return new GeocodeResult(
            new Address(null, null, null, null, null, null, null, $label),
            new Coordinates(-23.5, -46.6),
            false,
            $score,
            null,
        );
    }

    public function test_empty_geocode_falls_back_to_the_next(): void
    {
        $this->here->services->handlers['geocode'] = fn () => new GeocodeResultCollection();
        $this->google->services->handlers['geocode'] = fn () => new GeocodeResultCollection(self::geocodeResult('google'));

        $result = $this->geocoding()->geocode('Rua A, 10');

        $this->assertSame('google', $result->first()?->address->formatted);
        $this->assertSame(Provider::Google, $this->reports[0]->answeredBy);
        $this->assertSame(FallbackReason::NotFound, $this->reports[0]->attempts[0]->failure);
    }

    public function test_geocode_passes_the_query_through(): void
    {
        $received = null;
        $this->here->services->handlers['geocode'] = function (string $query) use (&$received) {
            $received = $query;

            return new GeocodeResultCollection(self::geocodeResult('here'));
        };

        $this->geocoding()->geocode('Rua B, 20');

        $this->assertSame('Rua B, 20', $received);
        $this->assertArrayNotHasKey('geocode', $this->google->services->calls);
    }

    public function test_weak_geocode_falls_back_when_the_threshold_is_on(): void
    {
        $this->here->services->handlers['geocode'] = fn () => new GeocodeResultCollection(self::geocodeResult('here', 0.4));
        $this->google->services->handlers['geocode'] = fn () => new GeocodeResultCollection(self::geocodeResult('google'));

        $result = $this->geocoding(0.8)->geocode('Rua A, 10');

        $this->assertSame('google', $result->first()?->address->formatted);
        $this->assertSame(FallbackReason::WeakMatch, $this->reports[0]->attempts[0]->failure);
    }

    public function test_weak_geocode_is_kept_when_the_next_finds_nothing(): void
    {
        $this->here->services->handlers['geocode'] = fn () => new GeocodeResultCollection(self::geocodeResult('here', 0.4));
        $this->google->services->handlers['geocode'] = fn () => new GeocodeResultCollection();

        $result = $this->geocoding(0.8)->geocode('Rua A, 10');

        $this->assertSame('here', $result->first()?->address->formatted);
        $this->assertSame(Provider::Here, $this->reports[0]->weakResultFrom);
    }

    public function test_among_weak_geocodes_the_one_with_the_highest_score_is_kept(): void
    {
        $this->here->services->handlers['geocode'] = fn () => new GeocodeResultCollection(self::geocodeResult('here', 0.3));
        $this->google->services->handlers['geocode'] = fn () => new GeocodeResultCollection(
            self::geocodeResult('google-baixo', 0.2),
            self::geocodeResult('google', 0.79),
        );

        $result = $this->geocoding(0.8)->geocode('Rua A, 10');

        $this->assertSame('google', $result->all()[1]->address->formatted);
        $this->assertNull($this->reports[0]->answeredBy);
        $this->assertSame(Provider::Google, $this->reports[0]->weakResultFrom);
    }

    public function test_low_score_does_not_fall_back_when_the_threshold_is_off(): void
    {
        $this->here->services->handlers['geocode'] = fn () => new GeocodeResultCollection(self::geocodeResult('here', 0.1));

        $result = $this->geocoding()->geocode('Rua A, 10');

        $this->assertSame('here', $result->first()?->address->formatted);
        $this->assertArrayNotHasKey('geocode', $this->google->services->calls);
    }

    public function test_empty_reverse_falls_back_to_the_next(): void
    {
        $this->here->services->handlers['reverse'] = fn () => new GeocodeResultCollection();
        $this->google->services->handlers['reverse'] = fn () => new GeocodeResultCollection(self::geocodeResult('google'));

        $result = $this->geocoding()->reverse(new Coordinates(-23.5, -46.6));

        $this->assertSame('google', $result->first()?->address->formatted);
        $this->assertSame(Service::Geocoding, $this->reports[0]->service);
    }

    public function test_lookup_goes_straight_to_the_provider_of_the_reference(): void
    {
        $this->google->services->handlers['lookup'] = fn () => self::geocodeResult('google');

        $result = $this->geocoding()->lookup(new PlaceReference(Provider::Google, 'ChIJ123'));

        $this->assertSame('google', $result?->address->formatted);
        $this->assertArrayNotHasKey('lookup', $this->here->services->calls);
        $this->assertSame(Provider::Google, $this->reports[0]->answeredBy);
    }

    public function test_lookup_not_found_returns_null_without_trying_others(): void
    {
        $this->here->services->handlers['lookup'] = fn () => null;

        $result = $this->geocoding()->lookup(new PlaceReference(Provider::Here, 'here:af:1'));

        $this->assertNull($result);
        $this->assertArrayNotHasKey('lookup', $this->google->services->calls);
        $this->assertSame(FallbackReason::NotFound, $this->reports[0]->attempts[0]->failure);
    }
}
