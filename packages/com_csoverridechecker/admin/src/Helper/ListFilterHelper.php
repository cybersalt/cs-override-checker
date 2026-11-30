<?php

/**
 * @package     Csoverridechecker
 * @copyright   Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 *
 * Shared pieces of the Sessions / File backups / Action log filter bars.
 *
 * Every list stores created_at in UTC (Factory::getDate()->toSql()), but
 * the admin types dates in their own time zone. The range helpers turn a
 * local "from" date into local midnight and a local "to" date into the
 * last second of that day, both converted to UTC, so "to 2026-11-30"
 * includes everything the admin saw stamped 2026-11-30.
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csoverridechecker\Administrator\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;

final class ListFilterHelper
{
    /**
     * Time-range presets for the "since" filter, keyed by URL token.
     *
     * @var array<string, string>
     */
    public const SINCE_PRESETS = [
        '1h'  => 'PT1H',
        '24h' => 'P1D',
        '7d'  => 'P7D',
        '30d' => 'P30D',
    ];

    /**
     * Returns the value if it is a YYYY-MM-DD date, else ''. Used on
     * every date filter read from the request.
     */
    public static function cleanDate(string $value): string
    {
        $value = trim($value);

        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return '';
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : '';
    }

    /**
     * Returns the value if it is a known SINCE_PRESETS key, else ''.
     */
    public static function cleanSince(string $value): string
    {
        return isset(self::SINCE_PRESETS[$value]) ? $value : '';
    }

    /**
     * Returns a non-negative integer as a string, or '' for anything else.
     * Keeps "0" (a real lower bound) apart from "not set".
     */
    public static function cleanNumber(string $value): string
    {
        $value = trim($value);

        return preg_match('/^\d{1,12}$/', $value) ? (string) (int) $value : '';
    }

    /**
     * UTC SQL datetime for local midnight at the start of $date, or null.
     */
    public static function fromUtc(string $date): ?string
    {
        $date = self::cleanDate($date);

        return $date === '' ? null : Factory::getDate($date . ' 00:00:00', self::userTimezone())->toSql();
    }

    /**
     * UTC SQL datetime for the last second of $date in local time, or null.
     */
    public static function toUtc(string $date): ?string
    {
        $date = self::cleanDate($date);

        return $date === '' ? null : Factory::getDate($date . ' 23:59:59', self::userTimezone())->toSql();
    }

    /**
     * UTC SQL datetime for "now minus the preset", or null.
     */
    public static function sinceUtc(string $since): ?string
    {
        if (!isset(self::SINCE_PRESETS[$since])) {
            return null;
        }

        return Factory::getDate('now')->sub(new \DateInterval(self::SINCE_PRESETS[$since]))->toSql();
    }

    /**
     * LIKE pattern for a free-text filter, with % and _ in the user's text
     * matched literally.
     */
    public static function likeContains(string $value): string
    {
        return '%' . addcslashes($value, '%_\\') . '%';
    }

    private static function userTimezone(): string
    {
        try {
            $app  = Factory::getApplication();
            $user = $app->getIdentity();
            $tz   = $user ? (string) $user->getParam('timezone', '') : '';

            return $tz !== '' ? $tz : (string) $app->get('offset', 'UTC');
        } catch (\Throwable $e) {
            return 'UTC';
        }
    }
}
