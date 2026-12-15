<?php

namespace Buchs\Maintenance\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Regression test: 0.1.0's script.php redeclared the trait's $minimumPhp with a default value,
 * which is a fatal error when Joomla loads the script during installation.
 */
final class InstallerScriptTest extends TestCase
{
    public function testScriptComposesWithJoomlaTraitAndSetsMinimums(): void
    {
        $fixtures = \dirname(__DIR__) . '/Fixtures/joomla-6.2.2';

        require_once $fixtures . '/InstallerScriptInterface.php';
        require_once $fixtures . '/InstallerScriptTrait.php';

        $script = require \dirname(__DIR__, 2) . '/plugins/task/buchsmaintenance/script.php';

        self::assertInstanceOf(\Joomla\CMS\Installer\InstallerScriptInterface::class, $script);

        $reflection = new \ReflectionObject($script);

        self::assertSame('8.3.0', $reflection->getProperty('minimumPhp')->getValue($script));
        self::assertSame('6.2.0', $reflection->getProperty('minimumJoomla')->getValue($script));
    }
}
