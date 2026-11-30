<?php

/**
 * @package     Csoverridechecker
 * @copyright   Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 *
 * Markup for the per-column filters in the Sessions, File backups and
 * Action log filter bars, so the three lists look and behave the same.
 *
 * Every input names the GET filter form it belongs to through the form=""
 * attribute. The filter bar sits inside the list's POST adminForm (which
 * owns the checkboxes and the toolbar's Delete), and form="" keeps the
 * filter values out of that POST.
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csoverridechecker\Administrator\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

final class FilterBarHelper
{
    /**
     * Free-text column filter. Enter submits the filter form.
     */
    public static function text(string $formId, string $name, string $value, string $hintKey, int $minWidth = 200): string
    {
        $hint = self::e(Text::_($hintKey));

        return '<div class="js-stools-field-filter">'
            . '<input type="text" class="form-control" name="' . self::e($name) . '"'
            . ' value="' . self::e($value) . '"'
            . ' placeholder="' . $hint . '" aria-label="' . $hint . '"'
            . ' style="min-width: ' . $minWidth . 'px"'
            . ' form="' . self::e($formId) . '">'
            . '</div>';
    }

    /**
     * Number column filter (e.g. a size bound). Enter submits.
     */
    public static function number(string $formId, string $name, string $value, string $hintKey): string
    {
        $hint = self::e(Text::_($hintKey));

        return '<div class="js-stools-field-filter">'
            . '<input type="number" min="0" step="1" class="form-control" name="' . self::e($name) . '"'
            . ' value="' . self::e($value) . '"'
            . ' placeholder="' . $hint . '" aria-label="' . $hint . '"'
            . ' style="max-width: 160px"'
            . ' form="' . self::e($formId) . '">'
            . '</div>';
    }

    /**
     * A from/to date pair for a date column. Picking a date submits.
     * $columnLabelKey names the column ("Created", "Saved", "Time").
     */
    public static function dateRange(string $formId, string $fromName, string $fromValue, string $toName, string $toValue, string $columnLabelKey): string
    {
        $column = (string) Text::_($columnLabelKey);
        $html   = '';

        foreach ([[$fromName, $fromValue, 'COM_CSOVERRIDECHECKER_FILTER_DATE_FROM'], [$toName, $toValue, 'COM_CSOVERRIDECHECKER_FILTER_DATE_TO']] as [$name, $value, $key]) {
            $label = self::e(Text::sprintf($key, $column));
            $id    = 'csti-filter-' . preg_replace('/[^a-z0-9_-]/i', '', $formId . '-' . $name);

            $html .= '<div class="js-stools-field-filter">'
                . '<div class="input-group">'
                . '<label class="input-group-text" for="' . self::e($id) . '">' . $label . '</label>'
                . '<input type="date" class="form-control" id="' . self::e($id) . '" name="' . self::e($name) . '"'
                . ' value="' . self::e($value) . '"'
                . ' onchange="this.form.submit()"'
                . ' form="' . self::e($formId) . '">'
                . '</div>'
                . '</div>';
        }

        return $html;
    }

    /**
     * Submit button at the end of the filter row, for people who type in a
     * text filter and look for a button rather than pressing Enter.
     */
    public static function apply(string $formId): string
    {
        return '<div class="js-stools-field-filter">'
            . '<button type="submit" class="btn btn-primary" form="' . self::e($formId) . '">'
            . '<span class="icon-filter" aria-hidden="true"></span> '
            . self::e(Text::_('COM_CSOVERRIDECHECKER_FILTER_APPLY'))
            . '</button>'
            . '</div>';
    }

    /**
     * Query string carrying every active filter, for sort links and
     * Dump / CSV links, so they keep what the admin is looking at.
     *
     * @param array<string, scalar> $filter
     * @param list<string>          $skip  keys the caller sets itself
     */
    public static function query(array $filter, array $skip = []): string
    {
        $out = [];

        foreach ($filter as $key => $value) {
            if (\in_array($key, $skip, true) || (string) $value === '') {
                continue;
            }

            $out[$key] = (string) $value;
        }

        return $out === [] ? '' : '&' . http_build_query($out, '', '&', PHP_QUERY_RFC3986);
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
