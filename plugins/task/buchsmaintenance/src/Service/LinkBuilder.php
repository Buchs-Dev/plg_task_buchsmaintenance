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
 * Builds links to native Joomla administrator update screens (Phase 1).
 *
 * All links are plain GET navigations to list/overview screens. None of them installs anything:
 * installation always requires an authenticated administrator and Joomla's own POST + CSRF flow.
 * Verified routes (Joomla 6.2.2):
 *  - Core:       index.php?option=com_joomlaupdate
 *  - Extensions: index.php?option=com_installer&view=update  (filter[search]=eid:N narrows to one extension)
 */
final class LinkBuilder
{
    /**
     * @param  string  $adminEntry  Absolute URL of administrator/index.php, optionally already carrying
     *                              query parameters (e.g. added by an admin-URL protection plugin).
     */
    public function __construct(private readonly string $adminEntry)
    {
    }

    public static function forSite(string $siteUrl): self
    {
        return new self(rtrim($siteUrl, '/') . '/administrator/index.php');
    }

    public function adminEntry(): string
    {
        return $this->adminEntry;
    }

    public function core(): string
    {
        return $this->build(['option' => 'com_joomlaupdate']);
    }

    public function allExtensionUpdates(): string
    {
        return $this->build(['option' => 'com_installer', 'view' => 'update']);
    }

    public function extension(int $extensionId): string
    {
        if ($extensionId <= 0) {
            return $this->allExtensionUpdates();
        }

        return $this->build([
            'option' => 'com_installer',
            'view'   => 'update',
            'filter' => ['search' => 'eid:' . $extensionId],
        ]);
    }

    public function forObservation(Observation $observation): string
    {
        return $observation->isCore ? $this->core() : $this->extension($observation->extensionId);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function build(array $params): string
    {
        $base  = $this->adminEntry;
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        return $base . (str_contains($base, '?') ? '&' : '?') . $query;
    }
}
