<?php

namespace BeeDelivery\BeeMaps\Fallback;

use BeeDelivery\BeeMaps\DTOs\Responses\GeocodeResult;
use BeeDelivery\BeeMaps\DTOs\Responses\GeocodeResultCollection;

final readonly class FallbackPolicy
{
    /**
     * @param float|null $minGeocodeMatchScore De 0 a 1. Geocode cujo MELHOR matchScore fica
     *                                         abaixo disto passa ao proximo da cadeia. Null
     *                                         desliga o criterio: so o vazio passa adiante.
     */
    public function __construct(
        public ?float $minGeocodeMatchScore = null,
    ) {
    }

    /**
     * Resultados sem score (o Google nunca devolve) sao ignorados; uma colecao
     * sem nenhum score nunca e fraca. Colecao vazia tambem nao: vazio e
     * not_found, decidido por quem chama.
     */
    public function isWeakGeocode(GeocodeResultCollection $results): bool
    {
        if ($this->minGeocodeMatchScore === null) {
            return false;
        }

        $best = $this->bestGeocodeScore($results);

        return $best !== null && $best < $this->minGeocodeMatchScore;
    }

    /**
     * A metrica que o isWeakGeocode compara com o minimo: o maior matchScore
     * da colecao. Null quando nenhum resultado tem score (ou a colecao e vazia).
     * E tambem o que desempata os fracos quando a cadeia se esgota.
     */
    public function bestGeocodeScore(GeocodeResultCollection $results): ?float
    {
        $scores = array_filter(
            array_map(fn (GeocodeResult $result) => $result->matchScore, $results->all()),
            fn (?float $score) => $score !== null,
        );

        return $scores === [] ? null : max($scores);
    }
}
