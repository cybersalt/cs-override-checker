<?php

/**
 * @package     Csoverridechecker
 * @copyright   Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csoverridechecker\Administrator\View\Actions;

defined('_JEXEC') or die;

use Cybersalt\Component\Csoverridechecker\Administrator\Helper\ActionsHelper;
use Cybersalt\Component\Csoverridechecker\Administrator\Helper\FilterBarHelper;
use Cybersalt\Component\Csoverridechecker\Administrator\Helper\ListFilterHelper;
use Cybersalt\Component\Csoverridechecker\Administrator\Helper\PermissionHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;

final class HtmlView extends BaseHtmlView
{
    /** @var list<\stdClass> */
    public array $items = [];

    /** @var array{search: string, action_type: string, session_id: string, details: string, since: string, time_from: string, time_to: string, sort: string, dir: string, limit: int} */
    public array $filter = [
        'search'      => '',
        'action_type' => '',
        'session_id'  => '',
        'details'     => '',
        'since'       => '',
        'time_from'   => '',
        'time_to'     => '',
        'sort'        => 'time',
        'dir'         => 'desc',
        'limit'       => 100,
    ];

    /** @var list<string> */
    public array $actionTypes = [];

    /** @var list<array{id: int|string, label: string}> */
    public array $sessions = [];

    /** @var list<int> */
    public array $limitOptions = ActionsHelper::LIMIT_OPTIONS;

    public bool $hasActiveFilter = false;

    public bool $canWrite = false;

    /** Delete / Clear all: core.admin only (PermissionHelper::requireLogAdmin()). */
    public bool $canPurge = false;

    /** Rows Clear all would delete, for its confirmation text. */
    public int $clearable = 0;

    /** @var array{total: int, last24h: int, by_action: array<string, int>} */
    public array $stats = ['total' => 0, 'last24h' => 0, 'by_action' => []];

    public function display($tpl = null): void
    {
        // ACL gate. Joomla's outer core.manage check lets a user with
        // admin access on another component reach this view by URL —
        // requireView() enforces the granular csoverridechecker.view
        // action declared in admin/access.xml.
        PermissionHelper::requireView();

        $this->filter = self::readFilter();

        $this->hasActiveFilter = $this->filter['search'] !== ''
            || $this->filter['action_type'] !== ''
            || $this->filter['session_id'] !== ''
            || $this->filter['details'] !== ''
            || $this->filter['since'] !== ''
            || $this->filter['time_from'] !== ''
            || $this->filter['time_to'] !== '';

        $this->canWrite    = PermissionHelper::hasWrite();
        $this->actionTypes = ActionsHelper::distinctActionTypes();
        $this->sessions    = ActionsHelper::distinctSessions();
        $this->stats       = ActionsHelper::stats();
        $this->canPurge    = PermissionHelper::hasLogAdmin();
        $this->clearable   = $this->canPurge ? ActionsHelper::countClearable() : 0;

        $this->items = ActionsHelper::listFiltered(
            $this->filter,
            $this->filter['sort'],
            $this->filter['dir'],
            $this->filter['limit']
        );

        // Register the assets the js-stools filter bar needs — Bootstrap
        // collapse for the advanced filter row, and Choices.js to wrap
        // every <select> the same way the Joomla core admin does. Without
        // these the filter bar still works, but the selects render at
        // their default Bootstrap height and lose the native chip / pill
        // feel. multiselect gives the row checkboxes shift-click ranges;
        // the modal is the Clear all confirmation.
        $wa = $this->document->getWebAssetManager();
        $wa->useScript('multiselect');
        $wa->useScript('bootstrap.collapse');
        $wa->useScript('bootstrap.modal');
        $wa->useScript('choicesjs');
        $wa->useStyle('choicesjs');

        HTMLHelper::_('stylesheet', 'com_csoverridechecker/dashboard.css', ['relative' => true, 'version' => 'auto']);

        $this->addToolbar();
        parent::display($tpl);
    }

    /**
     * The filter state from the request. Shared with ActionsController so
     * Dump and CSV export exactly the rows the admin is looking at.
     *
     * @return array{search: string, action_type: string, session_id: string, details: string, since: string, time_from: string, time_to: string, sort: string, dir: string, limit: int}
     */
    public static function readFilter(): array
    {
        $input = Factory::getApplication()->getInput();

        $filter = [
            'search'      => trim((string) $input->getString('search', '')),
            'action_type' => trim((string) $input->getString('action_type', '')),
            'session_id'  => trim((string) $input->getString('session_id', '')),
            'details'     => trim((string) $input->getString('details', '')),
            'since'       => ListFilterHelper::cleanSince((string) $input->getCmd('since', '')),
            'time_from'   => ListFilterHelper::cleanDate((string) $input->getString('time_from', '')),
            'time_to'     => ListFilterHelper::cleanDate((string) $input->getString('time_to', '')),
            'sort'        => (string) $input->getCmd('sort', 'time'),
            'dir'         => strtolower((string) $input->getCmd('dir', 'desc')) === 'asc' ? 'asc' : 'desc',
            'limit'       => (int) $input->getInt('limit', 100),
        ];

        if (!in_array($filter['limit'], ActionsHelper::LIMIT_OPTIONS, true)) {
            $filter['limit'] = 100;
        }

        return $filter;
    }

    /**
     * The standard Cybersalt log-viewer button bar, in its standard order:
     * Refresh, Dump, Download CSV, Delete, Clear all.
     */
    private function addToolbar(): void
    {
        ToolbarHelper::title(Text::_('COM_CSOVERRIDECHECKER_ACTIONS_TITLE'), 'list-2');

        $toolbar = $this->getDocument()->getToolbar();
        $current = 'index.php?option=com_csoverridechecker&view=actions' . FilterBarHelper::query($this->filter);

        $toolbar->linkButton('csti-refresh', 'COM_CSOVERRIDECHECKER_ACTIONS_BTN_REFRESH')
            ->url(Route::_($current, false))
            ->icon('icon-loop');

        // Dump and CSV submit small POST forms in the template (current
        // filters + form token), so the token never sits in a URL.
        foreach ([['dump', 'COM_CSOVERRIDECHECKER_ACTIONS_BTN_DUMP', 'icon-file-alt'], ['csv', 'COM_CSOVERRIDECHECKER_ACTIONS_BTN_CSV', 'icon-download']] as [$task, $key, $icon]) {
            $toolbar->customButton('csti-' . $task)
                ->html(
                    '<joomla-toolbar-button id="toolbar-csti-' . $task . '">'
                    . '<button type="submit" form="csti-export-' . $task . '" class="btn btn-primary">'
                    . '<span class="' . $icon . '" aria-hidden="true"></span> '
                    . htmlspecialchars(Text::_($key), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</button></joomla-toolbar-button>'
                );
        }

        if ($this->canPurge) {
            $toolbar->delete('actions.delete', 'JTOOLBAR_DELETE')
                ->message('JGLOBAL_CONFIRM_DELETE')
                ->listCheck(true);

            // A plain button that opens the confirmation modal in the
            // template. Toolbar popupButton's selector mode is deprecated
            // in Joomla 5 and goes away in 6.
            $label = htmlspecialchars(Text::_('COM_CSOVERRIDECHECKER_ACTIONS_BTN_CLEAR_ALL'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $toolbar->customButton('csti-clear-all')
                ->html(
                    '<joomla-toolbar-button id="toolbar-csti-clear-all">'
                    . '<button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#csti-clear-all-modal">'
                    . '<span class="icon-trash" aria-hidden="true"></span> ' . $label
                    . '</button></joomla-toolbar-button>'
                );
        }
    }
}
