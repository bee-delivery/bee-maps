<?php

namespace BeeDelivery\BeeMaps\Contracts\Services;

use BeeDelivery\BeeMaps\DTOs\Requests\RouteRequest;
use BeeDelivery\BeeMaps\DTOs\Responses\Route;

interface Routing
{
    /**
     * @throws \BeeDelivery\BeeMaps\Exceptions\NoRouteException
     *         quando o provider nao devolve rota para os pontos informados
     *         (subclasse de InvalidRequestException)
     * @throws \BeeDelivery\BeeMaps\Exceptions\InvalidRequestException
     *         quando a requisicao e malformada
     * @throws \BeeDelivery\BeeMaps\Exceptions\ProviderResponseException
     *         quando a resposta do provider vem fora do contrato
     */
    public function route(RouteRequest $request): Route;
}
