<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

namespace Buchs\Plugin\Task\Buchsmaintenance\Service;

use Buchs\Plugin\Task\Buchsmaintenance\Domain\DiscoveryResult;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\DiscoveryStatus;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\Severity;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\UpdateItem;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Log\LogEntry;
use Joomla\CMS\Updater\Updater;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Uses Joomla's own update discovery (see docs/joomla-integration.md):
 *  - core:       com_joomlaupdate UpdateModel::refreshUpdates(false)  (respects channel, stability, cache timeout, TUF)
 *  - extensions: Updater::findUpdates($eids, $cacheTimeout, $minimumStability)  (com_installer settings)
 * then reads `#__updates` joined with `#__extensions`.
 *
 * Joomla does not return per-site failure information from findUpdates(). Failures are detected from
 * the application message queue (warnings/errors enqueued by UpdateAdapter / TufFetcher) and from
 * log entries in the "updater" category.
 */
final class JoomlaUpdateDiscovery implements DiscoveryInterface
{
    private const CORE_NAME = 'Joomla CMS';
    private const CORE_RELEASE_NEWS = 'https://www.joomla.org/announcements/release-news/';

    private static bool $loggerRegistered = false;
    private static bool $capturing        = false;

    /** @var string[] */
    private static array $captured = [];

    public function __construct(
        private readonly CMSApplicationInterface $app,
        private readonly DatabaseInterface $db,
    ) {
    }

    public function discover(Settings $settings, \DateTimeImmutable $now): DiscoveryResult
    {
        $status   = DiscoveryStatus::Complete;
        $problems = [];
        $before   = $this->queueSnapshot();

        $this->startCapture();

        try {
            $coreEid = (int) ExtensionHelper::getExtensionRecord('joomla', 'file')->extension_id;

            if ($settings->monitorCore) {
                /** @var \Joomla\Component\Joomlaupdate\Administrator\Model\UpdateModel $model */
                $model = $this->app->bootComponent('com_joomlaupdate')
                    ->getMVCFactory()->createModel('Update', 'Administrator', ['ignore_request' => true]);
                $model->refreshUpdates(false);
            }

            if ($settings->monitorExtensions) {
                $eids = $this->extensionIdsWithUpdateSites($coreEid);

                if ($eids) {
                    $params    = ComponentHelper::getParams('com_installer');
                    $cache     = 3600 * (int) $params->get('cachetimeout', 6);
                    $stability = (int) $params->get('minimum_stability', Updater::STABILITY_STABLE);

                    Updater::getInstance()->findUpdates($eids, $cache, $stability);
                }
            }
        } catch (\Throwable $e) {
            $status     = DiscoveryStatus::Failed;
            $problems[] = UrlSanitizer::scrubText($e->getMessage());
            $coreEid    = $coreEid ?? 0;
        } finally {
            $captured = $this->stopCapture();
        }

        $queued   = $this->newQueueMessages($before);
        $found    = $queued ?: $captured;
        $problems = array_values(array_unique(array_merge($problems, $found)));

        if ($status === DiscoveryStatus::Complete && $problems) {
            $status = DiscoveryStatus::Partial;
        }

        try {
            $items = UpdateFilter::apply($this->readUpdates($coreEid), $settings);
        } catch (\Throwable $e) {
            $status     = DiscoveryStatus::Failed;
            $problems[] = UrlSanitizer::scrubText($e->getMessage());
            $items      = [];
        }

        return new DiscoveryResult($status, $items, $problems, $this->countDisabledSites());
    }

    /**
     * @return int[]
     */
    private function extensionIdsWithUpdateSites(int $coreEid): array
    {
        $db    = $this->db;
        $query = $db->createQuery()
            ->select('DISTINCT ' . $db->quoteName('map.extension_id'))
            ->from($db->quoteName('#__update_sites_extensions', 'map'))
            ->join('INNER', $db->quoteName('#__update_sites', 's'), $db->quoteName('s.update_site_id') . ' = ' . $db->quoteName('map.update_site_id'))
            ->where($db->quoteName('s.enabled') . ' = 1')
            ->where($db->quoteName('map.extension_id') . ' != :core')
            ->bind(':core', $coreEid, ParameterType::INTEGER);

        return array_map('intval', $db->setQuery($query)->loadColumn() ?: []);
    }

