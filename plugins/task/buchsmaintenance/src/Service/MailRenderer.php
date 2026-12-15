<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

namespace Buchs\Plugin\Task\Buchsmaintenance\Service;

use Buchs\Plugin\Task\Buchsmaintenance\Domain\DiscoveryStatus;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\MailMessage;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\Observation;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\ScanContext;
use Buchs\Plugin\Task\Buchsmaintenance\Domain\Severity;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Renders HTML + plain-text emails. Every vendor-supplied value is escaped in HTML and
 * stripped of control characters in text. No download keys or credential-bearing URLs are rendered.
 */
final class MailRenderer
{
    public function __construct(
        private readonly TranslatorInterface $t,
        private readonly LinkBuilder $links,
        private readonly string $siteName,
        private readonly string $siteHost,
    ) {
    }

    /**
     * @param  Observation[]  $items
     */
    public function securityAlert(array $items, ScanContext $ctx): MailMessage
    {
        $hasSecurity = false;

        foreach ($items as $item) {
            $hasSecurity = $hasSecurity || $item->severity->isSecurity();
        }

        $subjectKey = $hasSecurity ? 'PLG_TASK_BUCHSMAINTENANCE_MAIL_SUBJECT_SECURITY' : 'PLG_TASK_BUCHSMAINTENANCE_MAIL_SUBJECT_UNKNOWN';
        $introKey   = $hasSecurity ? 'PLG_TASK_BUCHSMAINTENANCE_MAIL_INTRO_SECURITY' : 'PLG_TASK_BUCHSMAINTENANCE_MAIL_INTRO_UNKNOWN';

        return $this->compose($subjectKey, $introKey, $items, $ctx, false);
    }

    /**
     * @param  Observation[]  $items
     */
    public function digest(array $items, ScanContext $ctx): MailMessage
    {
        return $this->compose('PLG_TASK_BUCHSMAINTENANCE_MAIL_SUBJECT_DIGEST', 'PLG_TASK_BUCHSMAINTENANCE_MAIL_INTRO_DIGEST', $items, $ctx, true);
    }

