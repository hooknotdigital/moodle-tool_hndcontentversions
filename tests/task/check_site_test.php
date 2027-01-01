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

use tool_hndcontentversions\check_testcase;
use tool_hndcontentversions\held_lock_factory;
use tool_hndcontentversions\local\limits;
use tool_hndcontentversions\local\scan;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../check_testcase.php');
require_once(__DIR__ . '/../fixtures/held_lock_factory.php');

#[\PHPUnit\Framework\Attributes\CoversClass(check_site::class)]
/**
 * Tests of the chain of slices.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \tool_hndcontentversions\task\check_site
 */
final class check_site_test extends check_testcase {
    #[\Override]
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $CFG->lock_factory = '\\' . held_lock_factory::class;
        held_lock_factory::$held = [];
        held_lock_factory::$queued = [];
        $this->install('1.2');
    }

    /**
     * Take the waiting slice out of the queue and run it.
     *
     * @return string What it wrote to the log.
     */
    private function run_slice(): string {
        global $DB;

        $tasks = \core\task\manager::get_adhoc_tasks(check_site::class);
        $this->assertCount(1, $tasks);
        $task = reset($tasks);
        $DB->delete_records('task_adhoc', ['id' => $task->get_id()]);
        ob_start();
        $task->execute();
        return ob_get_clean();
    }

    /**
     * A small site needs one slice.
     */
    public function test_one_slice(): void {
        $file = $this->create_item('1.2');
        scan::start();
        $this->run_slice();

        $this->assertSame(scan::DONE, scan::get_newest()->status);
        $this->assertSame('current', $this->get_row($file)->state);
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(check_site::class));
    }

    /**
     * A slice that finds another one at work comes back later. It must not end the chain.
     */
    public function test_lock_is_held(): void {
        $clock = $this->mock_clock_with_frozen();
        $this->create_item('1.2');
        scan::start();
        held_lock_factory::$held = ['scan'];
        $this->run_slice();

        $this->assertSame(scan::WAITING, scan::get_newest()->status);
        $tasks = \core\task\manager::get_adhoc_tasks(check_site::class);
        $this->assertCount(1, $tasks);
        $this->assertEquals($clock->time() + limits::LOCKDELAY, reset($tasks)->get_next_run_time());

        held_lock_factory::$held = [];
        $this->run_slice();
        $this->assertSame(scan::DONE, scan::get_newest()->status);
    }

    /**
     * The next slice is queued only when the lock is free again.
     */
    public function test_lock_is_released_first(): void {
        for ($i = 0; $i <= limits::SLICEITEMS; $i++) {
            $this->generator->create_file([
                'contextid' => \context_system::instance()->id,
                'component' => 'contentbank',
                'filearea' => 'public',
                'itemid' => 1000 + $i,
            ], 'This is not a package.');
        }
        scan::start();
        held_lock_factory::$queued = [];
        $this->run_slice();

        $this->assertSame([0], held_lock_factory::$queued);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(check_site::class));
        $this->run_slice();
        $this->assertSame(scan::DONE, scan::get_newest()->status);
        $this->assertEquals(limits::SLICEITEMS + 1, scan::get_newest()->items);
    }

    /**
     * A slice of a check that was stopped ends the chain.
     */
    public function test_stopped(): void {
        scan::start();
        scan::stop();
        $this->run_slice();
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(check_site::class));
        $this->assertSame(scan::STOPPED, scan::get_newest()->status);
    }

    /**
     * The task has a name for the task log.
     */
    public function test_get_name(): void {
        $this->assertSame('Look for H5P content', (new check_site())->get_name());
    }
}