    /**
     * @return UpdateItem[]
     */
    private function readUpdates(int $coreEid): array
    {
        $db    = $this->db;
        $query = $db->createQuery()
            ->select($db->quoteName(['u.extension_id', 'u.name', 'u.version', 'u.infourl', 'u.security']))
            ->select($db->quoteName(['e.type', 'e.element', 'e.folder', 'e.client_id', 'e.package_id', 'e.manifest_cache']))
            ->from($db->quoteName('#__updates', 'u'))
            ->join('INNER', $db->quoteName('#__extensions', 'e'), $db->quoteName('e.extension_id') . ' = ' . $db->quoteName('u.extension_id'))
            ->where($db->quoteName('u.extension_id') . ' != 0');

        $items = [];

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $isCore   = (int) $row->extension_id === $coreEid;
            $manifest = json_decode((string) $row->manifest_cache, true) ?: [];

            $installed = $isCore ? \JVERSION : (string) ($manifest['version'] ?? '');
            $infoUrl   = UrlSanitizer::external((string) $row->infourl);

            if ($isCore && $infoUrl === null) {
                $infoUrl = self::CORE_RELEASE_NEWS;
            }

            $items[] = new UpdateItem(
                identity: UpdateItem::makeIdentity((string) $row->type, (string) $row->element, (string) $row->folder, (int) $row->client_id),
                extensionId: (int) $row->extension_id,
                name: $isCore ? self::CORE_NAME : trim((string) $row->name),
                installedVersion: $installed,
                targetVersion: trim((string) $row->version),
                severity: Severity::fromJoomla($row->security),
                infoUrl: $infoUrl,
                isCore: $isCore,
                packageId: (int) $row->package_id,
            );
        }

        return $items;
    }

    private function countDisabledSites(): int
    {
        try {
            $query = $this->db->createQuery()
                ->select('COUNT(*)')
                ->from($this->db->quoteName('#__update_sites'))
                ->where($this->db->quoteName('enabled') . ' = 0');

            return (int) $this->db->setQuery($query)->loadResult();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * @return array<string, int>  Message count per type
     */
    private function queueSnapshot(): array
    {
        $counts = [];

        foreach ($this->flattenQueue() as [$type]) {
            $counts[$type] = ($counts[$type] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * @param  array<string, int>  $before
     *
     * @return string[]
     */
    private function newQueueMessages(array $before): array
    {
        $seen = [];
        $out  = [];

        foreach ($this->flattenQueue() as [$type, $message]) {
            $seen[$type] = ($seen[$type] ?? 0) + 1;

            if ($seen[$type] <= ($before[$type] ?? 0)) {
                continue;
            }

            if (\in_array($type, ['warning', 'error', 'danger'], true)) {
                $out[] = UrlSanitizer::scrubText($message);
            }
        }

        return array_values(array_unique(array_filter($out)));
    }

    /**
     * Normalise CMSApplication ([['message' =>, 'type' =>], ...]) and ConsoleApplication ([type => [msg, ...]]) queues.
     *
     * @return array<array{0: string, 1: string}>
     */
    private function flattenQueue(): array
    {
        try {
            $queue = $this->app->getMessageQueue();
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ((array) $queue as $key => $entry) {
            if (\is_array($entry) && isset($entry['message'])) {
                $out[] = [strtolower((string) ($entry['type'] ?? 'message')), (string) $entry['message']];
            } elseif (\is_array($entry)) {
                foreach ($entry as $message) {
                    $out[] = [strtolower((string) $key), (string) $message];
                }
            }
        }

        return $out;
    }

    private function startCapture(): void
    {
        self::$captured  = [];
        self::$capturing = true;

        if (self::$loggerRegistered) {
            return;
        }

        try {
            Log::addLogger(
                ['logger' => 'callback', 'callback' => [self::class, 'captureLogEntry']],
                Log::WARNING | Log::ERROR | Log::CRITICAL | Log::ALERT | Log::EMERGENCY,
                ['updater']
            );
            self::$loggerRegistered = true;
        } catch (\Throwable) {
            // Capturing is best effort; the message queue remains the primary signal.
        }
    }

    /**
     * @return string[]
     */
    private function stopCapture(): array
    {
        self::$capturing = false;
        $captured        = array_values(array_unique(self::$captured));
        self::$captured  = [];

        return $captured;
    }

    /**
     * @internal Callback for Joomla's CallbackLogger.
     */
    public static function captureLogEntry(LogEntry $entry): void
    {
        if (self::$capturing && \count(self::$captured) < 50) {
            self::$captured[] = UrlSanitizer::scrubText((string) $entry->message);
        }
    }
}
