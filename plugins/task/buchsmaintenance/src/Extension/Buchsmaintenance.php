<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

namespace Buchs\Plugin\Task\Buchsmaintenance\Extension;

use Buchs\Plugin\Task\Buchsmaintenance\Service\DatabaseStateStore;
use Buchs\Plugin\Task\Buchsmaintenance\Service\JoomlaMailTransport;
use Buchs\Plugin\Task\Buchsmaintenance\Service\JoomlaUpdateDiscovery;
use Buchs\Plugin\Task\Buchsmaintenance\Service\LanguageTranslator;
use Buchs\Plugin\Task\Buchsmaintenance\Service\LinkBuilder;
use Buchs\Plugin\Task\Buchsmaintenance\Service\MailRenderer;
use Buchs\Plugin\Task\Buchsmaintenance\Service\MailSendException;
use Buchs\Plugin\Task\Buchsmaintenance\Service\MaintenanceRunner;
use Buchs\Plugin\Task\Buchsmaintenance\Service\NotificationPolicy;
use Buchs\Plugin\Task\Buchsmaintenance\Service\RetryingMailTransport;
use Buchs\Plugin\Task\Buchsmaintenance\Service\Settings;
use Buchs\Plugin\Task\Buchsmaintenance\Service\UrlSanitizer;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\LanguageFactoryAwareTrait;
use Joomla\CMS\Mail\MailerFactoryAwareTrait;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Task plugin offering two routines:
 *  - buchsmaintenance.scan      detect core/extension updates and notify maintainers
 *  - buchsmaintenance.testmail  send a test email with the configured settings
 *
 * Nothing is ever installed by this plugin. Emails link to Joomla's native update screens.
 */
final class Buchsmaintenance extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;
    use TaskPluginTrait;
    use MailerFactoryAwareTrait;
    use LanguageFactoryAwareTrait;

    private const TASKS_MAP = [
        'buchsmaintenance.scan' => [
            'langConstPrefix' => 'PLG_TASK_BUCHSMAINTENANCE_SCAN',
            'method'          => 'scan',
            'form'            => 'scan',
        ],
        'buchsmaintenance.testmail' => [
            'langConstPrefix' => 'PLG_TASK_BUCHSMAINTENANCE_TESTMAIL',
            'method'          => 'testMail',
            'form'            => 'testmail',
        ],
    ];

    private const EXTENSION = 'plg_task_buchsmaintenance';

    /**
     * @var boolean
     */
    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return [
            'onTaskOptionsList'    => 'advertiseRoutines',
            'onExecuteTask'        => 'standardRoutineHandler',
            'onContentPrepareForm' => 'enhanceTaskItemForm',
        ];
    }

    private function scan(ExecuteTaskEvent $event): int
    {
        $settings = $this->settings($event);

        if ($settings === null) {
            return Status::KNOCKOUT;
        }

        $runner = new MaintenanceRunner(
            new JoomlaUpdateDiscovery($this->getApplication(), $this->getDatabase()),
            new DatabaseStateStore($this->getDatabase()),
            new RetryingMailTransport(new JoomlaMailTransport($this->getMailerFactory())),
            new NotificationPolicy(),
            $this->renderer($settings),
            $settings,
            fn (string $message, string $priority) => $this->logTask($message, $priority),
        );

        $report = $runner->run(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));

        return $report->isFailure() ? Status::KNOCKOUT : Status::OK;
    }

    private function testMail(ExecuteTaskEvent $event): int
    {
        $settings = $this->settings($event);

        if ($settings === null) {
            return Status::KNOCKOUT;
        }

        $message = $this->renderer($settings)->testMail(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));

        try {
            (new JoomlaMailTransport($this->getMailerFactory()))->send($settings->recipients, $message);
        } catch (MailSendException $e) {
            $this->logTask('Test email failed: ' . UrlSanitizer::scrubText($e->getMessage()), 'error');

            return Status::KNOCKOUT;
        }

        $this->logTask(sprintf('Test email accepted by the mailer for %d recipient(s). Check the inbox to confirm delivery.', \count($settings->recipients)), 'info');

        return Status::OK;
    }

    private function settings(ExecuteTaskEvent $event): ?Settings
    {
        $settings = Settings::fromParams($event->getArgument('params'));

        foreach ($settings->invalidRecipients as $invalid) {
            $this->logTask('Ignoring invalid recipient: ' . UrlSanitizer::scrubText($invalid, 80), 'warning');
        }

        if (!$settings->recipients) {
            $this->logTask('No valid maintenance recipients configured; nothing was checked or sent.', 'error');

            return null;
        }

        if ($settings->siteUrl === '' && $this->fallbackSiteUrl() === '') {
            $this->logTask('No site URL configured and none can be derived (e.g. when run from CLI); set "Site URL" in the task.', 'error');

            return null;
        }

        return $settings;
    }

    private function renderer(Settings $settings): MailRenderer
    {
        $siteUrl = $settings->siteUrl !== '' ? $settings->siteUrl : $this->fallbackSiteUrl();
        $host    = (string) (parse_url($siteUrl, PHP_URL_HOST) ?: $siteUrl);

        return new MailRenderer(
            new LanguageTranslator($this->mailLanguage($settings)),
            $this->linkBuilder($siteUrl, $settings),
            (string) $this->getApplication()->get('sitename'),
            $host,
        );
    }

    private function linkBuilder(string $siteUrl, Settings $settings): LinkBuilder
    {
        $links = LinkBuilder::forSite($siteUrl);

        if (!$settings->useLoginUrlEvent) {
            return $links;
        }

        // Opt-in: let admin-URL protection plugins add their secret parameter, as core's update notification does.
        // Disabled by default because it places that parameter in email.
        try {
            $uri = new Uri($links->adminEntry());
            $this->getApplication()->triggerEvent('onBuildAdministratorLoginURL', [&$uri]);

            return new LinkBuilder($uri->toString());
        } catch (\Throwable) {
            return $links;
        }
    }

    private function fallbackSiteUrl(): string
    {
        $liveSite = Settings::normaliseSiteUrl((string) $this->getApplication()->get('live_site'));

        if ($liveSite !== '') {
            return $liveSite;
        }

        // Under the CLI scheduler Uri::root() is not the public site URL, so it is not used there.
        if ($this->getApplication()->isClient('cli')) {
            return '';
        }

        return Settings::normaliseSiteUrl(Uri::root());
    }

    /**
     * en-GB is loaded first so a missing translation never shows a raw key; then the requested language.
     */
    private function mailLanguage(Settings $settings): Language
    {
        $tag = $settings->language !== ''
            ? $settings->language
            : (string) ComponentHelper::getParams('com_languages')->get('administrator', 'en-GB');

        $language = $this->getLanguageFactory()->createLanguage($tag, false);
        $paths    = [JPATH_ADMINISTRATOR, JPATH_PLUGINS . '/task/buchsmaintenance'];

        foreach ($paths as $path) {
            $language->load(self::EXTENSION, $path, 'en-GB', true, false);
        }

        if ($tag !== 'en-GB') {
            foreach ($paths as $path) {
                $language->load(self::EXTENSION, $path, $tag, true, false);
            }
        }

        return $language;
    }
}
