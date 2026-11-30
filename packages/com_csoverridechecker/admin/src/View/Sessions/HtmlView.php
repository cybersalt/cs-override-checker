<?php

/**
 * @package     Csoverridechecker
 * @copyright   Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csoverridechecker\Administrator\View\Sessions;

defined('_JEXEC') or die;

use Cybersalt\Component\Csoverridechecker\Administrator\Helper\ListFilterHelper;
use Cybersalt\Component\Csoverridechecker\Administrator\Helper\PermissionHelper;
use Cybersalt\Component\Csoverridechecker\Administrator\Helper\SessionsHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

final class HtmlView extends BaseHtmlView
{
    /** @var list<\stdClass> */
    public array $items = [];

    public string $listOrder = 'created_at';

    public string $listDir = 'DESC';

    /** @var array{search: string, name: string, source: string, summary: string, created_from: string, created_to: string, limit: int} */
    public array $filter = [
        'search'       => '',
        'name'         => '',
        'source'       => '',
        'summary'      => '',
        'created_from' => '',
        'created_to'   => '',
        'limit'        => 200,
    ];

    /** @var list<string> */
    public array $sources = [];

    /** @var list<int> */
    public array $limitOptions = SessionsHelper::LIMIT_OPTIONS;

    public bool $hasActiveFilter = false;

    public function display($tpl = null): void
    {
        PermissionHelper::requireView();

        // Sortable columns. Both `order` and `dir` are validated again
        // inside SessionsHelper::listFiltered against an explicit
        // whitelist; this read just normalises the values for the
        // template's column-header link rendering.
        $input = Factory::getApplication()->getInput();
        $this->listOrder = (string) $input->getCmd('order', 'created_at');
        $this->listDir   = strtoupper((string) $input->getCmd('dir', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

        $this->filter['search']       = trim((string) $input->getString('search', ''));
        $this->filter['name']         = trim((string) $input->getString('name', ''));
        $this->filter['source']       = trim((string) $input->getString('source', ''));
        $this->filter['summary']      = trim((string) $input->getString('summary', ''));
        $this->filter['created_from'] = ListFilterHelper::cleanDate((string) $input->getString('created_from', ''));
        $this->filter['created_to']   = ListFilterHelper::cleanDate((string) $input->getString('created_to', ''));
        $this->filter['limit']        = (int) $input->getInt('limit', 200);

        if (!in_array($this->filter['limit'], $this->limitOptions, true)) {
            $this->filter['limit'] = 200;
        }

        $this->hasActiveFilter = $this->filter['search'] !== ''
            || $this->filter['name'] !== ''
            || $this->filter['source'] !== ''
            || $this->filter['summary'] !== ''
            || $this->filter['created_from'] !== ''
            || $this->filter['created_to'] !== '';

        $this->sources = SessionsHelper::distinctSources();

        $this->items = SessionsHelper::listFiltered($this->filter, $this->listOrder, $this->listDir, $this->filter['limit']);

        // multiselect = core's shift-click range selection on the row
        // checkboxes; collapse + Choices.js drive the filter bar.
        $wa = $this->document->getWebAssetManager();
        $wa->useScript('multiselect');
        $wa->useScript('bootstrap.collapse');
        $wa->useScript('choicesjs');
        $wa->useStyle('choicesjs');

        HTMLHelper::_('stylesheet', 'com_csoverridechecker/dashboard.css', ['relative' => true, 'version' => 'auto']);

        $this->addToolbar();
        parent::display($tpl);
    }

    private function addToolbar(): void
    {
        ToolbarHelper::title(Text::_('COM_CSOVERRIDECHECKER_SESSIONS_TITLE'), 'list');
        ToolbarHelper::addNew('sessionform.add', Text::_('COM_CSOVERRIDECHECKER_SESSIONS_NEW'));
        ToolbarHelper::custom(
            'sessions.downloadSelected',
            'download',
            '',
            Text::_('COM_CSOVERRIDECHECKER_SESSIONS_DOWNLOAD_SELECTED'),
            true   // requires at least one row to be checked
        );
        ToolbarHelper::deleteList('', 'sessions.delete', 'JTOOLBAR_DELETE');
    }
}
