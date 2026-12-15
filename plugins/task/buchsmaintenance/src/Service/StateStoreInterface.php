<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

namespace Buchs\Plugin\Task\Buchsmaintenance\Service;

use Buchs\Plugin\Task\Buchsmaintenance\Domain\Observation;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Site-local persistence for observations, key/value state and the run lock.
 */
interface StateStoreInterface
{
    /**
     * Atomically take the site-local lock. Expired locks may be taken over.
     */
    public function acquireLock(string $token, \DateTimeImmutable $until, \DateTimeImmutable $now): bool;

    public function releaseLock(string $token): void;

    /**
     * @return Observation[]
     */
    public function getObservations(bool $includeResolved = false): array;

    public function saveObservation(Observation $observation): void;

    /**
     * Mark every unresolved observation whose key is not in $seenKeys as resolved.
     *
     * @param  string[]  $seenKeys
     */
    public function resolveMissing(array $seenKeys, \DateTimeImmutable $now): int;

    /**
     * Delete observations resolved before $before.
     */
    public function prune(\DateTimeImmutable $before): int;

    public function get(string $name): ?string;

    public function set(string $name, ?string $value): void;
}
