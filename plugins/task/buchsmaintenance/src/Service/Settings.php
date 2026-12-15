<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

namespace Buchs\Plugin\Task\Buchsmaintenance\Service;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Task parameters, normalised and validated. Pure PHP so it can be unit tested.
 */
final class Settings
{
    /**
     * @param  string[]  $recipients         Valid email addresses
     * @param  string[]  $invalidRecipients  Rejected entries (for logging)
     * @param  string[]  $exclusions         Lower-case stable identities
     */
    public function __construct(
        public readonly array $recipients = [],
        public readonly array $invalidRecipients = [],
        public readonly string $siteUrl = '',
        public readonly bool $monitorCore = true,
        public readonly bool $monitorExtensions = true,
        public readonly bool $digestEnabled = true,
        public readonly int $digestIntervalDays = 7,
        public readonly bool $unknownImmediate = false,
        public readonly array $exclusions = [],
        public readonly int $failureThreshold = 3,
        public readonly int $retentionDays = 90,
        public readonly string $language = '',
        public readonly bool $useLoginUrlEvent = false,
    ) {
    }

    public static function fromParams(object|array|null $params): self
    {
        $p = (array) ($params ?? []);

        [$valid, $invalid] = self::parseRecipients((string) ($p['recipients'] ?? ''));

        return new self(
            recipients: $valid,
            invalidRecipients: $invalid,
            siteUrl: self::normaliseSiteUrl((string) ($p['site_url'] ?? '')),
            monitorCore: self::bool($p['monitor_core'] ?? 1),
            monitorExtensions: self::bool($p['monitor_extensions'] ?? 1),
            digestEnabled: self::bool($p['digest_enabled'] ?? 1),
            digestIntervalDays: self::clamp($p['digest_interval_days'] ?? 7, 1, 31),
            unknownImmediate: self::bool($p['unknown_immediate'] ?? 0),
            exclusions: self::parseExclusions((string) ($p['exclusions'] ?? '')),
            failureThreshold: self::clamp($p['failure_threshold'] ?? 3, 1, 50),
            retentionDays: self::clamp($p['retention_days'] ?? 90, 7, 3650),
            language: preg_match('/^[a-z]{2,3}-[A-Z]{2}$/', (string) ($p['language_override'] ?? ''))
                ? (string) $p['language_override'] : '',
            useLoginUrlEvent: self::bool($p['use_login_url_event'] ?? 0),
        );
    }

    /**
     * @return array{0: string[], 1: string[]}
     */
    public static function parseRecipients(string $raw): array
    {
        $valid   = [];
        $invalid = [];

        foreach (preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $entry) {
            if (filter_var($entry, FILTER_VALIDATE_EMAIL) !== false) {
                $valid[strtolower($entry)] ??= $entry;
            } else {
                $invalid[] = $entry;
            }
        }

        return [array_values($valid), $invalid];
    }

    /**
     * @return string[]
     */
    public static function parseExclusions(string $raw): array
    {
        $out = [];

        foreach (preg_split('/\R/', $raw) ?: [] as $line) {
            $line = strtolower(trim($line));

            if ($line !== '' && !str_starts_with($line, '#')) {
                $out[$line] = $line;
            }
        }

        return array_values($out);
    }

    public static function normaliseSiteUrl(string $url): string
    {
        $url = trim($url);

        if ($url === '' || !preg_match('#^https?://[^/\s]+#i', $url)) {
            return '';
        }

        $parts = parse_url($url);

        if ($parts === false || empty($parts['host'])) {
            return '';
        }

        $out = strtolower($parts['scheme']) . '://' . $parts['host'];

        if (!empty($parts['port'])) {
            $out .= ':' . $parts['port'];
        }

        $path = rtrim($parts['path'] ?? '', '/');

        // Accept a pasted administrator URL and reduce it to the site root.
        $path = preg_replace('#/administrator(/index\.php)?$#i', '', $path) ?? $path;

        return $out . $path;
    }

    public function isExcluded(string $identity): bool
    {
        return \in_array(strtolower($identity), $this->exclusions, true);
    }

    private static function bool(mixed $value): bool
    {
        return (bool) (int) $value;
    }

    private static function clamp(mixed $value, int $min, int $max): int
    {
        return max($min, min($max, (int) $value));
    }
}
