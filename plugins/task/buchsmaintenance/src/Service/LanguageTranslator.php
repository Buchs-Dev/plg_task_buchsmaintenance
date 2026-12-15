<?php

/**
 * @package     Buchs.Maintenance
 * @subpackage  Task.buchsmaintenance
 *
 * @copyright   (C) Buchs
 * @license     GNU General Public License version 2 or later
 */

namespace Buchs\Plugin\Task\Buchsmaintenance\Service;

use Joomla\CMS\Language\Language;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

final class LanguageTranslator implements TranslatorInterface
{
    public function __construct(private readonly Language $language)
    {
    }

    public function translate(string $key, string|int ...$args): string
    {
        $string = $this->language->_($key);

        return $args ? vsprintf($string, $args) : $string;
    }
}
