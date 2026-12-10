<?php

namespace BeeDelivery\BeeMaps\Fallback;

use BeeDelivery\BeeMaps\Contracts\Services\Autocomplete;
use BeeDelivery\BeeMaps\Contracts\Services\Geocoding;
use BeeDelivery\BeeMaps\Contracts\Services\PlaceSearch;
use BeeDelivery\BeeMaps\Contracts\Services\RouteMatrix;
use BeeDelivery\BeeMaps\Contracts\Services\RouteOptimization;
use BeeDelivery\BeeMaps\Contracts\Services\Routing;
use BeeDelivery\BeeMaps\MapServiceFactory;

/**
 * Os mesmos servicos do MapServiceFactory, mas executados pela cadeia. Os
 * metodos nao recebem Provider: quem decide e a cadeia.
 */
final class FallbackServices
{
    private readonly FallbackRunner $runner;

    /** @param (callable(FallbackReport): void)|null $onReport */
    public function __construct(
        private readonly MapServiceFactory $maps,
        private readonly ProviderChain $chain,
        private readonly FallbackPolicy $policy,
        ?callable $onReport,
    ) {
        $this->runner = new FallbackRunner($onReport);
    }

    /**
     * Relatorio da ultima chamada concluida nesta instancia. E da instancia, nao
     * do servico: geocoding(), routing() etc. compartilham o mesmo relatorio,
     * e vale a ultima chamada que terminou, qualquer que seja o servico. Uma
     * chamada feita de dentro do onReport nao sobrescreve o da chamada externa.
     * Null antes da primeira chamada ou se a ultima terminou num bug (excecao
     * desconhecida). Em uso concorrente (ex.: Octane, workers que reaproveitam
     * a instancia), crie uma instancia por chamada com withFallback().
     */
    public function lastReport(): ?FallbackReport
    {
        return $this->runner->lastReport();
    }

    public function autocomplete(): Autocomplete
    {
        return new FallbackAutocomplete($this->maps, $this->chain, $this->runner);
    }

    public function geocoding(): Geocoding
    {
        return new FallbackGeocoding($this->maps, $this->chain, $this->policy, $this->runner);
    }

    public function placeSearch(): PlaceSearch
    {
        return new FallbackPlaceSearch($this->maps, $this->chain, $this->runner);
    }

    public function routing(): Routing
    {
        return new FallbackRouting($this->maps, $this->chain, $this->runner);
    }

    public function routeMatrix(): RouteMatrix
    {
        return new FallbackRouteMatrix($this->maps, $this->chain, $this->runner);
    }

    public function routeOptimization(): RouteOptimization
    {
        return new FallbackRouteOptimization($this->maps, $this->chain, $this->runner);
    }
}
