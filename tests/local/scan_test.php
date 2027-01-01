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

use tool_hndcontentversions\check_testcase;
use tool_hndcontentversions\task\check_site;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../check_testcase.php');

#[\PHPUnit\Framework\Attributes\CoversClass(scan::class)]
/**
 * Tests of starting, stopping and bringing up to date.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \tool_hndcontentversions\local\scan
 */
final class scan_test extends check_testcase {
    /**
     * How many slices are waiting.
     *
     * @return int
     */
    private function count_tasks(): int {
        return count(\core\task\manager::get_adhoc_tasks(check_site::class));
    }

    /**
     * Pressing the button twice makes one check.
     */
    public function test_start_twice(): void {
        global $DB;

        scan::start();
        scan::start();
        $this->assertSame(1, $DB->count_records(scan::TABLE));
        $this->assertSame(1, $this->count_tasks());
        $this->assertSame(scan::WAITING, scan::get_newest()->status);
    }

    /**
     * A new check can start after one that was stopped.
     */
    public function test_start_after_stop(): void {
        scan::start();
        $first = scan::get_newest()->id;
        scan::stop();
        $this->assertSame(scan::STOPPED, scan::get_newest()->status);

        scan::start();
        $this->assertGreaterThan($first, scan::get_newest()->id);
        $this->assertSame(scan::WAITING, scan::get_newest()->status);
    }

    /**
     * A check that stopped by itself is carried on the same day, and begun again later.
     */
    public function test_start_after_a_standstill(): void {
        global $DB;

        $clock = $this->mock_clock_with_frozen();
        scan::start();
        $first = scan::get_newest();
        $DB->update_record(scan::TABLE, [
            'id' => $first->id,
            'status' => scan::RUNNING,
            'timeprogress' => $clock->time(),
        ]);

        $clock->bump(limits::STALLED);
        $this->assertFalse(scan::is_stalled(scan::get_newest()));
        scan::start();
        $this->assertSame(1, $this->count_tasks());

        $clock->bump(1);
        $this->assertTrue(scan::is_stalled(scan::get_newest()));
        scan::start();
        $this->assertEquals($first->id, scan::get_newest()->id);
        $this->assertFalse(scan::is_stalled(scan::get_newest()));
        $this->assertSame(2, $this->count_tasks());

        $clock->bump(limits::TOOOLD);
        scan::start();
        $this->assertGreaterThan($first->id, scan::get_newest()->id);
        $this->assertSame(scan::STOPPED, $DB->get_field(scan::TABLE, 'status', ['id' => $first->id]));
    }

    /**
     * Nothing happens while somebody else starts a check.
     */
    public function test_start_at_the_same_moment(): void {
        global $CFG, $DB;

        require_once(__DIR__ . '/../fixtures/held_lock_factory.php');
        $CFG->lock_factory = '\\' . \tool_hndcontentversions\held_lock_factory::class;
        \tool_hndcontentversions\held_lock_factory::$held = ['start'];
        scan::start();
        $this->assertSame(0, $DB->count_records(scan::TABLE));

        \tool_hndcontentversions\held_lock_factory::$held = [];
        scan::start();
        $this->assertSame(1, $DB->count_records(scan::TABLE));
    }

