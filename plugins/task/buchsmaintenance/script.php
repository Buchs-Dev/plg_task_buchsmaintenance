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
 *
 * The trait declares `protected string $minimumPhp;` and `$minimumJoomla` without defaults, so they
 * must be assigned here and not redeclared: redeclaring them with a default is a fatal PHP error.
 */
return new class () implements InstallerScriptInterface {
    use InstallerScriptTrait;

    public function __construct()
    {
        $this->minimumPhp    = '8.3.0';
        $this->minimumJoomla = '6.2.0';
    }
};