    public function failureAlert(ScanContext $ctx): MailMessage
    {
        $intro = $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_INTRO_FAILURE', $ctx->consecutiveFailures);

        $html = [$this->p($intro), $this->statusHtml($ctx)];
        $text = [$intro, '', $this->statusText($ctx)];

        $html[] = $this->p($this->link($this->links->allExtensionUpdates(), $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_OPEN_ALL')));
        $text[] = $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_OPEN_ALL') . ': ' . $this->links->allExtensionUpdates();

        return $this->finish('PLG_TASK_BUCHSMAINTENANCE_MAIL_SUBJECT_FAILURE', $html, $text);
    }

    public function testMail(\DateTimeImmutable $now): MailMessage
    {
        $intro = $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_INTRO_TEST', $this->date($now));

        $html = [
            $this->p($intro),
            $this->p($this->link($this->links->core(), $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_OPEN_CORE'))),
            $this->p($this->link($this->links->allExtensionUpdates(), $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_OPEN_ALL'))),
        ];
        $text = [
            $intro,
            '',
            $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_OPEN_CORE') . ': ' . $this->links->core(),
            $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_OPEN_ALL') . ': ' . $this->links->allExtensionUpdates(),
        ];

        return $this->finish('PLG_TASK_BUCHSMAINTENANCE_MAIL_SUBJECT_TEST', $html, $text);
    }

    /**
     * @param  Observation[]  $items
     */
    private function compose(string $subjectKey, string $introKey, array $items, ScanContext $ctx, bool $withLimitations): MailMessage
    {
        $intro = $this->t->translate($introKey, \count($items));
        $html  = [$this->p($intro), $this->statusHtml($ctx)];
        $text  = [$intro, '', $this->statusText($ctx), ''];

        foreach ($items as $item) {
            [$itemHtml, $itemText] = $this->item($item, $ctx);
            $html[]                = $itemHtml;
            $text[]                = $itemText;
        }

        $html[] = $this->p(
            $this->link($this->links->core(), $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_OPEN_CORE'))
            . '<br>' . $this->link($this->links->allExtensionUpdates(), $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_OPEN_ALL'))
        );
        $text[] = $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_OPEN_CORE') . ': ' . $this->links->core();
        $text[] = $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_OPEN_ALL') . ': ' . $this->links->allExtensionUpdates();
        $text[] = '';

        if ($withLimitations) {
            $limitation = $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_LIMITATIONS');
            $html[]     = $this->p($this->e($limitation), 'color:#555;font-size:12px');
            $text[]     = $limitation;
            $text[]     = '';
        }

        return $this->finish($subjectKey, $html, $text);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function item(Observation $item, ScanContext $ctx): array
    {
        $name     = $this->clean($item->name);
        $versions = $this->clean($item->installedVersion) . ' → ' . $this->clean($item->targetVersion);
        $sevLabel = $this->severityLabel($item);
        $review   = $this->links->forObservation($item);
        $reviewTx = $this->t->translate($item->isCore ? 'PLG_TASK_BUCHSMAINTENANCE_MAIL_REVIEW_CORE' : 'PLG_TASK_BUCHSMAINTENANCE_MAIL_REVIEW_EXTENSION');
        $color    = match (true) {
            $item->severity->value >= Severity::High->value => '#b00020',
            $item->severity->isSecurity()                   => '#b26a00',
            default                                         => '#555555',
        };

        $lines = [
            [$this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_VERSIONS'), $versions],
            [$this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_SECURITY'), $sevLabel],
        ];

        $notes = [];

        if ($item->isCore && $item->isMajorUpgrade()) {
            $notes[] = $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_MAJOR_UPGRADE');
        }

        if ($item->isStale($ctx->scanTime)) {
            $notes[] = $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_STALE', $this->date($item->lastSeen));
        }

        $html  = '<div style="margin:0 0 16px;padding:8px 12px;border-left:4px solid ' . $color . '">';
        $html .= '<strong>' . $this->e($name) . '</strong><br>';

        foreach ($lines as [$label, $value]) {
            $html .= $this->e($label) . ': ' . $this->e($value) . '<br>';
        }

        foreach ($notes as $note) {
            $html .= '<em>' . $this->e($note) . '</em><br>';
        }

        if ($item->infoUrl !== null) {
            $html .= $this->link($item->infoUrl, $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_RELEASE_NOTES')) . ' &middot; ';
        }

        $html .= $this->link($review, $reviewTx);
        $html .= '<br><span style="color:#888;font-size:11px">' . $this->e($this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_IDENTITY')) . ': '
            . $this->e($item->identity) . '</span></div>';

        $text = $name . "\n";

        foreach ($lines as [$label, $value]) {
            $text .= '  ' . $label . ': ' . $value . "\n";
        }

        foreach ($notes as $note) {
            $text .= '  ! ' . $note . "\n";
        }

        if ($item->infoUrl !== null) {
            $text .= '  ' . $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_RELEASE_NOTES') . ': ' . $item->infoUrl . "\n";
        }

        $text .= '  ' . $reviewTx . ': ' . $review . "\n";
        $text .= '  ' . $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_IDENTITY') . ': ' . $item->identity . "\n";

        return [$html, $text];
    }

    private function severityLabel(Observation $item): string
    {
        $label = $this->t->translate($item->severity->languageKey());

        if ($item->severity === Severity::Unknown) {
            $label .= ' — ' . $this->t->translate(
                $item->isCore ? 'PLG_TASK_BUCHSMAINTENANCE_MAIL_UNKNOWN_CORE' : 'PLG_TASK_BUCHSMAINTENANCE_MAIL_UNKNOWN_EXTENSION'
            );
        } else {
            $label .= ' — ' . $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_VENDOR_REPORTED');
        }

        return $label;
    }

    private function statusHtml(ScanContext $ctx): string
    {
        $out = '';

        foreach ($this->statusLines($ctx) as [$line, $warn]) {
            $out .= $warn
                ? '<strong style="color:#b00020">' . $this->e($line) . '</strong><br>'
                : $this->e($line) . '<br>';
        }

        if ($ctx->problems) {
            $out .= '<ul style="color:#b00020">';

            foreach ($ctx->problems as $problem) {
                $out .= '<li>' . $this->e($this->clean($problem)) . '</li>';
            }

            $out .= '</ul>';
        }

        return $this->p($out);
    }

    private function statusText(ScanContext $ctx): string
    {
        $lines = [];

        foreach ($this->statusLines($ctx) as [$line, $warn]) {
            $lines[] = ($warn ? '!! ' : '') . $line;
        }

        foreach ($ctx->problems as $problem) {
            $lines[] = '   - ' . $this->clean($problem);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @return array<array{0: string, 1: bool}>
     */
    private function statusLines(ScanContext $ctx): array
    {
        $lines = [
            [$this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_SITE') . ': ' . $this->clean($this->siteName) . ' (' . $this->clean($this->siteHost) . ')', false],
            [$this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_SCAN_TIME') . ': ' . $this->date($ctx->scanTime), false],
            [
                $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_DISCOVERY') . ': ' . $this->t->translate($ctx->status->languageKey()),
                $ctx->status !== DiscoveryStatus::Complete,
            ],
        ];

        if ($ctx->status !== DiscoveryStatus::Complete) {
            $lines[] = [
                $ctx->lastCompleteScan
                    ? $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_LAST_COMPLETE', $this->date($ctx->lastCompleteScan))
                    : $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_NO_COMPLETE'),
                true,
            ];
        }

        if ($ctx->disabledSites > 0) {
            $lines[] = [$this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_DISABLED_SITES', $ctx->disabledSites), true];
        }

        return $lines;
    }

    /**
     * @param  string[]  $html
     * @param  string[]  $text
     */
    private function finish(string $subjectKey, array $html, array $text): MailMessage
    {
        $footer = $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_FOOTER');
        $html[] = $this->p($this->e($footer), 'color:#555;font-size:12px');
        $text[] = '--';
        $text[] = $footer;

        $subject = $this->t->translate('PLG_TASK_BUCHSMAINTENANCE_MAIL_PREFIX') . ' '
            . $this->t->translate($subjectKey, $this->clean($this->siteHost));

        $body = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . $this->e($subject) . '</title></head>'
            . '<body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.45;color:#222">'
            . implode("\n", $html) . '</body></html>';

        return new MailMessage(
            $this->clean($subject),
            $body,
            preg_replace("/\n{3,}/", "\n\n", implode("\n", $text)) ?? ''
        );
    }

    private function p(string $innerHtml, string $style = ''): string
    {
        return '<p' . ($style !== '' ? ' style="' . $style . '"' : '') . '>' . $innerHtml . '</p>';
    }

    private function link(string $url, string $label): string
    {
        return '<a href="' . $this->e($url) . '">' . $this->e($label) . '</a>';
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /**
     * Remove control characters (incl. CR/LF, which could otherwise inject headers via the subject).
     */
    private function clean(string $value): string
    {
        return trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '');
    }

    private function date(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i') . ' UTC';
    }
}