    /**
     * After a content type is installed, the states are worked out again without reading a file.
     */
    public function test_refresh(): void {
        global $DB;

        $this->install('1.2');
        $file = $this->create_item('1.2');
        $opened = $this->create_item('1.2', ['name' => 'Opened', 'opened' => 1]);
        $bad = $this->generator->create_file([
            'contextid' => \context_system::instance()->id,
            'component' => 'contentbank',
            'filearea' => 'public',
            'itemid' => 77,
        ], 'This is not a package.');
        $this->check_site();
        $this->assertSame(['old' => 0, 'attention' => 1, 'current' => 2, 'linked' => 0], report::get_totals());
        $this->assertFalse(scan::is_outdated(scan::get_newest(), new versions()));

        $this->install('1.3');
        $this->assertTrue(scan::is_outdated(scan::get_newest(), new versions()));
        // If a file were read now, its row would change.
        $DB->set_field('files', 'contenthash', sha1('lost'), ['id' => $file->get_id()]);
        scan::refresh();

        $this->assertFalse(scan::is_outdated(scan::get_newest(), new versions()));
        $this->assertSame(['old' => 2, 'attention' => 1, 'current' => 0, 'linked' => 0], report::get_totals());
        $this->assertEquals(3, $this->get_row($file)->targetminor);
        $this->assertSame($file->get_contenthash(), $this->get_row($file)->contenthash);
        $this->assertSame('unreadable', $this->get_row($bad)->state);

        // With the newest version off, Moodle still shows an opened item but can open no other.
        $DB->set_field('h5p_libraries', 'enabled', 0, ['machinename' => 'Hnd.Box', 'minorversion' => 3]);
        scan::refresh();
        $this->assertSame('off', $this->get_row($file)->state);
        $this->assertSame('blocked', $this->get_row($opened)->state);
        $this->assertEquals(1, $this->get_row($opened)->typeoff);
    }

    /**
     * An update of the list counts no nested items. It must not pass off old numbers as new ones, or say that it tried.
     */
    public function test_refresh_and_nested_items(): void {
        $this->generator->create_library(['name' => 'Hnd.Box', 'version' => '1.2', 'semantics' => self::SEMANTICS]);
        $text = '[{"name":"text","type":"text"}]';
        $this->generator->create_library(['name' => 'Hnd.Note', 'version' => '1.1', 'semantics' => $text]);
        $file = $this->create_item('1.2');
        $json = self::make_nested_data('Hnd.Note 1.1', 'Hnd.Note 1.0');
        $this->generator->create_working_copy($file, 'Hnd.Box', '1.2', $json);
        $this->check_site();
        $numbers = function () use ($file): array {
            $row = $this->get_row($file);
            $whole = static fn($number) => $number === null ? null : (int) $number;
            return [$row->state, $whole($row->nestedtried), $whole($row->hiddenparts), $whole($row->nestedold)];
        };
        $this->assertSame(['current', 0, null, null], $numbers());

        $this->install('1.3');
        scan::refresh();
        $this->assertSame(['old', 0, null, null], $numbers());
        $this->check_site();
        $this->assertSame(['old', 1, 1, 0], $numbers());

        // A new version of the nested type makes the nested item older. What is hidden stays the same.
        $this->generator->create_library(['name' => 'Hnd.Note', 'version' => '1.2', 'semantics' => $text]);
        scan::refresh();
        $this->assertSame(['old', 1, 1, null], $numbers());
        $this->check_site();
        $this->assertSame(['old', 1, 1, 1], $numbers());

        // Without a change of the content types the number is still right.
        scan::refresh();
        $this->assertSame(['old', 1, 1, 1], $numbers());
    }

    /**
     * The warning about Moodle's fault is brought up to date too.
     */
    public function test_refresh_looks_for_the_fault(): void {
        global $DB;

        $library = $this->generator->create_library(['name' => 'Hnd.Box', 'version' => '1.2']);
        $this->check_site();
        $this->assertNull(scan::get_newest()->fault);

        // A script that Moodle finds in every version, because it has both names.
        $this->store_script($library, '/Hnd.Box-1.2/');
        $this->store_script($library, '/Hnd.Box-1.2/', 'upgrade.js');
        $DB->set_field(scan::TABLE, 'fault', 1);
        scan::refresh();
        $this->assertSame('0', (string) scan::get_newest()->fault);

        $DB->delete_records('files', ['component' => 'core_h5p']);
        scan::refresh();
        $this->assertNull(scan::get_newest()->fault);
    }

    /**
     * Without a finished check there is nothing to bring up to date.
     */
    public function test_refresh_without_a_list(): void {
        scan::refresh();
        $this->assertNull(scan::get_newest());
    }
}
