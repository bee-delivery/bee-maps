<?php

namespace BeeDelivery\BeeMaps\Fallback;

use BeeDelivery\BeeMaps\Contracts\Services\PlaceSearch;
use BeeDelivery\BeeMaps\DTOs\Requests\PlaceSearchRequest;
use BeeDelivery\BeeMaps\DTOs\Responses\PlaceCollection;
use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\MapServiceFactory;

final class FallbackPlaceSearch implements PlaceSearch
{
    public function __construct(
        private readonly MapServiceFactory $maps,
        private readonly ProviderChain $chain,
        private readonly FallbackRunner $runner,
    ) {
    }

    public function search(PlaceSearchRequest $request): PlaceCollection
    {
        return $this->runner->run(
            Service::PlaceSearch,
            $this->chain,
            fn (Provider $provider) => $this->maps->placeSearch($provider)->search($request),
            fn (PlaceCollection $places) => $places->isEmpty() ? FallbackReason::NotFound : null,
        );
    }
}
