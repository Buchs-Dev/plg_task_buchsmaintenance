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
 * Persistent, site-local record of one observed update (identity + target version).
 * Carries notification state so alerts are sent once and only after mailer success.
 */
final class Observation
{
    public ?int $id = null;
    public ?int $notifiedSeverity = null;
    public ?\DateTimeImmutable $securityNotifiedAt = null;
    public ?\DateTimeImmutable $unknownNotifiedAt = null;
    public int $attempts = 0;
    public ?\DateTimeImmutable $lastAttemptAt = null;
    public ?string $lastError = null;
    public ?\DateTimeImmutable $resolvedAt = null;

    public function __construct(
        public string $identity,
        public string $targetVersion,
        public string $name,
        public string $installedVersion,
        public int $extensionId,
        public bool $isCore,
        public Severity $severity,
        public ?string $infoUrl,
        public \DateTimeImmutable $firstSeen,
        public \DateTimeImmutable $lastSeen,
    ) {
    }

    public static function fromItem(UpdateItem $item, \DateTimeImmutable $now): self
    {
        return new self(
            $item->identity,
            $item->targetVersion,
            $item->name,
            $item->installedVersion,
            $item->extensionId,
            $item->isCore,
            $item->severity,
            $item->infoUrl,
            $now,
            $now,
        );
    }

    public function refreshFrom(UpdateItem $item, \DateTimeImmutable $now): void
    {
        $this->name             = $item->name;
        $this->installedVersion = $item->installedVersion;
        $this->extensionId      = $item->extensionId;
        $this->isCore           = $item->isCore;
        $this->severity         = $item->severity;
        $this->infoUrl          = $item->infoUrl;
        $this->lastSeen         = $now;
        $this->resolvedAt       = null;
    }

    public function key(): string
    {
        return $this->identity . '@' . $this->targetVersion;
    }

    public function isMajorUpgrade(): bool
    {
        $installed = (int) explode('.', $this->installedVersion)[0];
        $target    = (int) explode('.', $this->targetVersion)[0];

        return $installed > 0 && $target > $installed;
    }

    /**
     * True when this record was not confirmed by the scan at $scanTime (last known state).
     */
    public function isStale(\DateTimeImmutable $scanTime): bool
    {
        return $this->lastSeen < $scanTime;
    }
}
