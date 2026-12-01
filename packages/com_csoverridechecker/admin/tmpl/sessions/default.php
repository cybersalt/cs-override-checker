<?php

/**
 * @package     Csoverridechecker
 * @copyright   Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 *
 * @var \Cybersalt\Component\Csoverridechecker\Administrator\View\Sessions\HtmlView $this
 */

declare(strict_types=1);

defined('_JEXEC') or die;

// First-run disclaimer modal (rendered only if the current admin
// user has not yet ticked "do not show again").
echo \Cybersalt\Component\Csoverridechecker\Administrator\Helper\DisclaimerHelper::renderModalIfNeeded();

use Cybersalt\Component\Csoverridechecker\Administrator\Helper\FilterBarHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

$filter   = $this->filter;
$baseView = 'index.php?option=com_csoverridechecker&view=sessions';
$formId   = 'csti-sessions-filter-form';

/**
 * Build a sort-link header. Clicking flips the direction if the column
 * is already the sort column; otherwise sets the column with DESC as
 * the default first click. Every active filter rides along.
 */
$sortHeader = function (string $column, string $labelKey) use ($baseView, $filter): string {
    /** @var \Cybersalt\Component\Csoverridechecker\Administrator\View\Sessions\HtmlView $tpl */
    $tpl    = $this;
    $isCurrent = $tpl->listOrder === $column;
    $nextDir   = ($isCurrent && $tpl->listDir === 'DESC') ? 'ASC' : 'DESC';
    $arrow     = '';
    if ($isCurrent) {
        $arrow = $tpl->listDir === 'DESC'
            ? ' <span class="icon-arrow-down" aria-hidden="true"></span>'
            : ' <span class="icon-arrow-up"   aria-hidden="true"></span>';
    }
    $url = Route::_(
        $baseView . '&order=' . $column . '&dir=' . $nextDir . FilterBarHelper::query($filter),
        false
    );
    return '<a href="' . $tpl->escape($url) . '">' . Text::_($labelKey) . $arrow . '</a>';
};

$clearUrl = Route::_($baseView, false);
?>

