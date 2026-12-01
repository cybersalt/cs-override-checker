<?php

/**
 * @package     Csoverridechecker
 * @copyright   Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csoverridechecker\Administrator\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

final class ActionsHelper
{
    /**
     * Sortable column whitelist — keys are the URL-facing sort tokens,
     * values are the DB column names. Anything outside this list is
     * silently rejected by listFiltered() and falls back to created_at.
     *
     * @var array<string, string>
     */
    private const SORT_COLUMNS = [
        'time'    => 'created_at',
        'session' => 'session_id',
        'action'  => 'action',
    ];

    public const LIMIT_OPTIONS = [20, 50, 100, 200, 500];

    public const EXPORT_MAX = 10000;

    /**
     * Actions that hold state rather than history. Delete and Clear all
     * leave them alone (see deleteRows()).
     *
     * @var list<string>
     */
    public const KEEP_ACTIONS = [ActionLogHelper::ACTION_DISCLAIMER_ACKNOWLEDGED];

    /**
     * @return list<\stdClass>
     */
    public static function listRecent(int $limit = 200): array
    {
        return self::listFiltered([], 'time', 'desc', $limit);
    }

    /**
     * @param array{search?: string, action_type?: string, session_id?: int|string, details?: string, since?: string, time_from?: string, time_to?: string} $filter
     * @return list<\stdClass>
     */
    public static function listFiltered(array $filter, string $sort = 'time', string $dir = 'desc', int $limit = 100): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = self::buildBaseQuery($db, $filter);

        $column   = self::SORT_COLUMNS[$sort] ?? 'created_at';
        $direction = strtolower($dir) === 'asc' ? 'ASC' : 'DESC';
        $query->order($db->quoteName($column) . ' ' . $direction);

        // Secondary sort on id so rows with identical timestamps remain
        // deterministically ordered across page reloads.
        $query->order($db->quoteName('id') . ' ' . $direction);

        $limit = max(1, min(500, $limit));
        $db->setQuery($query, 0, $limit);

        return $db->loadObjectList() ?: [];
    }

    /**
     * Distinct action types currently present in the table, for the
     * filter dropdown. Sorted alphabetically.
     *
     * @return list<string>
     */
    public static function distinctActionTypes(): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $query = $db->getQuery(true)
            ->select('DISTINCT ' . $db->quoteName('action'))
            ->from($db->quoteName('#__csoverridechecker_actions'))
            ->order($db->quoteName('action') . ' ASC');

        $rows = $db->setQuery($query)->loadColumn() ?: [];
        return array_values(array_filter(array_map('strval', $rows), static fn ($v) => $v !== ''));
    }

    /**
     * Distinct session ids referenced from this log table, joined with
     * the sessions table for the display name. Drives the session-id
     * filter dropdown so users can pick instead of typing a number.
     *
     * Includes a synthetic 'none' entry if any orphaned rows (rows whose
     * session_id is NULL) exist, so users can find them via the filter.
     *
     * @return list<array{id: int|string, label: string}>
     */
    public static function distinctSessions(): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $query = $db->getQuery(true)
            ->select([
                'DISTINCT ' . $db->quoteName('a.session_id', 'id'),
                $db->quoteName('s.name', 'name'),
            ])
            ->from($db->quoteName('#__csoverridechecker_actions', 'a'))
            ->leftJoin(
                $db->quoteName('#__csoverridechecker_sessions', 's')
                . ' ON ' . $db->quoteName('s.id') . ' = ' . $db->quoteName('a.session_id')
            )
            ->where($db->quoteName('a.session_id') . ' IS NOT NULL')
            ->order($db->quoteName('a.session_id') . ' DESC');

        $rows = $db->setQuery($query)->loadObjectList() ?: [];

        $out = [];
        foreach ($rows as $row) {
            $id    = (int) $row->id;
            $name  = trim((string) ($row->name ?? ''));
            $label = $name !== '' ? '#' . $id . ' — ' . $name : '#' . $id;
            $out[] = ['id' => $id, 'label' => $label];
        }

        // Detect orphans (session_id IS NULL) so the dropdown can offer
        // a "none" filter that surfaces audit rows whose session was
        // never set (legacy data, manual ActionLog calls without a sid).
        $orphanQuery = $db->getQuery(true)
            ->select('1')
            ->from($db->quoteName('#__csoverridechecker_actions'))
            ->where($db->quoteName('session_id') . ' IS NULL');

        if ($db->setQuery($orphanQuery, 0, 1)->loadResult() !== null) {
            array_unshift($out, ['id' => 'none', 'label' => '(no session)']);
        }

        return $out;
    }

    /**
     * Every row matching the filter, for the Dump and CSV exports. Capped
     * at EXPORT_MAX rows so a huge log can't exhaust memory; the cap is
     * far above what the list view shows.
     *
     * @param array{search?: string, action_type?: string, session_id?: int|string, details?: string, since?: string, time_from?: string, time_to?: string} $filter
     * @return list<\stdClass>
     */
    public static function listForExport(array $filter, string $sort = 'time', string $dir = 'desc'): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = self::buildBaseQuery($db, $filter);

        $column    = self::SORT_COLUMNS[$sort] ?? 'created_at';
        $direction = strtolower($dir) === 'asc' ? 'ASC' : 'DESC';
        $query->order($db->quoteName($column) . ' ' . $direction);
        $query->order($db->quoteName('id') . ' ' . $direction);

        $db->setQuery($query, 0, self::EXPORT_MAX);

        return $db->loadObjectList() ?: [];
    }

    /**
     * Counts for the stats bar above the Action log. Each count matches a
     * filter link, so a card opens the rows it counts.
     *
     * @return array{total: int, last24h: int, by_action: array<string, int>}
     */
    public static function stats(): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $table = $db->quoteName('#__csoverridechecker_actions');

        $total = (int) $db->setQuery(
            $db->getQuery(true)->select('COUNT(*)')->from($table)
        )->loadResult();

        $cutoff  = ListFilterHelper::sinceUtc('24h');
        $last24h = (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($table)
                ->where($db->quoteName('created_at') . ' >= :cutoff')
                ->bind(':cutoff', $cutoff)
        )->loadResult();

        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select([$db->quoteName('action'), 'COUNT(*) AS ' . $db->quoteName('n')])
                ->from($table)
                ->group($db->quoteName('action'))
        )->loadObjectList() ?: [];

        $byAction = [];
        foreach ($rows as $row) {
            $byAction[(string) $row->action] = (int) $row->n;
        }

        return ['total' => $total, 'last24h' => $last24h, 'by_action' => $byAction];
    }

    /**
     * Delete the given rows, then record that it happened, so a trimmed
     * log still shows who trimmed it.
     *
     * Rows in KEEP_ACTIONS survive: DisclaimerHelper reads its "don't show
     * again" state from this table, so deleting them would show every
     * admin the first-run notice again.
     *
     * @param list<int> $ids
     */
    public static function deleteRows(array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($i) => $i > 0)));
        if ($ids === []) {
            return 0;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName('#__csoverridechecker_actions'))
                ->whereIn($db->quoteName('id'), $ids)
                ->whereNotIn($db->quoteName('action'), self::KEEP_ACTIONS, ParameterType::STRING)
        )->execute();

        $deleted = (int) $db->getAffectedRows();

        ActionLogHelper::log(ActionLogHelper::ACTION_LOG_ROWS_DELETED, ['count' => $deleted, 'ids' => $ids]);

        return $deleted;
    }

    /**
     * How many rows Clear all would delete (everything but KEEP_ACTIONS).
     */
    public static function countClearable(): int
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        return (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__csoverridechecker_actions'))
                ->whereNotIn($db->quoteName('action'), self::KEEP_ACTIONS, ParameterType::STRING)
        )->loadResult();
    }

    /**
     * Empty the log except KEEP_ACTIONS, then write one row saying so
     * (with the count and the user), so a cleared log never looks like a
     * log nothing happened in.
     */
    public static function clearAll(): int
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $count = self::countClearable();

        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName('#__csoverridechecker_actions'))
                ->whereNotIn($db->quoteName('action'), self::KEEP_ACTIONS, ParameterType::STRING)
        )->execute();

        ActionLogHelper::log(ActionLogHelper::ACTION_LOG_CLEARED, ['count' => $count]);

        return $count;
    }

    /**
     * @param array{search?: string, action_type?: string, session_id?: int|string, details?: string, since?: string, time_from?: string, time_to?: string} $filter
     */
    private static function buildBaseQuery(DatabaseInterface $db, array $filter)
    {
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'session_id', 'action', 'details', 'user_id', 'created_at']))
            ->from($db->quoteName('#__csoverridechecker_actions'));

        $search = trim((string) ($filter['search'] ?? ''));
        if ($search !== '') {
            $like = ListFilterHelper::likeContains($search);
            $query->where(
                '(' . $db->quoteName('action')  . ' LIKE :search1'
                . ' OR ' . $db->quoteName('details') . ' LIKE :search2)'
            );
            $query->bind(':search1', $like);
            $query->bind(':search2', $like);
        }

        $details = trim((string) ($filter['details'] ?? ''));
        if ($details !== '') {
            $detailsLike = ListFilterHelper::likeContains($details);
            $query->where($db->quoteName('details') . ' LIKE :details');
            $query->bind(':details', $detailsLike);
        }

        $since = ListFilterHelper::sinceUtc((string) ($filter['since'] ?? ''));
        if ($since !== null) {
            $query->where($db->quoteName('created_at') . ' >= :since');
            $query->bind(':since', $since);
        }

        $from = ListFilterHelper::fromUtc((string) ($filter['time_from'] ?? ''));
        if ($from !== null) {
            $query->where($db->quoteName('created_at') . ' >= :time_from');
            $query->bind(':time_from', $from);
        }

        $to = ListFilterHelper::toUtc((string) ($filter['time_to'] ?? ''));
        if ($to !== null) {
            $query->where($db->quoteName('created_at') . ' <= :time_to');
            $query->bind(':time_to', $to);
        }

        $actionType = trim((string) ($filter['action_type'] ?? ''));
        if ($actionType !== '') {
            $query->where($db->quoteName('action') . ' = :action_type');
            $query->bind(':action_type', $actionType);
        }

        $sessionFilter = (string) ($filter['session_id'] ?? '');
        if ($sessionFilter === 'none') {
            $query->where($db->quoteName('session_id') . ' IS NULL');
        } elseif ($sessionFilter !== '' && (int) $sessionFilter > 0) {
            $sid = (int) $sessionFilter;
            $query->where($db->quoteName('session_id') . ' = :sid');
            $query->bind(':sid', $sid, ParameterType::INTEGER);
        }

        return $query;
    }

    /**
     * @return list<\stdClass>
     */
    public static function listForSession(int $sessionId): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'session_id', 'action', 'details', 'user_id', 'created_at']))
            ->from($db->quoteName('#__csoverridechecker_actions'))
            ->where($db->quoteName('session_id') . ' = :sid')
            ->bind(':sid', $sessionId, ParameterType::INTEGER)
            ->order($db->quoteName('created_at') . ' ASC');

        return $db->setQuery($query)->loadObjectList() ?: [];
    }
}
