<?php

/**
 * @package     Csoverridechecker
 * @copyright   Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 *
 * @var \Cybersalt\Component\Csoverridechecker\Administrator\View\Actions\HtmlView $this
 */

declare(strict_types=1);

defined('_JEXEC') or die;

echo \Cybersalt\Component\Csoverridechecker\Administrator\Helper\DisclaimerHelper::renderModalIfNeeded();

use Cybersalt\Component\Csoverridechecker\Administrator\Helper\ActionLogHelper;
use Cybersalt\Component\Csoverridechecker\Administrator\Helper\FilterBarHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

$filter   = $this->filter;
$baseView = 'index.php?option=com_csoverridechecker&view=actions';
$formId   = 'csti-actions-filter-form';

// Sort-link helper. Mirrors the JOOMLA5-LIST-FILTERS-GUIDE pattern: clicking
// a header sorts ascending on first click and flips on subsequent clicks.
// Re-encodes every active filter into the URL so sort doesn't reset state.
$sortLink = static function (string $column, string $label) use ($filter, $baseView): string {
    $isActive = $filter['sort'] === $column;
    $nextDir  = ($isActive && $filter['dir'] === 'asc') ? 'desc' : 'asc';
    $arrow    = $isActive
        ? ($filter['dir'] === 'desc' ? ' <span class="icon-caret-down" aria-hidden="true"></span>' : ' <span class="icon-caret-up" aria-hidden="true"></span>')
        : '';
    $cls = 'csti-sort-link' . ($isActive ? ' csti-sort-active' : '');
    // Route::_() defaults to xhtml=true (returns &amp;). Calling
    // htmlspecialchars on top of that double-encodes to &amp;amp;,
    // and the browser sees query keys like amp;view / amp;sort —
    // with no view= present, Joomla bounces to the dashboard. Pass
    // false here so Route::_ returns raw ampersands; htmlspecialchars
    // below encodes them exactly once.
    $url = Route::_(
        $baseView
        . '&sort=' . urlencode($column)
        . '&dir=' . urlencode($nextDir)
        . FilterBarHelper::query($filter, ['sort', 'dir']),
        false
    );
    return '<a class="' . $cls . '" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
        . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . $arrow . '</a>';
};

$clearUrl = Route::_($baseView, false);

// Stats bar. Every card is a link to the rows it counts (Cybersalt
// "hotlinked stats" rule); the card for the active filter is outlined.
$byAction = $this->stats['by_action'];
$cards    = [
    ['label' => 'COM_CSOVERRIDECHECKER_ACTIONS_STAT_TOTAL', 'count' => $this->stats['total'], 'query' => '', 'tone' => '', 'active' => !$this->hasActiveFilter],
    ['label' => 'COM_CSOVERRIDECHECKER_ACTIONS_STAT_24H', 'count' => $this->stats['last24h'], 'query' => '&since=24h', 'tone' => '', 'active' => $filter['since'] === '24h'],
];

foreach ([
    // -emphasis colours switch with Atum's dark mode; plain text-success
    // and text-danger measured 3.28:1 and 4.07:1 on the dark cards.
    ActionLogHelper::ACTION_FIX_APPLIED      => ['COM_CSOVERRIDECHECKER_ACTIONS_STAT_FIX_APPLIED', 'text-success-emphasis'],
    ActionLogHelper::ACTION_BACKUP_RESTORED  => ['COM_CSOVERRIDECHECKER_ACTIONS_STAT_RESTORED', 'text-success-emphasis'],
    ActionLogHelper::ACTION_FIX_REFUSED      => ['COM_CSOVERRIDECHECKER_ACTIONS_STAT_FIX_REFUSED', 'text-danger-emphasis'],
    ActionLogHelper::ACTION_RESTORE_REFUSED  => ['COM_CSOVERRIDECHECKER_ACTIONS_STAT_RESTORE_REFUSED', 'text-danger-emphasis'],
    ActionLogHelper::ACTION_AUTO_SCAN_RUN    => ['COM_CSOVERRIDECHECKER_ACTIONS_STAT_SCANS', ''],
] as $action => [$label, $tone]) {
    $cards[] = [
        'label'  => $label,
        'count'  => (int) ($byAction[$action] ?? 0),
        'query'  => '&action_type=' . $action,
        'tone'   => $tone,
        'active' => $filter['action_type'] === $action,
    ];
}

