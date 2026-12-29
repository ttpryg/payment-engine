<?php

declare(strict_types=1);

namespace Ttpryg\PaymentEngine\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Ttpryg\PaymentEngine\Domain\Exception\InvalidPaymentArgumentException;
use Ttpryg\PaymentEngine\Domain\ValueObject\Ulid;

class UlidTest extends TestCase
{
    public function test_generate_returns_26_character_ulid(): void
    {
        $ulid = Ulid::generate();

        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $ulid);
    }

    public function test_generate_prepends_custom_prefix(): void
    {
        $ulid = Ulid::generate('pay_');

        $this->assertMatchesRegularExpression('/^pay_[0-9A-HJKMNP-TV-Z]{26}$/', $ulid);
    }

    public function test_generate_returns_unique_values(): void
    {
        $this->assertNotSame(Ulid::generate('att_'), Ulid::generate('att_'));
    }

    public function test_generate_rejects_prefix_longer_than_four_characters(): void
    {
        $this->expectException(InvalidPaymentArgumentException::class);

        Ulid::generate('pay-h');
    }
}
