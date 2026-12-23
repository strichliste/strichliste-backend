<?php

namespace App\Tests;

use App\LegacySettingsLoader;
use PHPUnit\Framework\TestCase;

class LegacySettingsLoaderTest extends TestCase
{
    /** @return array<string, string> */
    private function load(string $yaml): array
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'strichliste');
        file_put_contents($file, $yaml);
        try {
            return new LegacySettingsLoader($file)->loadEnvVars();
        } finally {
            unlink($file);
        }
    }

    public function testWithoutAFileThereIsNothingToLoad(): void
    {
        self::assertSame([], new LegacySettingsLoader('/does/not/exist.yaml')->loadEnvVars());
        self::assertSame([], $this->load(''));
    }

    public function testPlainValuesBecomeVariables(): void
    {
        self::assertSame([
            'STRICHLISTE_ARTICLE_ENABLED' => '1',
            'STRICHLISTE_ARTICLE_AUTO_OPEN' => '0',
            'STRICHLISTE_ARTICLE_PER_PAGE' => '0',
            'STRICHLISTE_PAYPAL_FEE' => '2.5',
            'STRICHLISTE_USER_STALE_PERIOD' => '10 day',
            'STRICHLISTE_I18N_CURRENCY_SYMBOL' => 'CHF',
            'STRICHLISTE_ACCOUNT_BOUNDARY_UPPER' => '2000000000',
            'STRICHLISTE_ACCOUNT_BOUNDARY_LOWER' => '-5000',
            'STRICHLISTE_PAYMENT_UNDO_TIMEOUT' => '',
            'STRICHLISTE_PAYMENT_BOUNDARY_LOWER' => '-2000000000',
            'STRICHLISTE_PAYMENT_SPLIT_INVOICE_ENABLED' => '0',
            'STRICHLISTE_PAYMENT_DEPOSIT_STEPS' => '[50,100]',
        ], $this->load(<<<'YAML'
            parameters:
                strichliste:
                    article: { enabled: true, autoOpen: false, perPage: false }
                    paypal: { fee: 2.5, recipient: ~ }
                    user: { stalePeriod: '10 day' }
                    i18n: { currency: { symbol: CHF } }
                    account: { boundary: { upper: false, lower: -5000 } }
                    payment:
                        undo: { timeout: false }
                        boundary: { lower: false }
                        splitInvoice: { enabled: false }
                        deposit:
                            steps:
                                - 50
                                - 100
            YAML));
    }

    public function testFilesWithPlaceholdersKeepTheirEditedDefaults(): void
    {
        self::assertSame(['STRICHLISTE_I18N_LANGUAGE' => 'fr', 'STRICHLISTE_I18N_TIMEZONE' => 'Europe/Berlin'], $this->load(<<<'YAML'
            parameters:
                env(STRICHLISTE_I18N_LANGUAGE): 'de'
                env(STRICHLISTE_I18N_TIMEZONE): 'Europe/Berlin'
                strichliste:
                    i18n:
                        language: fr
                        timezone: '%env(STRICHLISTE_I18N_TIMEZONE)%'
            YAML));
    }
}
