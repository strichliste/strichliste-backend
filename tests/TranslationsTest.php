<?php

namespace App\Tests;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;

class TranslationsTest extends TestCase
{
    #[TestWith(['de'])]
    #[TestWith(['es'])]
    #[TestWith(['fr'])]
    public function testEveryTextIsTranslatedWithItsPlaceholders(string $locale): void
    {
        foreach (['messages', 'validators'] as $domain) {
            self::assertSame($this->placeholders($domain, 'en'), $this->placeholders($domain, $locale));
        }
    }

    /**
     * @return array<string, list<string>> text key => its placeholders
     */
    private function placeholders(string $domain, string $locale): array
    {
        $texts = new YamlFileLoader()->load(__DIR__."/../translations/$domain.$locale.yaml", $locale, $domain)->all($domain);
        ksort($texts);

        return array_map(static function (string $text): array {
            preg_match_all('/%\w+%/', $text, $matches);
            $names = array_unique($matches[0]);
            sort($names);

            return $names;
        }, $texts);
    }
}
