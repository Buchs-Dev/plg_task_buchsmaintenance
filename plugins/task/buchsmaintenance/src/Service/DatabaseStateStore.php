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
use Buchs\Plugin\Task\Buchsmaintenance\Domain\Severity;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * State in two plugin-owned tables (created by the plugin's install SQL):
 *  - #__buchsmaintenance_observations  one row per identity + target version
 *  - #__buchsmaintenance_state         key/value rows, including the "lock" row
 * All datetimes are stored in UTC as Y-m-d H:i:s.
 */
final class DatabaseStateStore implements StateStoreInterface
{
    private const OBS   = '#__buchsmaintenance_observations';
    private const STATE = '#__buchsmaintenance_state';
    private const FMT   = 'Y-m-d H:i:s';

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    public function acquireLock(string $token, \DateTimeImmutable $until, \DateTimeImmutable $now): bool
    {
        $db = $this->db;

        $this->ensureRow('lock');

        $untilTs = $until->getTimestamp();
        $nowTs   = $now->getTimestamp();

        // Atomic compare-and-set: only one concurrent run can flip an expired lock.
        $query = $db->createQuery()
            ->update($db->quoteName(self::STATE))
            ->set($db->quoteName('value') . ' = :token')
            ->set($db->quoteName('expires') . ' = :until')
            ->where($db->quoteName('name') . ' = ' . $db->quote('lock'))
            ->where($db->quoteName('expires') . ' < :now')
            ->bind(':token', $token)
            ->bind(':until', $untilTs, ParameterType::INTEGER)
            ->bind(':now', $nowTs, ParameterType::INTEGER);

        $db->setQuery($query)->execute();

        return $db->getAffectedRows() === 1;
    }

    public function releaseLock(string $token): void
    {
        $db    = $this->db;
        $query = $db->createQuery()
            ->update($db->quoteName(self::STATE))
            ->set($db->quoteName('value') . ' = ' . $db->quote(''))
            ->set($db->quoteName('expires') . ' = 0')
            ->where($db->quoteName('name') . ' = ' . $db->quote('lock'))
            ->where($db->quoteName('value') . ' = :token')
            ->bind(':token', $token);

        $db->setQuery($query)->execute();
    }

    public function getObservations(bool $includeResolved = false): array
    {
        $db    = $this->db;
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName(self::OBS))
            ->order($db->quoteName('id'));

        if (!$includeResolved) {
            $query->where($db->quoteName('resolved_at') . ' IS NULL');
        }

        return array_map([$this, 'hydrate'], $db->setQuery($query)->loadObjectList() ?: []);
    }

    public function saveObservation(Observation $o): void
    {
        $row = (object) [
            'identity'             => mb_substr($o->identity, 0, 191),
            'target_version'       => mb_substr($o->targetVersion, 0, 64),
            'name'                 => mb_substr($o->name, 0, 255),
            'installed_version'    => mb_substr($o->installedVersion, 0, 64),
            'extension_id'         => $o->extensionId,
            'is_core'              => $o->isCore ? 1 : 0,
            'severity'             => $o->severity->value,
            'info_url'             => $o->infoUrl !== null ? mb_substr($o->infoUrl, 0, 1024) : null,
            'first_seen'           => $this->fmt($o->firstSeen),
            'last_seen'            => $this->fmt($o->lastSeen),
            'notified_severity'    => $o->notifiedSeverity,
            'security_notified_at' => $this->fmt($o->securityNotifiedAt),
            'unknown_notified_at'  => $this->fmt($o->unknownNotifiedAt),
            'notify_attempts'      => $o->attempts,
            'last_attempt_at'      => $this->fmt($o->lastAttemptAt),
            'last_error'           => $o->lastError !== null ? mb_substr($o->lastError, 0, 255) : null,
            'resolved_at'          => $this->fmt($o->resolvedAt),
        ];

        if ($o->id === null) {
            $this->db->insertObject(self::OBS, $row, 'id');
            $o->id = (int) $row->id;

            return;
        }

        $row->id = $o->id;
        $this->db->updateObject(self::OBS, $row, 'id', true);
    }

    public function resolveMissing(array $seenKeys, \DateTimeImmutable $now): int
    {
        $seen  = array_flip($seenKeys);
        $count = 0;

        foreach ($this->getObservations(false) as $obs) {
            if (!isset($seen[$obs->key()])) {
                $obs->resolvedAt = $now;
                $this->saveObservation($obs);
                $count++;
            }
        }

        return $count;
    }

    public function prune(\DateTimeImmutable $before): int
    {
        $db       = $this->db;
        $beforeTs = $this->fmt($before);
        $query    = $db->createQuery()
            ->delete($db->quoteName(self::OBS))
            ->where($db->quoteName('resolved_at') . ' IS NOT NULL')
            ->where($db->quoteName('resolved_at') . ' < :before')
            ->bind(':before', $beforeTs);

        $db->setQuery($query)->execute();

        return (int) $db->getAffectedRows();
    }

    public function get(string $name): ?string
    {
        $db    = $this->db;
        $query = $db->createQuery()
            ->select($db->quoteName('value'))
            ->from($db->quoteName(self::STATE))
            ->where($db->quoteName('name') . ' = :name')
            ->bind(':name', $name);

        $value = $db->setQuery($query)->loadResult();

        return $value === null || $value === '' ? null : (string) $value;
    }

    public function set(string $name, ?string $value): void
    {
        $this->ensureRow($name);

        $db    = $this->db;
        $value = $value ?? '';
        $query = $db->createQuery()
            ->update($db->quoteName(self::STATE))
            ->set($db->quoteName('value') . ' = :value')
            ->where($db->quoteName('name') . ' = :name')
            ->bind(':value', $value)
            ->bind(':name', $name);

        $db->setQuery($query)->execute();
    }

    private function ensureRow(string $name): void
    {
        $db    = $this->db;
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName(self::STATE))
            ->where($db->quoteName('name') . ' = :name')
            ->bind(':name', $name);

        if ((int) $db->setQuery($query)->loadResult() > 0) {
            return;
        }

        try {
            $row = (object) ['name' => $name, 'value' => '', 'expires' => 0];
            $db->insertObject(self::STATE, $row);
        } catch (\Throwable) {
            // A concurrent run inserted it first (primary key); that is fine.
        }
    }

    private function hydrate(object $row): Observation
    {
        $o = new Observation(
            (string) $row->identity,
            (string) $row->target_version,
            (string) $row->name,
            (string) $row->installed_version,
            (int) $row->extension_id,
            (bool) $row->is_core,
            Severity::fromJoomla($row->severity),
            $row->info_url !== null && $row->info_url !== '' ? (string) $row->info_url : null,
            $this->parse($row->first_seen) ?? new \DateTimeImmutable('@0'),
            $this->parse($row->last_seen) ?? new \DateTimeImmutable('@0'),
        );

        $o->id                 = (int) $row->id;
        $o->notifiedSeverity   = $row->notified_severity === null ? null : (int) $row->notified_severity;
        $o->securityNotifiedAt = $this->parse($row->security_notified_at);
        $o->unknownNotifiedAt  = $this->parse($row->unknown_notified_at);
        $o->attempts           = (int) $row->notify_attempts;
        $o->lastAttemptAt      = $this->parse($row->last_attempt_at);
        $o->lastError          = $row->last_error;
        $o->resolvedAt         = $this->parse($row->resolved_at);

        return $o;
    }

    private function fmt(?\DateTimeImmutable $date): ?string
    {
        return $date?->setTimezone(new \DateTimeZone('UTC'))->format(self::FMT);
    }

    private function parse(mixed $value): ?\DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat(self::FMT, substr((string) $value, 0, 19), new \DateTimeZone('UTC'));

        return $date ?: null;
    }
}
