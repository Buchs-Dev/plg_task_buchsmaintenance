<?php

namespace Buchs\Maintenance\Tests\Support;

use Buchs\Plugin\Task\Buchsmaintenance\Service\TranslatorInterface;

/**
 * Loads the real en-GB language file so tests also catch missing keys.
 */
final class KeyTranslator implements TranslatorInterface
{
    /** @var array<string, string> */
    private array $strings;

    /** @var string[] */
    public array $missing = [];

    public function __construct(string $tag = 'en-GB')
    {
        $file          = \dirname(__DIR__, 2) . '/plugins/task/buchsmaintenance/language/' . $tag . '/plg_task_buchsmaintenance.ini';
        $this->strings = parse_ini_file($file, false, INI_SCANNER_RAW) ?: [];

        foreach ($this->strings as $key => $value) {
            $this->strings[$key] = trim($value, '"');
        }
    }

    public function translate(string $key, string|int ...$args): string
    {
        if (!isset($this->strings[$key])) {
            $this->missing[] = $key;

            return $key;
        }

        return $args ? vsprintf($this->strings[$key], $args) : $this->strings[$key];
    }
}
