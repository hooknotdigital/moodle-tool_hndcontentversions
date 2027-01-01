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

use core\clock;
use tool_hndcontentversions\task\check_site;

/**
 * Starts and stops checks of the site, and remembers how far they are.
 *
 * @package    tool_hndcontentversions
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scan {
    /** @var string The table with the checks. */
    public const TABLE = 'tool_hndcontentversions_scan';

    /** @var string The table with the files that a check found. */
    public const FILES = 'tool_hndcontentversions_file';

    /** @var string The check has not begun. */
    public const WAITING = 'waiting';

    /** @var string The check is under way. */
    public const RUNNING = 'running';

    /** @var string The check reached the end. */
    public const DONE = 'done';

    /** @var string Somebody stopped the check, or it was given up. */
    public const STOPPED = 'stopped';

    /**
     * The present time.
     *
     * @return int
     */
    public static function now(): int {
        return \core\di::get(clock::class)->time();
    }

    /**
     * Get the newest check.
     *
     * @param string|null $status Only a check in this state.
     * @return \stdClass|null
     */
    public static function get_newest(?string $status = null): ?\stdClass {
        global $DB;

        $found = $DB->get_records(self::TABLE, $status === null ? null : ['status' => $status], 'id DESC', '*', 0, 1);
        return $found ? reset($found) : null;
    }

    /**
     * Whether a check still has work to do.
     *
     * @param \stdClass $scan The check.
     * @return bool
     */
    public static function is_active(\stdClass $scan): bool {
        return in_array($scan->status, [self::WAITING, self::RUNNING], true);
    }

    /**
     * Whether a check began and then got no further.
     *
     * @param \stdClass $scan The check.
     * @return bool
     */
    public static function is_stalled(\stdClass $scan): bool {
        return $scan->status === self::RUNNING && self::now() - $scan->timeprogress > limits::STALLED;
    }

    /**
     * Start a check, unless one is under way. One that stopped by itself today is carried on.
     */
    public static function start(): void {
        global $DB;

        $lock = \core\lock\lock_config::get_lock_factory('tool_hndcontentversions')->get_lock('start', 5, MINSECS);
        if (!$lock) {
            // Somebody else is pressing the button at this moment.
            return;
        }
        try {
            $newest = self::get_newest();
            if ($newest && self::is_active($newest) && !self::is_stalled($newest)) {
                return;
            }
            if ($newest && self::is_active($newest) && self::now() - $newest->timeprogress < limits::TOOOLD) {
                // Go on where it ended. The first slice goes past an item that may have ended it.
                $DB->set_field(self::TABLE, 'timeprogress', self::now(), ['id' => $newest->id]);
                check_site::queue($newest->id);
                return;
            }
            self::stop();
            $id = $DB->insert_record(self::TABLE, [
                'status' => self::WAITING,
                'maxfileid' => (int) $DB->get_field_sql('SELECT MAX(id) FROM {files}'),
                'timecreated' => self::now(),
            ]);
            check_site::queue($id);
        } finally {
            $lock->release();
        }
    }

    /**
     * Stop every check that is under way. A running slice notices before its next item.
     */
    public static function stop(): void {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal([self::WAITING, self::RUNNING]);
        $DB->set_field_select(self::TABLE, 'status', self::STOPPED, "status $insql", $params);
    }

    /**
     * Whether the content types or Moodle changed since the states of a check were worked out.
     *
     * @param \stdClass $scan The check.
     * @param versions $versions What is installed now.
     * @return bool
     */
    public static function is_outdated(\stdClass $scan, versions $versions): bool {
        return $scan->fingerprint !== $versions->get_fingerprint();
    }

    /**
     * Work out all states again from the stored versions, and look for the fault again, without reading any package.
     *
     * Nested items are not counted here. An item that has just become old keeps nestedtried = 0, and the page says so.
     */
    public static function refresh(): void {
        global $DB;

        $scan = self::get_newest(self::DONE);
        if (!$scan) {
            return;
        }
        $versions = new versions();
        if ($scan->fingerprint !== null && self::is_outdated($scan, $versions)) {
            // Which nested items are older depends on what is installed, and only a check looks inside the items.
            $DB->set_field(self::FILES, 'nestedold', null);
        }
        $groups = $DB->get_records_sql(
            'SELECT MIN(id) AS id, machinename, major, minor, opened
               FROM {' . self::FILES . '}
              WHERE machinename IS NOT NULL
           GROUP BY machinename, major, minor, opened'
        );
        foreach ($groups as $group) {
            $fields = $versions->get_state($group->machinename, $group->major, $group->minor, $group->opened == 1);
            $DB->execute(
                'UPDATE {' . self::FILES . '}
                    SET state = :state, targetminor = :targetminor, newermajor = :newermajor, newerminor = :newerminor,
                        typeoff = :typeoff
                  WHERE machinename = :machinename AND major = :major AND minor = :minor AND opened = :opened',
                $fields + [
                    'machinename' => $group->machinename,
                    'major' => $group->major,
                    'minor' => $group->minor,
                    'opened' => $group->opened,
                ]
            );
        }
        $fault = fault::find();
        $DB->update_record(self::TABLE, [
            'id' => $scan->id,
            'fault' => $fault === null ? null : (int) $fault,
            'fingerprint' => $versions->get_fingerprint(),
        ]);
    }
}
