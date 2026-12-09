<?php

namespace BeeDelivery\BeeMaps\Fallback;

use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;

/**
 * O que aconteceu numa chamada feita pela cadeia. Entregue ao `onReport` em
 * toda chamada, inclusive quando o primeiro provedor responde: e com ele que o
 * app grava o cache sob quem respondeu e conta os fallbacks por franquia.
 */
final readonly class FallbackReport
{
    /**
     * @param list<FallbackAttempt> $attempts       Em ordem de tentativa.
     * @param Provider|null         $answeredBy     Quem respondeu bem. Null quando ninguem.
     * @param Provider|null         $weakResultFrom Com a cadeia esgotada, de quem e o resultado
     *                                              fraco devolvido. Null quando nao houve.
     */
    public function __construct(
        public Service $service,
        public array $attempts,
        public ?Provider $answeredBy,
        public ?Provider $weakResultFrom,
    ) {
    }

    public function answeredByFirst(): bool
    {
        return $this->answeredBy !== null && count($this->attempts) === 1;
    }

    public function weakResultKept(): bool
    {
        return $this->weakResultFrom !== null;
    }

    public function aborted(): bool
    {
        $last = $this->attempts[count($this->attempts) - 1] ?? null;

        return $last?->failure === FallbackReason::InvalidRequest;
    }
}
