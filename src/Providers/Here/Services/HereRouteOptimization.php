<?php

namespace BeeDelivery\BeeMaps\Providers\Here\Services;

use BeeDelivery\BeeMaps\Contracts\Services\RouteOptimization;
use BeeDelivery\BeeMaps\DTOs\Requests\OptimizeWaypointsRequest;
use BeeDelivery\BeeMaps\DTOs\Responses\OptimizedWaypoints;
use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\Providers\Here\Mappers\HereFindSequenceMapper;
use BeeDelivery\BeeMaps\Support\Http\MapsHttpClient;
use BeeDelivery\BeeMaps\Support\ValueObjects\Distance;
use BeeDelivery\BeeMaps\Support\ValueObjects\Duration;

/**
 * Waypoints Sequence API. Diferente do HereRouting, NAO chama /v8/routes depois:
 * este contrato pede ordem e totais, e o findsequence2 devolve os dois. Uma
 * chamada upstream, nao duas.
 */
final class HereRouteOptimization implements RouteOptimization
{
    public function __construct(
        private readonly MapsHttpClient $http,
        private readonly HereFindSequenceMapper $mapper,
        private readonly string $url,
        private readonly string $apiKey,
    ) {
    }

    public function optimize(OptimizeWaypointsRequest $request): OptimizedWaypoints
    {
        $response = $this->http->get(
            Provider::Here,
            Service::RouteOptimization,
            $this->url,
            $this->mapper->toQuery(
                $request->origin,
                $request->destination,
                $request->intermediates,
                $request->mode,
                $this->apiKey,
                $request->objective,
            ),
        );

        // A ordem vem antes dos totais: `results` vazio ou sem waypoints e sem
        // solucao (NoRouteException, not_found na cadeia), a mesma classificacao
        // do HereRouting e do lado Google. Corpo 200 fora do contrato (sequencia
        // presente, totais ausentes ou ordem invalida) sai do mapper como
        // ProviderResponseException, a mesma familia que o lado Google usa.
        $order = $this->mapper->toOrder($response, count($request->intermediates));
        $totals = $this->mapper->toTotals($response);

        return new OptimizedWaypoints(
            order: $order,
            distance: new Distance($totals['distance']),
            duration: new Duration($totals['duration']),
            objective: $request->objective,
            strategy: 'here.findsequence',
        );
    }
}
