<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace tool_hndcontentversions\local;

/**
 * Reads the list that the check made.
 *
 * @package    tool_hndcontentversions
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report {
    /** @var string Items with a newer version. */
    public const OLD = 'old';

    /** @var string Items that need a person. */
    public const ATTENTION = 'attention';

    /** @var string Items with nothing newer. */
    public const CURRENT = 'current';

    /** @var string Linked copies of other items in the list. */
    public const LINKED = 'linked';

    /** @var string[] The groups of states. Every item is in exactly one. */
    public const GROUPS = [self::OLD, self::ATTENTION, self::CURRENT, self::LINKED];

    /** @var string The value of a filter that lets everything through. */
    public const ALL = 'all';

    /** @var string The rows of the list, f, each with the item s that it is linked to, if that is in the list too. */
    private const ROWS = '{' . scan::FILES . '} f LEFT JOIN {' . scan::FILES . '} s ON s.pathnamehash = f.sourcehash';

    /**
     * Set the filters.
     *
     * @param array $filters The filters: type, state, place and name.
     */
    public function __construct(
        /** @var array The filters: type, state, place and name. */
        private readonly array $filters,
    ) {
    }

    /**
     * The condition for a group of states.
     *
     * @param string $group One of GROUPS.
     * @return array SQL and parameters.
     */
    private static function get_group_sql(string $group): array {
        global $DB;

        // A linked copy moves on with its source, so it is no work of its own. If the source is not listed, the copy stands for it.
        if ($group === self::LINKED) {
            return ['s.id IS NOT NULL', []];
        }
        $states = match ($group) {
            self::OLD => [versions::OLD],
            self::ATTENTION => versions::ATTENTION,
            self::CURRENT => [versions::CURRENT],
        };
        [$insql, $params] = $DB->get_in_or_equal($states, SQL_PARAMS_NAMED, $group);
        return ["s.id IS NULL AND f.state $insql", $params];
    }

    /**
     * Count the items in each group.
     *
     * @return array Group => number.
     */
    public static function get_totals(): array {
        global $DB;

        $totals = array_fill_keys(self::GROUPS, 0);
        $states = $DB->get_records_sql(
            'SELECT MIN(f.id) AS id, f.state, COUNT(f.id) AS items, COUNT(s.id) AS linkeditems
               FROM ' . self::ROWS . '
           GROUP BY f.state'
        );
        foreach ($states as $state) {
            $group = match ($state->state) {
                versions::OLD => self::OLD,
                versions::CURRENT => self::CURRENT,
                default => self::ATTENTION,
            };
            $totals[$group] += $state->items - $state->linkeditems;
            $totals[self::LINKED] += $state->linkeditems;
        }
        return $totals;
    }

    /**
     * Count the items of each content type, the type with the most old items first.
     *
     * @return \stdClass[] Objects with machinename, items and olditems.
     */
    public static function get_types(): array {
        global $DB;

        return $DB->get_records_sql(
            'SELECT f.machinename, COUNT(f.id) AS items,
                    SUM(CASE WHEN s.id IS NULL AND f.state = :old THEN 1 ELSE 0 END) AS olditems
               FROM ' . self::ROWS . '
              WHERE f.machinename IS NOT NULL
           GROUP BY f.machinename
           ORDER BY olditems DESC, items DESC, f.machinename',
            ['old' => versions::OLD]
        );
    }

    /**
     * Join the names that people see: that of the activity or of the entry in the content bank.
     *
     * @return array SQL of the joins, SQL of the name that the page shows for an item, and parameters.
     */
    private static function get_names_sql(): array {
        global $DB;

        $joins = ' LEFT JOIN {contentbank_content} content ON f.place = :contentbank AND content.id = f.itemid';
        $params = ['contentbank' => places::CONTENTBANK];
        if (!$DB->get_manager()->table_exists('h5pactivity')) {
            return [$joins, 'COALESCE(content.name, f.filename)', $params];
        }
        $joins .= ' LEFT JOIN {context} ctx ON f.place = :activity AND ctx.id = f.contextid AND ctx.contextlevel = :level
                    LEFT JOIN {course_modules} cm ON cm.id = ctx.instanceid
                    LEFT JOIN {h5pactivity} activity ON activity.id = cm.instance';
        $params += ['activity' => places::ACTIVITY, 'level' => CONTEXT_MODULE];
        return [$joins, 'COALESCE(content.name, activity.name, f.filename)', $params];
    }

    /**
     * Everything after SELECT that all filters make together.
     *
     * @param bool $issorted Whether the rows must come in the order of the list.
     * @return array SQL and parameters.
     */
    private function get_sql(bool $issorted): array {
        global $DB;

        [$joins, $name, $params] = self::get_names_sql();
        $where = ['1 = 1'];
        if ($this->filters['state'] !== self::ALL) {
            [$where[], $groupparams] = self::get_group_sql($this->filters['state']);
            $params += $groupparams;
        }
        if ($this->filters['type'] !== self::ALL) {
            $where[] = 'f.machinename = :machinename';
            $params['machinename'] = $this->filters['type'];
        }
        if ($this->filters['place'] !== self::ALL) {
            $where[] = 'f.place = :place';
            $params['place'] = $this->filters['place'];
        }
        if ($this->filters['name'] !== '') {
            $where[] = $DB->sql_like($name, ':name', false, false);
            $params['name'] = '%' . $DB->sql_like_escape($this->filters['name']) . '%';
        }
        $sql = ' FROM ' . self::ROWS . $joins . ' WHERE ' . implode(' AND ', $where);
        return [$issorted ? "$sql ORDER BY f.machinename, LOWER($name), f.id" : $sql, $params];
    }

    /**
     * Whether these are the filters of the first visit, so that nobody has chosen anything yet.
     *
     * @return bool
     */
    public function is_first_view(): bool {
        return $this->filters['state'] === self::OLD && $this->filters['type'] === self::ALL
            && $this->filters['place'] === self::ALL && $this->filters['name'] === '';
    }

    /**
     * Count the items that the filters let through.
     *
     * @return int
     */
    public function count(): int {
        global $DB;

        [$sql, $params] = $this->get_sql(false);
        return $DB->count_records_sql("SELECT COUNT(f.id) $sql", $params);
    }

    /**
     * Get a part of the list.
     *
     * @param int $from How many items to leave out.
     * @param int $limit How many items to return.
     * @return \stdClass[]
     */
    public function get_rows(int $from, int $limit): array {
        global $DB;

        [$sql, $params] = $this->get_sql(true);
        return $DB->get_records_sql("SELECT f.* $sql", $params, $from, $limit);
    }

    /**
     * Get the whole list for a download, a part at a time.
     *
     * @return \Generator Rows with the names of their places.
     */
    public function get_all_rows(): \Generator {
        global $DB;

        // The list is sorted once, and not again for each part.
        [$sql, $params] = $this->get_sql(true);
        foreach (array_chunk($DB->get_fieldset_sql("SELECT f.id $sql", $params), limits::DOWNLOAD) as $ids) {
            $found = $DB->get_records_list(scan::FILES, 'id', $ids);
            // A check that is under way may have taken a row out since.
            $rows = array_intersect_key(array_replace(array_flip($ids), $found), $found);
            $names = new names($rows, false);
            foreach ($rows as $row) {
                yield (object) ['file' => $row, 'names' => $names];
            }
        }
    }
}
