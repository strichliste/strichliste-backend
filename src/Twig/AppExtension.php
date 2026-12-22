<?php

namespace App\Twig;

use App\Service\SettingsService;
use Composer\InstalledVersions;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

// attribute-declared: Symfony registers these lazily, so SettingsService is only built on first use
class AppExtension
{
    /** @var array<string, \NumberFormatter> */
    private array $formatters = [];

    public function __construct(private readonly SettingsService $settings)
    {
    }

    // paths the setting() Twig function may read; secrets like paypal.recipient stay out
    private const array TEMPLATE_SETTING_ALLOWLIST = [
        'i18n.',
        'common.',
        'payment.splitInvoice.enabled',
        'paypal.sandbox',
        'paypal.fee',
    ];

    #[AsTwigFunction('setting')]
    public function setting(string $path, mixed $default = null): mixed
    {
        $allowed = array_any(self::TEMPLATE_SETTING_ALLOWLIST, fn ($prefix) => $path === $prefix || str_starts_with($path, $prefix));
        if (!$allowed) {
            // silently fall back rather than leak the value or throw
            return $default;
        }

        return $this->settings->getOrDefault($path, $default);
    }

    // signed (default) renders +€25.77 / -€8.52 / €0.00 like the SPA; unsigned is for plain prices
    #[AsTwigFilter('currency_format')]
    public function currencyFormat(?int $cents, ?string $currencySymbol = null, bool $signed = true): string
    {
        if (null === $cents) {
            return '';
        }
        $symbol = $currencySymbol ?: $this->settings->getOrDefault('i18n.currency.symbol', '€');
        $locale = (string) $this->settings->getOrDefault('i18n.language', 'en');

        $sign = '';
        if ($signed) {
            $sign = $cents > 0 ? '+' : ($cents < 0 ? '-' : '');
        }
        $abs = abs($cents) / 100;

        if (!isset($this->formatters[$locale])) {
            $formatter = new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
            $formatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, 2);
            $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 2);
            $this->formatters[$locale] = $formatter;
        }
        $number = $this->formatters[$locale]->format($abs);
        if (false === $number) {
            $number = number_format($abs, 2, '.', ',');
        }

        return $sign.$symbol.$number;
    }

    // i18n.dateFormat uses moment.js tokens (YYYY-MM-DD HH:mm:ss), kept from the old frontend
    // ponytail: no [literal] escapes; add them if someone needs text in the format
    #[AsTwigFunction('configured_date_format')]
    public function configuredDateFormat(): string
    {
        return strtr((string) $this->settings->getOrDefault('i18n.dateFormat', 'YYYY-MM-DD HH:mm:ss'), [
            'YYYY' => 'Y', 'YY' => 'y',
            'MMMM' => 'F', 'MMM' => 'M', 'MM' => 'm', 'M' => 'n',
            'DD' => 'd', 'D' => 'j',
            'HH' => 'H', 'H' => 'G', 'hh' => 'h', 'h' => 'g',
            'mm' => 'i', 'ss' => 's', 'A' => 'A', 'a' => 'a',
        ]);
    }

    // releases set it at build time, a checkout shows its branch
    #[AsTwigFunction('app_version')]
    public function appVersion(): string
    {
        return InstalledVersions::getRootPackage()['pretty_version'];
    }

    #[AsTwigFilter('balance_class')]
    public function balanceClass(?int $cents): string
    {
        if (null === $cents || 0 === $cents) {
            return 'is-zero';
        }

        return $cents > 0 ? 'is-positive' : 'is-negative';
    }
}
