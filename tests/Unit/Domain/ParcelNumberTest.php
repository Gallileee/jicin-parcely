<?php

declare(strict_types=1);

namespace Parcely\Tests\Unit\Domain;

use Parcely\Domain\ParcelNumber;
use PHPUnit\Framework\TestCase;

final class ParcelNumberTest extends TestCase
{
    public function testFormatsLikeTheCadastre(): void
    {
        self::assertSame('2371', (string) new ParcelNumber(2371, null, false));
        self::assertSame('1854/42', (string) new ParcelNumber(1854, 42, false));
        self::assertSame('st. 123/4', (string) new ParcelNumber(123, 4, true));
        self::assertSame('st. 7', (string) new ParcelNumber(7, null, true));
    }

    public function testParsesUserInput(): void
    {
        self::assertEquals(new ParcelNumber(123, 4, true), ParcelNumber::parse('st. 123/4'));
        self::assertEquals(new ParcelNumber(123, 4, true), ParcelNumber::parse('st.123/4'));
        self::assertEquals(new ParcelNumber(123, null, true), ParcelNumber::parse('ST 123'));
        self::assertEquals(new ParcelNumber(1854, 42, false), ParcelNumber::parse(' 1854/42 '));
        self::assertEquals(new ParcelNumber(2371, null, false), ParcelNumber::parse('2371'));
    }

    public function testRejectsGarbage(): void
    {
        self::assertNull(ParcelNumber::parse('abc'));
        self::assertNull(ParcelNumber::parse(''));
        self::assertNull(ParcelNumber::parse('12/'));
        self::assertNull(ParcelNumber::parse('99999999999'));
    }
}
