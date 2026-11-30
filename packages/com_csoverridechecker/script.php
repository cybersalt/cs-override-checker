<?php

/**
 * @package     Csoverridechecker
 * @copyright   Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;

final class Com_CsoverridecheckerInstallerScript
{
    private string $minimumJoomla = '5.0.0';
    private string $minimumPhp    = '8.1.0';

    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        if (version_compare(PHP_VERSION, $this->minimumPhp, '<')) {
            Log::add(
                Text::sprintf('COM_CSOVERRIDECHECKER_ERROR_PHP_VERSION', $this->minimumPhp, PHP_VERSION),
                Log::WARNING,
                'jerror'
            );
            return false;
        }

        if (version_compare(JVERSION, $this->minimumJoomla, '<')) {
            Log::add(
                Text::sprintf('COM_CSOVERRIDECHECKER_ERROR_JOOMLA_VERSION', $this->minimumJoomla, JVERSION),
                Log::WARNING,
                'jerror'
            );
            return false;
        }

        return true;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        // Joomla also calls postflight() on uninstall; only install and
        // update need the schema step. The "installed, here's what to do
        // next" messages come from the package script, so a package
        // install shows them once instead of once per extension.
        if (!\in_array($type, ['install', 'update', 'discover_install'], true)) {
            return true;
        }

        // Idempotent schema upgrades. install.mysql.utf8.sql carries
        // the current schema for fresh installs; for existing rows,
        // adding columns has to happen here so we don't depend on the
        // version-comparison-driven <schemas> path running.
        try {
            $this->ensureSchemaUpToDate();
        } catch (\Throwable $e) {
            Log::add('csoverridechecker schema upgrade failed: ' . $e->getMessage(), Log::WARNING, 'jerror');
        }

        return true;
    }

    /**
     * Add columns we need that older installs are missing. Each
     * upgrade step is guarded by a "does the column already exist?"
     * check, so this is safe to run on every postflight regardless
     * of which version we're upgrading from.
     */
    private function ensureSchemaUpToDate(): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        // 1.0.5 (chat-with-Claude): #__csoverridechecker_sessions.messages
        $sessionsTable = $db->replacePrefix('#__csoverridechecker_sessions');
        $db->setQuery(
            'SHOW COLUMNS FROM ' . $db->quoteName($sessionsTable) . ' LIKE ' . $db->quote('messages')
        );
        if ($db->loadResult() === null) {
            $db->setQuery(
                'ALTER TABLE ' . $db->quoteName($sessionsTable)
                . ' ADD COLUMN ' . $db->quoteName('messages') . ' LONGTEXT NULL'
                . ' AFTER ' . $db->quoteName('report_markdown')
            );
            $db->execute();
        }
    }

    public function uninstall(InstallerAdapter $adapter): bool
    {
        return true;
    }
}
