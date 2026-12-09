<?php

namespace BeeDelivery\BeeMaps\Fallback;

use BeeDelivery\BeeMaps\Contracts\Services\Routing;
use BeeDelivery\BeeMaps\DTOs\Requests\RouteRequest;
use BeeDelivery\BeeMaps\DTOs\Responses\Route;
use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\MapServiceFactory;

/**
 * "Sem rota" chega como InvalidRequestException (contrato Routing), e o
 * runner ja a trata como not_found neste servico.
 */
final class FallbackRouting implements Routing
{
    public function __construct(
        private readonly MapServiceFactory $maps,
        private readonly ProviderChain $chain,
        private readonly FallbackRunner $runner,
    ) {
    }

    public function route(RouteRequest $request): Route
    {
        return $this->runner->run(
            Service::Routing,
            $this->chain,
            fn (Provider $provider) => $this->maps->routing($provider)->route($request),
            fn (Route $route) => null,
        );
    }
}
