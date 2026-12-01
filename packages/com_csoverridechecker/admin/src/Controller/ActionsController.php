<?php

/**
 * @package     Csoverridechecker
 * @copyright   Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 *
 * Action log tasks behind the standard log-viewer buttons: Dump (plain
 * text in a new tab, for pasting into a support request), Download CSV,
 * Delete selected rows and Clear all. Dump and CSV export the rows the
 * current filters match, read the same way the list view reads them; they
 * are POSTed so the form token never sits in a URL. Delete and Clear all
 * need core.admin (PermissionHelper::requireLogAdmin()).
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csoverridechecker\Administrator\Controller;

defined('_JEXEC') or die;

use Cybersalt\Component\Csoverridechecker\Administrator\Helper\ActionsHelper;
use Cybersalt\Component\Csoverridechecker\Administrator\Helper\PermissionHelper;
use Cybersalt\Component\Csoverridechecker\Administrator\Helper\SupportHelper;
use Cybersalt\Component\Csoverridechecker\Administrator\View\Actions\HtmlView;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Throwable;

final class ActionsController extends BaseController
{
    protected $default_view = 'actions';

    public function dump(): void
    {
        $this->checkToken();
        PermissionHelper::requireView();

        $filter = HtmlView::readFilter();
        $rows   = ActionsHelper::listForExport($filter, $filter['sort'], $filter['dir']);

        $active = [];
        foreach (['search', 'action_type', 'session_id', 'details', 'since', 'time_from', 'time_to'] as $key) {
            if ($filter[$key] !== '') {
                $active[] = $key . '=' . $filter[$key];
            }
        }

        $lines = [
            'Cybersalt Override Checker - Action log',
            'Site:      ' . rtrim(Uri::root(), '/'),
            'Exported:  ' . HTMLHelper::_('date', 'now', 'Y-m-d H:i:s T'),
            'Filters:   ' . ($active === [] ? '(none)' : implode(', ', $active)),
            'Rows:      ' . \count($rows) . (\count($rows) >= ActionsHelper::EXPORT_MAX ? ' (export limit reached)' : ''),
            str_repeat('-', 72),
        ];

        foreach ($rows as $row) {
            $lines[] = HTMLHelper::_('date', $row->created_at, 'Y-m-d H:i:s')
                . '  ' . $row->action
                . '  session ' . ($row->session_id ? '#' . (int) $row->session_id : '-')
                . '  user ' . (int) $row->user_id
                . ($row->details !== null && $row->details !== '' ? "\n    " . $row->details : '');
        }

        $this->send(implode("\n", $lines) . "\n", 'text/plain; charset=utf-8', null);
    }

    public function csv(): void
    {
        $this->checkToken();
        PermissionHelper::requireView();

        $filter = HtmlView::readFilter();
        $rows   = ActionsHelper::listForExport($filter, $filter['sort'], $filter['dir']);

        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['id', 'time', 'time_utc', 'action', 'session_id', 'user_id', 'details'], ',', '"', '');

        foreach ($rows as $row) {
            fputcsv($out, array_map([self::class, 'csvCell'], [
                (string) (int) $row->id,
                HTMLHelper::_('date', $row->created_at, 'Y-m-d H:i:s'),
                (string) $row->created_at,
                (string) $row->action,
                $row->session_id ? (string) (int) $row->session_id : '',
                (string) (int) $row->user_id,
                (string) ($row->details ?? ''),
            ]), ',', '"', '');
        }

        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        $this->send($csv, 'text/csv; charset=utf-8', 'csoverridechecker-log-' . date('Ymd-His') . '.csv');
    }

    public function delete(): void
    {
        $this->checkToken();
        PermissionHelper::requireLogAdmin();

        /** @var CMSApplication $app */
        $app = $this->app;
        $ids = (array) $app->getInput()->get('cid', [], 'array');

        try {
            $count = ActionsHelper::deleteRows(array_map('intval', $ids));
            $app->enqueueMessage(Text::plural('COM_CSOVERRIDECHECKER_ACTIONS_N_DELETED', $count), 'success');
        } catch (Throwable $e) {
            $app->enqueueMessage(SupportHelper::withContact(Text::sprintf('COM_CSOVERRIDECHECKER_ACTIONS_DELETE_ERROR', htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_csoverridechecker&view=actions', false));
    }

    public function clear(): void
    {
        $this->checkToken();
        PermissionHelper::requireLogAdmin();

        /** @var CMSApplication $app */
        $app = $this->app;

        try {
            $count = ActionsHelper::clearAll();
            $app->enqueueMessage(Text::plural('COM_CSOVERRIDECHECKER_ACTIONS_N_CLEARED', $count), 'success');
        } catch (Throwable $e) {
            $app->enqueueMessage(SupportHelper::withContact(Text::sprintf('COM_CSOVERRIDECHECKER_ACTIONS_DELETE_ERROR', htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_csoverridechecker&view=actions', false));
    }

    /**
     * Spreadsheet apps run a cell that starts with = + - @ as a formula.
     * Log details can hold text an AI or a visitor wrote, so prefix those.
     */
    private static function csvCell(string $value): string
    {
        return $value !== '' && strpbrk($value[0], "=+-@\t\r") !== false ? "'" . $value : $value;
    }

    private function send(string $body, string $contentType, ?string $filename): void
    {
        /** @var CMSApplication $app */
        $app = $this->app;

        $app->setHeader('Content-Type', $contentType, true);
        $app->setHeader('Cache-Control', 'no-store', true);
        $app->setHeader('X-Content-Type-Options', 'nosniff', true);

        if ($filename !== null) {
            $app->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"', true);
        }

        $app->sendHeaders();
        echo $body;
        $app->close();
    }
}
