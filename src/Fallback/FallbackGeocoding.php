<?php

namespace BeeDelivery\BeeMaps\Fallback;

use BeeDelivery\BeeMaps\Contracts\Services\Geocoding;
use BeeDelivery\BeeMaps\DTOs\Requests\GeocodeFilters;
use BeeDelivery\BeeMaps\DTOs\Responses\GeocodeResult;
use BeeDelivery\BeeMaps\DTOs\Responses\GeocodeResultCollection;
use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\MapServiceFactory;
use BeeDelivery\BeeMaps\Support\ValueObjects\Coordinates;
use BeeDelivery\BeeMaps\Support\ValueObjects\PlaceReference;

final class FallbackGeocoding implements Geocoding
{
    public function __construct(
        private readonly MapServiceFactory $maps,
        private readonly ProviderChain $chain,
        private readonly FallbackPolicy $policy,
        private readonly FallbackRunner $runner,
    ) {
    }

    public function geocode(string $query, ?GeocodeFilters $filters = null): GeocodeResultCollection
    {
        return $this->runner->run(
            Service::Geocoding,
            $this->chain,
            fn (Provider $provider) => $this->maps->geocoding($provider)->geocode($query, $filters),
            $this->judge(...),
            $this->policy->bestGeocodeScore(...),
        );
    }

    public function reverse(Coordinates $coordinates): GeocodeResultCollection
    {
        return $this->runner->run(
            Service::Geocoding,
            $this->chain,
            fn (Provider $provider) => $this->maps->geocoding($provider)->reverse($coordinates),
            $this->judge(...),
            $this->policy->bestGeocodeScore(...),
        );
    }

    /**
     * Sem cadeia: a referencia so vale no provedor que a emitiu. Passa pelo
     * runner mesmo assim, com uma cadeia de um so, para o app receber o
     * relatorio como em qualquer outra chamada.
     */
    public function lookup(PlaceReference $place): ?GeocodeResult
    {
        return $this->runner->run(
            Service::Geocoding,
            ProviderChain::of($place->provider),
            fn (Provider $provider) => $this->maps->geocoding($provider)->lookup($place),
            fn (?GeocodeResult $result) => $result === null ? FallbackReason::NotFound : null,
        );
    }

    private function judge(GeocodeResultCollection $results): ?FallbackReason
    {
        return match (true) {
            $results->isEmpty() => FallbackReason::NotFound,
            $this->policy->isWeakGeocode($results) => FallbackReason::WeakMatch,
            default => null,
        };
    }
}