// Badge colour per action: changes that happened green, refusals red,
// everything else grey.
$badgeClass = static function (string $action): string {
    if (in_array($action, [ActionLogHelper::ACTION_FIX_APPLIED, ActionLogHelper::ACTION_BACKUP_RESTORED], true)) {
        return 'bg-success';
    }

    if (str_ends_with($action, '_refused')) {
        return 'bg-danger';
    }

    return 'bg-secondary';
};
?>

<div class="container-fluid">
    <p class="text-body-secondary mb-3"><?php echo Text::_('COM_CSOVERRIDECHECKER_ACTIONS_DESCRIPTION'); ?></p>
    <p class="text-body-secondary mb-3"><?php echo Text::_('COM_CSOVERRIDECHECKER_ACTIONS_VS_SESSIONS'); ?></p>

    <div class="row row-cols-2 row-cols-md-4 g-2 mb-3 csti-stats-bar">
        <?php foreach ($cards as $card) : ?>
            <div class="col col-xl">
                <a href="<?php echo $this->escape(Route::_($baseView . $card['query'], false)); ?>"
                   class="card h-100 text-decoration-none csti-stat-card<?php echo $card['active'] ? ' border-primary' : ''; ?>"
                   <?php echo $card['active'] ? 'aria-current="true"' : ''; ?>>
                    <div class="card-body text-center py-2">
                        <div class="h3 mb-0 <?php echo $card['tone']; ?>"><?php echo (int) $card['count']; ?></div>
                        <div class="small text-body-secondary"><?php echo $this->escape(Text::_($card['label'])); ?></div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<form action="<?php echo $this->escape(Uri::getInstance()->toString()); ?>" method="post" name="adminForm" id="adminForm">
    <div class="container-fluid">
        <div class="js-stools clearfix mb-3">
            <div class="js-stools-container-bar d-flex flex-wrap gap-2 align-items-center mb-2">
                <div class="btn-group" role="group">
                    <input type="search" class="form-control" name="search"
                           value="<?php echo $this->escape($filter['search']); ?>"
                           placeholder="<?php echo $this->escape(Text::_('JSEARCH_FILTER')); ?>"
                           aria-label="<?php echo $this->escape(Text::_('JSEARCH_FILTER')); ?>"
                           style="max-width: 240px"
                           form="<?php echo $formId; ?>">
                    <button type="submit" form="<?php echo $formId; ?>" class="btn btn-primary" title="<?php echo $this->escape(Text::_('JSEARCH_FILTER_SUBMIT')); ?>">
                        <span class="icon-search" aria-hidden="true"></span>
                    </button>
                </div>

                <button type="button" class="btn btn-primary"
                        data-bs-toggle="collapse" data-bs-target="#csti-actions-filterbar"
                        aria-expanded="<?php echo $this->hasActiveFilter ? 'true' : 'false'; ?>">
                    <?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_FILTER_OPTIONS')); ?>
                    <span class="icon-caret-down" aria-hidden="true"></span>
                </button>

                <a class="btn btn-danger" href="<?php echo $this->escape($clearUrl); ?>"
                   title="<?php echo $this->escape(Text::_('JSEARCH_FILTER_CLEAR')); ?>">
                    <?php echo $this->escape(Text::_('JSEARCH_FILTER_CLEAR')); ?>
                </a>

                <div class="js-stools-field-list ms-auto">
                    <select name="limit" class="form-select" data-csti-choices
                            style="max-width: 110px"
                            onchange="this.form.submit()"
                            form="<?php echo $formId; ?>"
                            aria-label="<?php echo $this->escape(Text::_('JGLOBAL_LIST_LIMIT')); ?>">
                        <?php foreach ($this->limitOptions as $lim) : ?>
                            <option value="<?php echo (int) $lim; ?>" <?php echo (int) $filter['limit'] === (int) $lim ? 'selected' : ''; ?>><?php echo (int) $lim; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div id="csti-actions-filterbar"
                 class="js-stools-container-list collapse<?php echo $this->hasActiveFilter ? ' show' : ''; ?>">
                <div class="d-flex flex-wrap gap-2 py-2">
                    <div class="js-stools-field-filter">
                        <select name="since" class="form-select" data-csti-choices
                                style="min-width: 180px"
                                onchange="this.form.submit()"
                                form="<?php echo $formId; ?>"
                                aria-label="<?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_ACTIONS_COL_TIME')); ?>">
                            <option value=""><?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_FILTER_ANY_TIME')); ?></option>
                            <?php foreach (['1h', '24h', '7d', '30d'] as $since) : ?>
                                <option value="<?php echo $since; ?>" <?php echo $filter['since'] === $since ? 'selected' : ''; ?>>
                                    <?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_FILTER_SINCE_' . strtoupper($since))); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php echo FilterBarHelper::dateRange($formId, 'time_from', $filter['time_from'], 'time_to', $filter['time_to'], 'COM_CSOVERRIDECHECKER_ACTIONS_COL_TIME'); ?>

                    <div class="js-stools-field-filter">
                        <select name="action_type" class="form-select" data-csti-choices
                                style="min-width: 240px"
                                onchange="this.form.submit()"
                                form="<?php echo $formId; ?>"
                                aria-label="<?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_ACTIONS_COL_ACTION')); ?>">
                            <option value=""><?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_FILTER_ANY_ACTION')); ?></option>
                            <?php foreach ($this->actionTypes as $a) : ?>
                                <option value="<?php echo $this->escape($a); ?>" <?php echo $filter['action_type'] === $a ? 'selected' : ''; ?>>
                                    <?php echo $this->escape($a); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="js-stools-field-filter">
                        <select name="session_id" class="form-select" data-csti-choices
                                style="min-width: 220px"
                                onchange="this.form.submit()"
                                form="<?php echo $formId; ?>"
                                aria-label="<?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_ACTIONS_COL_SESSION')); ?>">
                            <option value=""><?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_FILTER_ANY_SESSION')); ?></option>
                            <?php foreach ($this->sessions as $s) : ?>
                                <option value="<?php echo $this->escape((string) $s['id']); ?>" <?php echo $filter['session_id'] === (string) $s['id'] ? 'selected' : ''; ?>>
                                    <?php echo $this->escape($s['label']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php echo FilterBarHelper::text($formId, 'details', $filter['details'], 'COM_CSOVERRIDECHECKER_FILTER_DETAILS_HINT', 240); ?>
                    <?php echo FilterBarHelper::apply($formId); ?>
                </div>
            </div>
        </div>

        <?php if (empty($this->items)) : ?>
            <div class="alert alert-info">
                <?php if ($this->hasActiveFilter) : ?>
                    <?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_FILTER_NO_MATCHES')); ?>
                <?php else : ?>
                    <?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_ACTIONS_EMPTY')); ?>
                <?php endif; ?>
            </div>
        <?php else : ?>
            <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <?php if ($this->canPurge) : ?>
                            <th class="w-1"><input type="checkbox" name="checkall-toggle" value=""
                                    aria-label="<?php echo $this->escape(Text::_('JGLOBAL_CHECK_ALL')); ?>"
                                    onclick="Joomla.checkAll(this)"></th>
                        <?php endif; ?>
                        <th><?php echo $sortLink('time', Text::_('COM_CSOVERRIDECHECKER_ACTIONS_COL_TIME')); ?></th>
                        <th><?php echo $sortLink('action', Text::_('COM_CSOVERRIDECHECKER_ACTIONS_COL_ACTION')); ?></th>
                        <th><?php echo $sortLink('session', Text::_('COM_CSOVERRIDECHECKER_ACTIONS_COL_SESSION')); ?></th>
                        <th><?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_ACTIONS_COL_DETAILS')); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($this->items as $i => $row) : ?>
                        <?php
                        $details = (string) ($row->details ?? '');
                        $decoded = $details !== '' ? json_decode($details, true) : null;
                        $pretty  = is_array($decoded)
                            ? (string) json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                            : $details;
                        ?>
                        <tr class="row<?php echo $i % 2; ?>">
                            <?php if ($this->canPurge) : ?>
                                <td><input type="checkbox" id="cb<?php echo $i; ?>" name="cid[]" value="<?php echo (int) $row->id; ?>"
                                        aria-label="<?php echo $this->escape(Text::sprintf('JGRID_CHECKBOX_ROW_N', $i + 1)); ?>"
                                        onclick="Joomla.isChecked(this.checked);"></td>
                            <?php endif; ?>
                            <td class="csti-when-cell">
                                <small class="d-block"><?php echo HTMLHelper::_('date', $row->created_at, 'Y-m-d'); ?></small>
                                <small class="text-body-secondary"><?php echo HTMLHelper::_('date', $row->created_at, 'H:i:s'); ?></small>
                            </td>
                            <td><span class="badge <?php echo $badgeClass((string) $row->action); ?>"><?php echo $this->escape($row->action); ?></span></td>
                            <td>
                                <?php if ($row->session_id) : ?>
                                    <a href="<?php echo $this->escape(Route::_('index.php?option=com_csoverridechecker&view=session&id=' . (int) $row->session_id . '&from=actions', false)); ?>">
                                        #<?php echo (int) $row->session_id; ?>
                                    </a>
                                <?php else : ?>
                                    <span class="text-body-secondary">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($details === '') : ?>
                                    <span class="text-body-secondary">&mdash;</span>
                                <?php elseif (mb_strlen($details) <= 120) : ?>
                                    <small><code class="csoverridechecker-detail-code"><?php echo $this->escape($details); ?></code></small>
                                <?php else : ?>
                                    <details class="csti-log-details">
                                        <summary><small><code class="csoverridechecker-detail-code"><?php echo $this->escape(mb_substr($details, 0, 100)); ?>&hellip;</code></small></summary>
                                        <pre class="border rounded p-2 mt-2 mb-0 small csti-log-pre"><?php echo $this->escape($pretty); ?></pre>
                                    </details>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>

    <input type="hidden" name="task" value="">
    <input type="hidden" name="boxchecked" value="0">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>

<?php
// Filter form lives outside the adminForm so submitting it (Enter in a
// text filter, dropdown change, button click) navigates with a clean URL
// instead of POSTing to the Delete handler.
?>
<form method="get" action="<?php echo $this->escape(Route::_($baseView)); ?>" class="js-stools-form" id="<?php echo $formId; ?>">
    <input type="hidden" name="option" value="com_csoverridechecker">
    <input type="hidden" name="view" value="actions">
    <input type="hidden" name="sort" value="<?php echo $this->escape($filter['sort']); ?>">
    <input type="hidden" name="dir" value="<?php echo $this->escape($filter['dir']); ?>">
</form>

<?php
// Dump (new tab) and Download CSV: POST forms carrying the current filters
// and the form token, submitted by the toolbar buttons.
foreach (['dump' => ' target="_blank"', 'csv' => ''] as $exportTask => $exportTarget) : ?>
<form method="post" action="<?php echo $this->escape(Route::_($baseView, false)); ?>" id="csti-export-<?php echo $exportTask; ?>"<?php echo $exportTarget; ?>>
    <input type="hidden" name="task" value="actions.<?php echo $exportTask; ?>">
    <?php foreach ($filter as $key => $value) : ?>
        <?php if ($key !== 'limit' && (string) $value !== '') : ?>
            <input type="hidden" name="<?php echo $this->escape($key); ?>" value="<?php echo $this->escape((string) $value); ?>">
        <?php endif; ?>
    <?php endforeach; ?>
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
<?php endforeach; ?>
<?php if ($this->canPurge) : ?>
    <div class="modal fade" id="csti-clear-all-modal" tabindex="-1" aria-labelledby="csti-clear-all-title" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title fs-5" id="csti-clear-all-title"><?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_ACTIONS_CLEAR_ALL_TITLE')); ?></h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo $this->escape(Text::_('JCLOSE')); ?>"></button>
                </div>
                <div class="modal-body">
                    <p><?php echo $this->escape(Text::plural('COM_CSOVERRIDECHECKER_ACTIONS_CLEAR_ALL_BODY', $this->clearable)); ?></p>
                    <p class="small text-body-secondary mb-0"><?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_ACTIONS_CLEAR_ALL_NOTE')); ?></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo $this->escape(Text::_('JCANCEL')); ?></button>
                    <form action="<?php echo $this->escape(Route::_($baseView, false)); ?>" method="post" class="d-inline">
                        <input type="hidden" name="task" value="actions.clear">
                        <?php echo HTMLHelper::_('form.token'); ?>
                        <button type="submit" class="btn btn-danger">
                            <span class="icon-trash" aria-hidden="true"></span>
                            <?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_ACTIONS_CLEAR_ALL_CONFIRM')); ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof Choices === 'undefined') return;
    document.querySelectorAll('select[data-csti-choices]').forEach(function (el) {
        if (el._cstiChoices) return;
        try {
            el._cstiChoices = new Choices(el, {
                shouldSort: false,
                itemSelectText: '',
                searchEnabled: !el.multiple ? false : true
            });
        } catch (e) { /* noop */ }
    });
});
</script>
