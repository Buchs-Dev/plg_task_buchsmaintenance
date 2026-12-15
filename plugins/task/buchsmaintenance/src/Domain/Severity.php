<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

namespace Buchs\Plugin\Task\Buchsmaintenance\Domain;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Security classification of an offered update.
 *
 * Joomla 6.2 stores vendor security metadata in `#__updates.security` as a TINYINT
 * (1 = low, 2 = medium, 3 = high, 4 = critical; core labels 0 as "none"). However,
 * `Updater::findHighestSeverity()` casts a missing value to 0, so 0 cannot be told apart
 * from "no metadata". 0, NULL and anything unrecognised are therefore Unknown - never safe.
 */
enum Severity: int
{
    case Unknown  = 0;
    case Low      = 1;
    case Medium   = 2;
    case High     = 3;
    case Critical = 4;

    /**
     * Map a raw `#__updates.security` value.
     */
    public static function fromJoomla(mixed $value): self
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return self::Unknown;
        }

        return self::tryFrom((int) $value) ?? self::Unknown;
    }

    public function isSecurity(): bool
    {
        return $this->value >= self::Low->value;
    }

    public function languageKey(): string
    {
        return 'PLG_TASK_BUCHSMAINTENANCE_SEVERITY_' . strtoupper($this->name);
    }
}
