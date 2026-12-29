<?php

declare(strict_types=1);

namespace Ttpryg\PaymentEngine\Domain\ValueObject;

use Ttpryg\PaymentEngine\Domain\Exception\InvalidPaymentArgumentException;

final class Money
{
    public function __construct(
        public readonly int $amount,
        public readonly string $currency = 'IDR'
    ) {
        if ($amount < 0) {
            throw new InvalidPaymentArgumentException('Money amount cannot be negative.');
        }
    }

    public function add(self $money): self
    {
        $this->ensureSameCurrency($money);

        return new self($this->amount + $money->amount, $this->currency);
    }

    public function subtract(self $money): self
    {
        $this->ensureSameCurrency($money);
        $result = $this->amount - $money->amount;
        if ($result < 0) {
            throw new InvalidPaymentArgumentException('Subtraction results in negative money amount.');
        }

        return new self($result, $this->currency);
    }

    public function multiply(int|float $multiplier): self
    {
        if ($multiplier < 0) {
            throw new InvalidPaymentArgumentException('Multiplier cannot be negative.');
        }

        return new self((int) round($this->amount * $multiplier), $this->currency);
    }

    public function equals(self $money): bool
    {
        return $this->amount === $money->amount && $this->currency === $money->currency;
    }

    public function isGreaterThan(self $money): bool
    {
        $this->ensureSameCurrency($money);

        return $this->amount > $money->amount;
    }

    public function isGreaterThanOrEqual(self $money): bool
    {
        $this->ensureSameCurrency($money);

        return $this->amount >= $money->amount;
    }

    public function isLessThan(self $money): bool
    {
        $this->ensureSameCurrency($money);

        return $this->amount < $money->amount;
    }

    public function isLessThanOrEqual(self $money): bool
    {
        $this->ensureSameCurrency($money);

        return $this->amount <= $money->amount;
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    public static function zero(string $currency = 'IDR'): self
    {
        return new self(0, $currency);
    }

    private function ensureSameCurrency(self $money): void
    {
        if ($this->currency !== $money->currency) {
            throw new InvalidPaymentArgumentException("Cannot operate on different currencies: {$this->currency} and {$money->currency}");
        }
    }
}
