<?php

namespace App\Tests\Twig;

use App\Twig\AppExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AppExtensionTest extends TestCase
{
    private function makeExtension(string $dateFormat = 'YYYY-MM-DD HH:mm:ss'): AppExtension
    {
        return new AppExtension('€', 'en', $dateFormat);
    }

    public function testCurrencyFormatPositiveGetsLeadingPlus(): void
    {
        self::assertSame('+€25.77', $this->makeExtension()->currencyFormat(2577));
    }

    public function testCurrencyFormatNegativeGetsLeadingMinus(): void
    {
        self::assertSame('-€8.52', $this->makeExtension()->currencyFormat(-852));
    }

    public function testCurrencyFormatZeroHasNoSign(): void
    {
        self::assertSame('€0.00', $this->makeExtension()->currencyFormat(0));
    }

    public function testCurrencyFormatUnsignedDropsSign(): void
    {
        self::assertSame('€25.77', $this->makeExtension()->currencyFormat(2577, null, false));
        self::assertSame('€8.52', $this->makeExtension()->currencyFormat(-852, null, false));
    }

    public function testCurrencyFormatNullIsEmptyString(): void
    {
        self::assertSame('', $this->makeExtension()->currencyFormat(null));
    }

    public function testCurrencyFormatHonoursExplicitSymbol(): void
    {
        self::assertSame('+$25.77', $this->makeExtension()->currencyFormat(2577, '$'));
    }

    public function testConfiguredDateUnderstandsMomentTokens(): void
    {
        $date = new \DateTimeImmutable('2026-03-07 15:04:05');
        $format = fn (string $f) => $date->format($this->makeExtension($f)->configuredDateFormat());

        self::assertSame('2026-03-07 15:04:05', $format('YYYY-MM-DD HH:mm:ss'));
        self::assertSame('7.3.26 3:04 PM', $format('D.M.YY h:mm A'));
    }

    /**
     * @return iterable<string, array{int|null, string}>
     */
    public static function balanceClassProvider(): iterable
    {
        yield 'positive' => [100, 'is-positive'];
        yield 'negative' => [-100, 'is-negative'];
        yield 'zero' => [0, 'is-zero'];
        yield 'null' => [null, 'is-zero'];
    }

    #[DataProvider('balanceClassProvider')]
    public function testBalanceClass(?int $cents, string $expected): void
    {
        self::assertSame($expected, $this->makeExtension()->balanceClass($cents));
    }
}
