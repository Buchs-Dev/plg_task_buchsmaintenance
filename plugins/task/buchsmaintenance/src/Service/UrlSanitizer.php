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
 * Keeps vendor-supplied URLs and error messages free of credentials and download keys.
 */
final class UrlSanitizer
{
    private const SENSITIVE_PARAM = '/(key|token|dlid|pass|secret|auth|sig|license|licence|apikey)/i';

    /**
     * Return a safe http(s) URL for display, or null when it should not be shown.
     */
    public static function external(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '' || preg_match('/[\s<>"]/', $url)) {
            return null;
        }

        $parts = parse_url($url);

        if ($parts === false || empty($parts['host']) || !\in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        $out = strtolower($parts['scheme']) . '://' . $parts['host'];

        if (!empty($parts['port'])) {
            $out .= ':' . $parts['port'];
        }

        $out .= $parts['path'] ?? '';

        if (!empty($parts['query'])) {
            parse_str($parts['query'], $query);

            foreach (array_keys($query) as $name) {
                if (preg_match(self::SENSITIVE_PARAM, (string) $name)) {
                    unset($query[$name]);
                }
            }

            if ($query) {
                $out .= '?' . http_build_query($query);
            }
        }

        return $out;
    }

    /**
     * Strip URLs and markup from free text (e.g. update site error messages) before logging or mailing.
     */
    public static function scrubText(string $text, int $maxLength = 300): string
    {
        // Decode first, then strip: stripping before decoding would turn "&lt;script&gt;" back into markup.
        $text = strip_tags(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = preg_replace('#\b[a-z][a-z0-9+.\-]*://\S+#i', '[URL]', $text) ?? '';
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        if (mb_strlen($text) > $maxLength) {
            $text = mb_substr($text, 0, $maxLength - 1) . '…';
        }

        return $text;
    }
}
