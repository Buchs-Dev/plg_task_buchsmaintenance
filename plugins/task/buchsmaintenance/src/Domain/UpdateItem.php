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
 * One update offered by Joomla's native update discovery in the current scan.
 */
final class UpdateItem
{
    public function __construct(
        public readonly string $identity,
        public readonly int $extensionId,
        public readonly string $name,
        public readonly string $installedVersion,
        public readonly string $targetVersion,
        public readonly Severity $severity,
        public readonly ?string $infoUrl = null,
        public readonly bool $isCore = false,
        public readonly int $packageId = 0,
    ) {
    }

    /**
     * Stable extension identity, independent of the auto-increment extension_id.
     * Format: type|element|folder|client_id, e.g. "plugin|jce|editors|0".
     */
    public static function makeIdentity(string $type, string $element, string $folder, int $clientId): string
    {
        return strtolower(trim($type)) . '|' . strtolower(trim($element)) . '|' . strtolower(trim($folder)) . '|' . $clientId;
    }

    public function key(): string
    {
        return $this->identity . '@' . $this->targetVersion;
    }

    public function withSeverity(Severity $severity): self
    {
        return new self(
            $this->identity,
            $this->extensionId,
            $this->name,
            $this->installedVersion,
            $this->targetVersion,
            $severity,
            $this->infoUrl,
            $this->isCore,
            $this->packageId,
        );
    }
}
