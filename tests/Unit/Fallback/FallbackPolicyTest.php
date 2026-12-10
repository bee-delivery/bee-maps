<?php

namespace BeeDelivery\BeeMaps\Tests\Unit\Fallback;

use BeeDelivery\BeeMaps\DTOs\Responses\GeocodeResult;
use BeeDelivery\BeeMaps\DTOs\Responses\GeocodeResultCollection;
use BeeDelivery\BeeMaps\Fallback\FallbackPolicy;
use BeeDelivery\BeeMaps\Support\ValueObjects\Address;
use BeeDelivery\BeeMaps\Support\ValueObjects\Coordinates;
use BeeDelivery\BeeMaps\Tests\TestCase;

final class FallbackPolicyTest extends TestCase
{
    private function results(?float ...$scores): GeocodeResultCollection
    {
        return new GeocodeResultCollection(...array_map(
            fn (?float $score) => new GeocodeResult(
                new Address(null, null, null, null, null, null, null, 'Rua A'),
                new Coordinates(-23.5, -46.6),
                false,
                $score,
                null,
            ),
            $scores,
        ));
    }

    public function test_without_a_threshold_nothing_is_weak(): void
    {
        $this->assertFalse((new FallbackPolicy())->isWeakGeocode($this->results(0.1)));
    }

    public function test_best_score_below_the_threshold_is_weak(): void
    {
        $this->assertTrue((new FallbackPolicy(0.8))->isWeakGeocode($this->results(0.5, 0.7)));
    }

    public function test_one_result_at_or_above_the_threshold_is_enough(): void
    {
        $this->assertFalse((new FallbackPolicy(0.8))->isWeakGeocode($this->results(0.5, 0.8)));
    }

    public function test_results_without_score_are_never_weak(): void
    {
        // O Google nao devolve score: a politica nao pode empurrar todo
        // resultado do Google para o proximo da cadeia.
        $this->assertFalse((new FallbackPolicy(0.8))->isWeakGeocode($this->results(null, null)));
    }

    public function test_an_empty_collection_is_not_weak(): void
    {
        // Vazio e not_found, decidido por quem chama: fraco e so resultado ruim.
        $this->assertFalse((new FallbackPolicy(0.8))->isWeakGeocode($this->results()));
    }

    public function test_scores_missing_are_ignored_when_others_exist(): void
    {
        $policy = new FallbackPolicy(0.8);

        $this->assertTrue($policy->isWeakGeocode($this->results(null, 0.5)));
        $this->assertFalse($policy->isWeakGeocode($this->results(null, 0.9)));
    }

    public function test_best_geocode_score_is_the_highest_score_of_the_collection(): void
    {
        $policy = new FallbackPolicy(0.8);

        $this->assertSame(0.7, $policy->bestGeocodeScore($this->results(0.5, null, 0.7)));
        $this->assertNull($policy->bestGeocodeScore($this->results(null, null)));
        $this->assertNull($policy->bestGeocodeScore($this->results()));
    }
}
