<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Installer\InstallerScriptTrait;

/**
 * Refuses installation on unsupported Joomla/PHP versions and blocks accidental downgrades.
 * The plugin is installed disabled (Joomla default); the administrator enables it and creates the task.
 */
return new class () implements InstallerScriptInterface {
    use InstallerScriptTrait;

    protected string $minimumPhp    = '8.3.0';
    protected string $minimumJoomla = '6.2.0';
};
