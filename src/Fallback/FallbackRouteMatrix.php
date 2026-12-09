<?php

namespace BeeDelivery\BeeMaps\Fallback;

use BeeDelivery\BeeMaps\Contracts\Services\RouteMatrix;
use BeeDelivery\BeeMaps\DTOs\Requests\RouteMatrixRequest;
use BeeDelivery\BeeMaps\DTOs\Responses\RouteMatrixEntryCollection;
use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\MapServiceFactory;

/**
 * So a matriz sem NENHUMA celula alcancavel passa adiante. Celula isolada sem
 * rota e informacao (o ponto e inacessivel), nao falha do provedor.
 */
final class FallbackRouteMatrix implements RouteMatrix
{
    public function __construct(
        private readonly MapServiceFactory $maps,
        private readonly ProviderChain $chain,
        private readonly FallbackRunner $runner,
    ) {
    }

    public function matrix(RouteMatrixRequest $request): RouteMatrixEntryCollection
    {
        return $this->runner->run(
            Service::RouteMatrix,
            $this->chain,
            fn (Provider $provider) => $this->maps->routeMatrix($provider)->matrix($request),
            function (RouteMatrixEntryCollection $entries): ?FallbackReason {
                foreach ($entries as $entry) {
                    if ($entry->reachable) {
                        return null;
                    }
                }

                return FallbackReason::NotFound;
            },
        );
    }
}
