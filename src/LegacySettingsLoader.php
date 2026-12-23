<?php

namespace App;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\EnvVarLoaderInterface;
use Symfony\Component\Yaml\Yaml;

// Turns an old config/strichliste.yaml into STRICHLISTE_* variables. Real variables win.
class LegacySettingsLoader implements EnvVarLoaderInterface
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/config/strichliste.yaml')] private readonly string $file,
    ) {
    }

    /** @return array<string, string> */
    public function loadEnvVars(): array
    {
        if (!is_file($this->file)) {
            return [];
        }

        $parameters = Yaml::parseFile($this->file)['parameters'] ?? [];
        $vars = [];
        // the file of 3.1 to 3.4 also had defaults like env(STRICHLISTE_I18N_LANGUAGE): 'en'
        foreach ($parameters as $key => $value) {
            if (preg_match('/^env\((STRICHLISTE_\w+)\)$/', $key, $match)) {
                $vars[$match[1]] = (string) $value;
            }
        }

        return $this->flatten($parameters['strichliste'] ?? [], 'STRICHLISTE') + $vars;
    }

    /**
     * @param array<string, mixed> $settings
     *
     * @return array<string, string>
     */
    private function flatten(array $settings, string $prefix): array
    {
        $vars = [];
        foreach ($settings as $key => $value) {
            // splitInvoice => SPLIT_INVOICE
            $name = $prefix.'_'.strtoupper((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $key));
            if (is_array($value) && !array_is_list($value)) {
                $vars += $this->flatten($value, $name);
                continue;
            }
            // unset, or the %env(...)% placeholders of 3.1 to 3.4
            if (null === $value || (is_string($value) && str_starts_with($value, '%env('))) {
                continue;
            }
            $vars[$name] = match (true) {
                is_array($value) => json_encode($value, JSON_THROW_ON_ERROR),
                false === $value => $this->disabled($name),
                default => (string) $value,
            };
        }

        return $vars;
    }

    // false meant "no limit" for some settings, but their variables need a number or a text
    private function disabled(string $name): string
    {
        return match (true) {
            str_ends_with($name, '_BOUNDARY_UPPER') => '2000000000',
            str_ends_with($name, '_BOUNDARY_LOWER') => '-2000000000',
            in_array($name, ['STRICHLISTE_PAYMENT_UNDO_TIMEOUT', 'STRICHLISTE_USER_STALE_PERIOD'], true) => '',
            default => '0',
        };
    }
}
