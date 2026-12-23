<?php

namespace App\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

class SettingsTest extends TestCase
{
    public function testEveryDefaultIsUsedAndDocumented(): void
    {
        $defaults = [];
        foreach (Yaml::parseFile(__DIR__.'/../config/services.yaml')['parameters'] as $key => $default) {
            if (preg_match('/^env\((STRICHLISTE_\w+)\)$/', $key, $match)) {
                self::assertIsString($default, "$key needs a quoted default");
                $defaults[$match[1]] = $default;
            }
        }

        $code = (string) file_get_contents(__DIR__.'/../config/packages/twig.yaml');
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__.'/../src', \FilesystemIterator::SKIP_DOTS)) as $file) {
            $code .= file_get_contents((string) $file);
        }
        preg_match_all('/(?:env: \'|%env\()(?:\w+:)?(STRICHLISTE_\w+)/', $code, $matches);
        self::assertEqualsCanonicalizing(array_keys($defaults), array_values(array_unique($matches[1])), 'every used variable has a default');

        preg_match_all('/^#(STRICHLISTE_\w+)="?(.*?)"?$/m', (string) file_get_contents(__DIR__.'/../docker/example.env'), $matches);
        self::assertEquals($defaults, array_combine($matches[1], $matches[2]), 'docker/example.env shows every default');

        $readme = (string) file_get_contents(__DIR__.'/../README.md');
        foreach ($defaults as $name => $default) {
            self::assertStringContainsString("| `$name` | `$default` |", $readme);
        }
    }
}
