<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

namespace Buchs\Plugin\Task\Buchsmaintenance\Service;

use Buchs\Plugin\Task\Buchsmaintenance\Domain\Severity;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\UpdateItem;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Normalises raw update rows into a de-duplicated list.
 */
final class UpdateFilter
{
    /**
     * - drops rows that are not newer than the installed version (core TUF stores the current version too)
     * - drops excluded identities
     * - keeps the highest offered version per identity (several update sites may serve one extension)
     * - hides package children when their parent package also has an update; the package inherits the
     *   highest severity of its hidden children so a security flag is never lost
     *
     * @param  UpdateItem[]  $items
     *
     * @return UpdateItem[]
     */
    public static function apply(array $items, Settings $settings): array
    {
        /** @var array<string, UpdateItem> $byIdentity */
        $byIdentity = [];

        foreach ($items as $item) {
            if ($item->targetVersion === '' || version_compare($item->targetVersion, $item->installedVersion, '<=')) {
                continue;
            }

            if ($settings->isExcluded($item->identity)) {
                continue;
            }

            if ($item->isCore ? !$settings->monitorCore : !$settings->monitorExtensions) {
                continue;
            }

            $existing = $byIdentity[$item->identity] ?? null;

            if ($existing === null) {
                $byIdentity[$item->identity] = $item;
                continue;
            }

            $winner   = version_compare($item->targetVersion, $existing->targetVersion, '>') ? $item : $existing;
            $severity = self::max($item->severity, $existing->severity);

            $byIdentity[$item->identity] = $winner->withSeverity($severity);
        }

        $extensionIdsWithUpdate = [];

        foreach ($byIdentity as $item) {
            $extensionIdsWithUpdate[$item->extensionId] = $item->identity;
        }

        $result = $byIdentity;

        foreach ($byIdentity as $identity => $item) {
            if ($item->packageId > 0 && isset($extensionIdsWithUpdate[$item->packageId])) {
                $parentIdentity          = $extensionIdsWithUpdate[$item->packageId];
                $parent                  = $result[$parentIdentity];
                $result[$parentIdentity] = $parent->withSeverity(self::max($parent->severity, $item->severity));
                unset($result[$identity]);
            }
        }

        $result = array_values($result);

        usort($result, static function (UpdateItem $a, UpdateItem $b): int {
            return [$b->isCore, $b->severity->value, strtolower($a->name)] <=> [$a->isCore, $a->severity->value, strtolower($b->name)];
        });

        return $result;
    }

    private static function max(Severity $a, Severity $b): Severity
    {
        return $a->value >= $b->value ? $a : $b;
    }
}
