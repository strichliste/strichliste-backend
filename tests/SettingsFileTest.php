<?php

namespace App\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

class SettingsFileTest extends TestCase
{
    public function testEverySettingHasItsVariableAndADefault(): void
    {
        $parameters = Yaml::parseFile(__DIR__.'/../config/strichliste.yaml')['parameters'];
        $settings = $parameters['strichliste'];
        $names = [];

        $walk = static function (array $settings, string $prefix) use (&$walk, &$names, $parameters): void {
            foreach ($settings as $key => $value) {
                $name = $prefix.'_'.strtoupper((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $key));
                if (is_array($value)) {
                    $walk($value, $name);
                    continue;
                }
                self::assertMatchesRegularExpression("/^%env\\((bool:|int:|json:)?$name\\)%$/", $value);
                self::assertIsString($parameters["env($name)"] ?? null, "$name needs a quoted default");
                $names[] = "env($name)";
            }
        };
        $walk($settings, 'STRICHLISTE');

        self::assertSame([], array_diff(array_keys($parameters), $names, ['strichliste']), 'defaults without a setting');

        preg_match_all('/^#(STRICHLISTE_\w+)="?(.*?)"?$/m', (string) file_get_contents(__DIR__.'/../docker/example.env'), $matches);
        $example = array_combine(array_map(static fn (string $name) => "env($name)", $matches[1]), $matches[2]);
        self::assertEqualsCanonicalizing($names, array_keys($example), 'docker/example.env lists every setting');
        self::assertEquals(array_intersect_key($parameters, $example), $example, 'docker/example.env shows the defaults');

        $readme = (string) file_get_contents(__DIR__.'/../README.md');
        foreach ($example as $name => $default) {
            self::assertStringContainsString('| `'.substr($name, 4, -1)."` | `$default` |", $readme);
        }
    }
}
