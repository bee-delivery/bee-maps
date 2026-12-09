<?php

namespace BeeDelivery\BeeMaps\Fallback;

use BeeDelivery\BeeMaps\Contracts\Services\Autocomplete;
use BeeDelivery\BeeMaps\DTOs\Requests\AutocompleteRequest;
use BeeDelivery\BeeMaps\DTOs\Responses\SuggestionCollection;
use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\MapServiceFactory;

/**
 * As sugestoes carregam PlaceReference do provedor que respondeu: o lookup
 * seguinte tem que ir a ele, e o FallbackGeocoding::lookup ja faz isso.
 */
final class FallbackAutocomplete implements Autocomplete
{
    public function __construct(
        private readonly MapServiceFactory $maps,
        private readonly ProviderChain $chain,
        private readonly FallbackRunner $runner,
    ) {
    }

    public function suggest(AutocompleteRequest $request): SuggestionCollection
    {
        return $this->runner->run(
            Service::Autocomplete,
            $this->chain,
            fn (Provider $provider) => $this->maps->autocomplete($provider)->suggest($request),
            fn (SuggestionCollection $suggestions) => $suggestions->isEmpty() ? FallbackReason::NotFound : null,
        );
    }
}