<form action="<?php echo $this->escape(Uri::getInstance()->toString()); ?>" method="post" name="adminForm" id="adminForm">
    <div class="container-fluid">
        <p class="text-body-secondary mb-3">
            <?php echo Text::_('COM_CSOVERRIDECHECKER_SESSIONS_INTRO'); ?>
        </p>

        <div class="js-stools clearfix mb-3">
            <div class="js-stools-container-bar d-flex flex-wrap gap-2 align-items-center mb-2">
                <div class="btn-group" role="group">
                    <input type="search" class="form-control" name="search"
                           value="<?php echo $this->escape($filter['search']); ?>"
                           placeholder="<?php echo $this->escape(Text::_('JSEARCH_FILTER')); ?>"
                           aria-label="<?php echo $this->escape(Text::_('JSEARCH_FILTER')); ?>"
                           style="max-width: 240px"
                           form="<?php echo $formId; ?>">
                    <button type="submit" form="<?php echo $formId; ?>" class="btn btn-primary"
                            title="<?php echo $this->escape(Text::_('JSEARCH_FILTER_SUBMIT')); ?>">
                        <span class="icon-search" aria-hidden="true"></span>
                    </button>
                </div>

                <button type="button" class="btn btn-primary"
                        data-bs-toggle="collapse" data-bs-target="#csti-sessions-filterbar"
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

            <div id="csti-sessions-filterbar"
                 class="js-stools-container-list collapse<?php echo $this->hasActiveFilter ? ' show' : ''; ?>">
                <div class="d-flex flex-wrap gap-2 py-2">
                    <?php echo FilterBarHelper::text($formId, 'name', $filter['name'], 'COM_CSOVERRIDECHECKER_FILTER_NAME_HINT'); ?>

                    <div class="js-stools-field-filter">
                        <select name="source" class="form-select" data-csti-choices
                                style="min-width: 180px"
                                onchange="this.form.submit()"
                                form="<?php echo $formId; ?>"
                                aria-label="<?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_SESSIONS_COL_SOURCE')); ?>">
                            <option value=""><?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_FILTER_ANY_SOURCE')); ?></option>
                            <?php foreach ($this->sources as $s) : ?>
                                <option value="<?php echo $this->escape($s); ?>" <?php echo $filter['source'] === $s ? 'selected' : ''; ?>>
                                    <?php echo $this->escape($s); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php echo FilterBarHelper::text($formId, 'summary', $filter['summary'], 'COM_CSOVERRIDECHECKER_FILTER_SUMMARY_HINT'); ?>
                    <?php echo FilterBarHelper::dateRange($formId, 'created_from', $filter['created_from'], 'created_to', $filter['created_to'], 'COM_CSOVERRIDECHECKER_SESSIONS_COL_CREATED'); ?>
                    <?php echo FilterBarHelper::apply($formId); ?>
                </div>
            </div>
        </div>

        <?php if (empty($this->items)) : ?>
            <div class="alert alert-info">
                <?php if ($this->hasActiveFilter) : ?>
                    <?php echo $this->escape(Text::_('COM_CSOVERRIDECHECKER_FILTER_NO_MATCHES')); ?>
                <?php else : ?>
                    <?php echo Text::_('COM_CSOVERRIDECHECKER_SESSIONS_EMPTY'); ?>
                <?php endif; ?>
            </div>
        <?php else : ?>
            <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th class="w-1"><input type="checkbox" name="checkall-toggle" value=""
                                aria-label="<?php echo $this->escape(Text::_('JGLOBAL_CHECK_ALL')); ?>"
                                onclick="Joomla.checkAll(this)"></th>
                        <th><?php echo $sortHeader('name', 'COM_CSOVERRIDECHECKER_SESSIONS_COL_NAME'); ?></th>
                        <th><?php echo $sortHeader('source', 'COM_CSOVERRIDECHECKER_SESSIONS_COL_SOURCE'); ?></th>
                        <th><?php echo Text::_('COM_CSOVERRIDECHECKER_SESSIONS_COL_SUMMARY'); ?></th>
                        <th><?php echo $sortHeader('created_at', 'COM_CSOVERRIDECHECKER_SESSIONS_COL_CREATED'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($this->items as $i => $row) : ?>
                        <?php $url = Route::_('index.php?option=com_csoverridechecker&view=session&id=' . (int) $row->id, false); ?>
                        <tr class="row<?php echo $i % 2; ?>">
                            <td><input type="checkbox" id="cb<?php echo $i; ?>" name="cid[]" value="<?php echo (int) $row->id; ?>"
                                    aria-label="<?php echo $this->escape(Text::sprintf('JGRID_CHECKBOX_ROW_N', $i + 1)); ?>"
                                    onclick="Joomla.isChecked(this.checked);"></td>
                            <td>
                                <a href="<?php echo $this->escape($url); ?>">
                                    <?php echo $this->escape($row->name); ?>
                                </a>
                            </td>
                            <td>
                                <span class="badge bg-secondary"><?php echo $this->escape($row->source); ?></span>
                            </td>
                            <td>
                                <small class="text-body-secondary">
                                    <?php echo $this->escape($row->summary !== '' ? $row->summary : Text::_('COM_CSOVERRIDECHECKER_SESSIONS_NO_SUMMARY')); ?>
                                </small>
                            </td>
                            <td>
                                <small><?php echo HTMLHelper::_('date', $row->created_at, Text::_('DATE_FORMAT_LC5')); ?></small>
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
// instead of POSTing to the Delete handler. The adminForm above still
// owns checkbox state and the toolbar buttons.
?>
<form method="get" action="<?php echo $this->escape(Route::_($baseView)); ?>" class="js-stools-form" id="<?php echo $formId; ?>">
    <input type="hidden" name="option" value="com_csoverridechecker">
    <input type="hidden" name="view" value="sessions">
    <input type="hidden" name="order" value="<?php echo $this->escape($this->listOrder); ?>">
    <input type="hidden" name="dir" value="<?php echo $this->escape($this->listDir); ?>">
</form>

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
