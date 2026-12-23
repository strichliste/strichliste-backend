<?php

namespace App\Twig;

use Composer\InstalledVersions;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

// attribute-declared: Symfony registers these lazily, so this is only built on first use
class AppExtension
{
    private ?\NumberFormatter $formatter = null;

    public function __construct(
        #[Autowire(env: 'STRICHLISTE_I18N_CURRENCY_SYMBOL')] private readonly string $currencySymbol,
        #[Autowire(env: 'STRICHLISTE_I18N_LANGUAGE')] private readonly string $language,
        #[Autowire(env: 'STRICHLISTE_I18N_DATE_FORMAT')] private readonly string $dateFormat,
    ) {
    }

    // signed (default) renders +€25.77 / -€8.52 / €0.00 like the SPA; unsigned is for plain prices
    #[AsTwigFilter('currency_format')]
    public function currencyFormat(?int $cents, ?string $currencySymbol = null, bool $signed = true): string
    {
        if (null === $cents) {
            return '';
        }
        $symbol = $currencySymbol ?: $this->currencySymbol;

        $sign = '';
        if ($signed) {
            $sign = $cents > 0 ? '+' : ($cents < 0 ? '-' : '');
        }
        $abs = abs($cents) / 100;

        if (null === $this->formatter) {
            $this->formatter = new \NumberFormatter($this->language, \NumberFormatter::DECIMAL);
            $this->formatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, 2);
            $this->formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 2);
        }
        $number = $this->formatter->format($abs);
        if (false === $number) {
            $number = number_format($abs, 2, '.', ',');
        }

        return $sign.$symbol.$number;
    }

    // the date format uses moment.js tokens (YYYY-MM-DD HH:mm:ss), kept from the old frontend
    // ponytail: no [literal] escapes; add them if someone needs text in the format
    #[AsTwigFunction('configured_date_format')]
    public function configuredDateFormat(): string
    {
        return strtr($this->dateFormat, [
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
