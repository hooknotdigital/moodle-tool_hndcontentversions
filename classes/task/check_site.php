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

namespace tool_hndcontentversions\task;

use tool_hndcontentversions\local\checker;
use tool_hndcontentversions\local\limits;

/**
 * Does one slice of a check and queues the next one.
 *
 * @package    tool_hndcontentversions
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_site extends \core\task\adhoc_task {
    /**
     * Queue a slice.
     *
     * @param int $scanid Which check.
     * @param int $delay How many seconds to wait.
     */
    public static function queue(int $scanid, int $delay = 0): void {
        $task = new self();
        $task->set_custom_data(['scanid' => $scanid]);
        if ($delay) {
            $task->set_next_run_time(\core\di::get(\core\clock::class)->time() + $delay);
        }
        // Do not ask Moodle to look for the same task. The slice that is running would count, and the chain would end.
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name() {
        return get_string('task_checksite', 'tool_hndcontentversions');
    }

    #[\Override]
    public function execute() {
        $scanid = (int) $this->get_custom_data()->scanid;
        $factory = \core\lock\lock_config::get_lock_factory('tool_hndcontentversions');
        $lock = $factory->get_lock('scan', 0, HOURSECS);
        if (!$lock) {
            // The other slice may belong to a check that was stopped, so this one must come back by itself.
            mtrace('Another slice is running. This one waits.');
            self::queue($scanid, limits::LOCKDELAY);
            return;
        }
        try {
            $hasmore = (new checker($scanid))->run();
        } finally {
            $lock->release();
        }
        // The lock is free by now, so another cron process can begin the next slice at once.
        if ($hasmore) {
            self::queue($scanid);
        }
    }
}
