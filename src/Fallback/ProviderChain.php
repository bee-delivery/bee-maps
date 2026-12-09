<?php

namespace BeeDelivery\BeeMaps\Fallback;

use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Exceptions\InvalidRequestException;

/**
 * Ordem em que os provedores sao tentados para um servico. Quem monta a cadeia
 * e o app (configuracao por franquia, global, padrao): o pacote so a executa.
 */
final class ProviderChain
{
    /** @param list<Provider> $providers */
    private function __construct(private readonly array $providers)
    {
    }

    public static function of(Provider ...$providers): self
    {
        $unique = [];

        foreach ($providers as $provider) {
            if (! in_array($provider, $unique, true)) {
                $unique[] = $provider;
            }
        }

        if ($unique === []) {
            throw new InvalidRequestException('Uma cadeia de provedores precisa de ao menos um provedor.');
        }

        return new self($unique);
    }

    /** @return list<Provider> */
    public function providers(): array
    {
        return $this->providers;
    }

    public function first(): Provider
    {
        return $this->providers[0];
    }

    public function contains(Provider $provider): bool
    {
        return in_array($provider, $this->providers, true);
    }

    /**
     * Acrescenta no fim. Se o provedor ja esta na cadeia, fica onde esta.
     */
    public function append(Provider $provider): self
    {
        return self::of(...$this->providers, ...[$provider]);
    }
}
