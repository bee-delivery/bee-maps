<?php

namespace BeeDelivery\BeeMaps\Tests\Unit\Fallback;

use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Exceptions\InvalidRequestException;
use BeeDelivery\BeeMaps\Fallback\ProviderChain;
use BeeDelivery\BeeMaps\Tests\TestCase;

final class ProviderChainTest extends TestCase
{
    public function test_keeps_the_given_order(): void
    {
        $chain = ProviderChain::of(Provider::Here, Provider::Google);

        $this->assertSame([Provider::Here, Provider::Google], $chain->providers());
        $this->assertSame(Provider::Here, $chain->first());
    }

    public function test_an_empty_chain_is_refused(): void
    {
        $this->expectException(InvalidRequestException::class);

        ProviderChain::of();
    }

    public function test_duplicates_keep_the_first_occurrence(): void
    {
        $chain = ProviderChain::of(Provider::Here, Provider::Google, Provider::Here);

        $this->assertSame([Provider::Here, Provider::Google], $chain->providers());
    }

    public function test_append_adds_at_the_end_and_returns_a_new_instance(): void
    {
        $chain = ProviderChain::of(Provider::Here);

        $appended = $chain->append(Provider::Google);

        $this->assertSame([Provider::Here], $chain->providers());
        $this->assertSame([Provider::Here, Provider::Google], $appended->providers());
    }

    public function test_append_of_a_provider_already_in_the_chain_keeps_its_position(): void
    {
        $chain = ProviderChain::of(Provider::Google, Provider::Here);

        $this->assertSame([Provider::Google, Provider::Here], $chain->append(Provider::Google)->providers());
    }

    public function test_contains(): void
    {
        $chain = ProviderChain::of(Provider::Here);

        $this->assertTrue($chain->contains(Provider::Here));
        $this->assertFalse($chain->contains(Provider::Google));
    }
}
