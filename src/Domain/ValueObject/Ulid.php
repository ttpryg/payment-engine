<?php

declare(strict_types=1);

namespace Ttpryg\PaymentEngine\Domain\ValueObject;

use Ttpryg\PaymentEngine\Domain\Exception\InvalidPaymentArgumentException;

/**
 * Generates ULID (Universally Unique Lexicographically Sortable Identifier).
 *
 * The ULID is a 26-character Crockford Base32 string: 10 characters for the
 * millisecond timestamp followed by 16 random characters.
 */
final class Ulid
{
    public const MAX_PREFIX_LENGTH = 4;

    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public static function generate(string $prefix = ''): string
    {
        if (strlen($prefix) > self::MAX_PREFIX_LENGTH) {
            throw new InvalidPaymentArgumentException(
                sprintf('ULID prefix must be at most %d characters.', self::MAX_PREFIX_LENGTH)
            );
        }

        $timestampMs = (int) floor(microtime(as_float: true) * 1000);

        // 6-byte big-endian timestamp (48 bits) + 10 random bytes (80 bits).
        $bytes = substr(pack('J', $timestampMs), 2, 6).random_bytes(10);

        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        // 128 bits need 26 Base32 characters (130 bits): pad 2 leading zero bits.
        $bits = str_pad($bits, 130, '0', STR_PAD_LEFT);

        $ulid = '';
        for ($i = 0; $i < 26; $i++) {
            $index = (int) bindec(substr($bits, $i * 5, 5));
            $ulid .= substr(self::ALPHABET, $index, 1);
        }

        return $prefix.$ulid;
    }
}
