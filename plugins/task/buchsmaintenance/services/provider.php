<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

\defined('_JEXEC') or die;

use Buchs\Plugin\Task\Buchsmaintenance\Extension\Buchsmaintenance;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            $container->lazy(Buchsmaintenance::class, function (Container $container) {
                $plugin = new Buchsmaintenance((array) PluginHelper::getPlugin('task', 'buchsmaintenance'));
                $plugin->setApplication(Factory::getApplication());
                $plugin->setDatabase($container->get(DatabaseInterface::class));
                $plugin->setMailerFactory($container->get(MailerFactoryInterface::class));
                $plugin->setLanguageFactory($container->get(LanguageFactoryInterface::class));

                return $plugin;
            })
        );
    }
};
