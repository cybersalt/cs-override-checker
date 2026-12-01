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
     * Rows Delete and Clear all never remove:
     *  - disclaimer_acknowledged holds state, not history: DisclaimerHelper
     *    reads "don't show again" from it;
     *  - log_rows_deleted / log_cleared are the record that history was
     *    removed, so removing them would hide the removal.
     * Automated-scan rows from the last hour are kept too (KEEP_SCAN_SECONDS):
     * DisplayController's hourly scan cap counts them.
     *
     * @var list<string>
     */
    public const KEEP_ACTIONS = [
        ActionLogHelper::ACTION_DISCLAIMER_ACKNOWLEDGED,
        ActionLogHelper::ACTION_LOG_ROWS_DELETED,
        ActionLogHelper::ACTION_LOG_CLEARED,
    ];

    public const KEEP_SCAN_SECONDS = 3600;

    /** Most ids one deletion record lists; the count is always exact. */
    private const RECORD_MAX_IDS = 500;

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
     * Delete the given rows. The record of the deletion (who, how many,
     * which ids, which actions) is written first, in the same transaction:
     * if it can't be written, nothing is deleted. Rows that must stay
     * (KEEP_ACTIONS, recent scans) are skipped.
     *
     * @param list<int> $ids
     */
    public static function deleteRows(array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($i) => $i > 0)));
        if ($ids === []) {
            return 0;
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'action']))
            ->from($db->quoteName('#__csoverridechecker_actions'))
            ->whereIn($db->quoteName('id'), $ids);
        self::whereDeletable($db, $query);

        $rows = $db->setQuery($query)->loadObjectList() ?: [];
        if ($rows === []) {
            return 0;
        }

        $deleteIds = array_map(static fn ($r) => (int) $r->id, $rows);
        $byAction  = [];
        foreach ($rows as $r) {
            $byAction[(string) $r->action] = ($byAction[(string) $r->action] ?? 0) + 1;
        }

        $db->transactionStart();

        try {
            ActionLogHelper::logOrFail(ActionLogHelper::ACTION_LOG_ROWS_DELETED, [
                'count'         => \count($deleteIds),
                'by_action'     => $byAction,
                'ids'           => \array_slice($deleteIds, 0, self::RECORD_MAX_IDS),
                'ids_truncated' => \count($deleteIds) > self::RECORD_MAX_IDS,
            ]);

            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->quoteName('#__csoverridechecker_actions'))
                    ->whereIn($db->quoteName('id'), $deleteIds)
            )->execute();

            $db->transactionCommit();
        } catch (\Throwable $e) {
            $db->transactionRollback();
            throw $e;
        }

        return \count($deleteIds);
    }

    /**
     * How many rows Clear all would delete.
     */
    public static function countClearable(): int
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__csoverridechecker_actions'));
        self::whereDeletable($db, $query);

        return (int) $db->setQuery($query)->loadResult();
    }

    /**
     * Empty the log except the rows that must stay. Like deleteRows(), the
     * record (who, how many, of which actions) goes in first, in the same
     * transaction.
     */
    public static function clearAll(): int
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $count = $db->getQuery(true)
            ->select([$db->quoteName('action'), 'COUNT(*) AS ' . $db->quoteName('n')])
            ->from($db->quoteName('#__csoverridechecker_actions'))
            ->group($db->quoteName('action'));
        self::whereDeletable($db, $count);

        $byAction = [];
        foreach ($db->setQuery($count)->loadObjectList() ?: [] as $r) {
            $byAction[(string) $r->action] = (int) $r->n;
        }

        $total = array_sum($byAction);
        if ($total === 0) {
            return 0;
        }

        $db->transactionStart();

        try {
            ActionLogHelper::logOrFail(ActionLogHelper::ACTION_LOG_CLEARED, ['count' => $total, 'by_action' => $byAction]);

            $delete = $db->getQuery(true)->delete($db->quoteName('#__csoverridechecker_actions'));
            self::whereDeletable($db, $delete);
            $db->setQuery($delete)->execute();

            $db->transactionCommit();
        } catch (\Throwable $e) {
            $db->transactionRollback();
            throw $e;
        }

        return $total;
    }

    /**
     * Limit a query to rows Delete and Clear all may remove: not one of
     * KEEP_ACTIONS, and not an automated-scan row from the last hour.
     */
    private static function whereDeletable(DatabaseInterface $db, $query): void
    {
        $scanCutoff = Factory::getDate('now')->sub(new \DateInterval('PT' . self::KEEP_SCAN_SECONDS . 'S'))->toSql();
        $scanAction = ActionLogHelper::ACTION_AUTO_SCAN_RUN;

        $query->whereNotIn($db->quoteName('action'), self::KEEP_ACTIONS, ParameterType::STRING)
            ->where('NOT (' . $db->quoteName('action') . ' = :keep_scan_action AND ' . $db->quoteName('created_at') . ' >= :keep_scan_cutoff)')
            ->bind(':keep_scan_action', $scanAction)
            ->bind(':keep_scan_cutoff', $scanCutoff);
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
