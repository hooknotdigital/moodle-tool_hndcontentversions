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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../check_testcase.php');

#[\PHPUnit\Framework\Attributes\CoversClass(report::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(names::class)]
/**
 * Tests of the list and its filters.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \tool_hndcontentversions\local\report
 * @covers \tool_hndcontentversions\local\names
 */
final class report_test extends check_testcase {
    /** @var array Filters that let everything through. */
    private const NOFILTERS = ['type' => 'all', 'state' => 'all', 'place' => 'all', 'name' => ''];

    /**
     * Make a list with something in every group.
     *
     * @return \stdClass The course.
     */
    private function create_list(): \stdClass {
        $this->install('1.2', '1.3');
        $this->generator->create_library(['name' => 'Hnd.Note', 'title' => 'Note', 'version' => '1.0']);
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Safety & health']);
        $source = $this->create_item('1.2', ['name' => 'Fire <b>exits</b>', 'courseid' => $course->id, 'place' => 'activity']);
        $this->create_item('1.3', ['name' => 'Ladders', 'courseid' => $course->id]);
        $this->create_item('1.1', ['name' => 'Lost']);
        $note = ['type' => 'Hnd.Note', 'version' => '1.0', 'name' => 'Welcome', 'courseid' => $course->id, 'place' => 'page'];
        $this->generator->create_item($note);
        $this->generator->create_linked_copy([
            'contextid' => \context_course::instance($course->id)->id,
            'component' => 'course',
            'filearea' => 'summary',
            'filename' => '100%_done.h5p',
        ], $source);
        $this->check_site();
        return $course;
    }

    /**
     * Every number is the length of the list behind it.
     */
    public function test_numbers_equal_the_list(): void {
        $this->create_list();
        $totals = report::get_totals();
        $this->assertSame(['old' => 1, 'attention' => 1, 'current' => 2, 'linked' => 1], $totals);
        foreach ($totals as $group => $total) {
            $report = new report(['state' => $group] + self::NOFILTERS);
            $this->assertSame($total, $report->count());
            $this->assertCount($total, $report->get_rows(0, 50));
        }

        $types = report::get_types();
        $this->assertSame(['Hnd.Box', 'Hnd.Note'], array_keys($types));
        foreach ($types as $type) {
            $filters = ['type' => $type->machinename] + self::NOFILTERS;
            $this->assertEquals($type->items, (new report($filters))->count());
            $this->assertEquals($type->olditems, (new report(['state' => 'old'] + $filters))->count());
        }
    }

    /**
     * Filters work together, and signs with a meaning in SQL are only signs.
     */
    public function test_filters(): void {
        $this->create_list();
        $count = static fn(array $filters) => (new report($filters + self::NOFILTERS))->count();

        $this->assertSame(5, $count([]));
        $this->assertSame(2, $count(['place' => 'contentbank']));
        $this->assertSame(1, $count(['place' => 'activity']));
        $this->assertSame(2, $count(['place' => 'text']));
        $this->assertSame(1, $count(['place' => 'text', 'type' => 'Hnd.Note']));
        // The names are those that the page shows. The files of the activity and of the content bank are called made.h5p too.
        $this->assertSame(1, $count(['name' => 'MADE']));
        $this->assertSame(1, $count(['name' => 'fire']));
        $this->assertSame(1, $count(['name' => 'Ladder']));
        $this->assertSame(1, $count(['name' => '%']));
        $this->assertSame(1, $count(['name' => '_']));
        $this->assertSame(0, $count(['name' => "'"]));
    }

    /**
     * The list is in the order of the names that the page shows, whatever the files are called.
     */
    public function test_order_of_names(): void {
        $this->install('1.2');
        $course = $this->getDataGenerator()->create_course();
        foreach (['Cranes' => 'a.h5p', 'alarms' => 'd.h5p', 'Boots' => 'b.h5p', 'Doors' => 'c.h5p'] as $name => $filename) {
            $place = in_array($name, ['Cranes', 'alarms']) ? 'activity' : 'contentbank';
            $file = $this->create_item('1.2', ['name' => $name, 'courseid' => $course->id, 'place' => $place]);
            $file->rename('/', $filename);
        }
        $this->check_site();

        $rows = (new report(self::NOFILTERS))->get_rows(0, 50);
        $names = new names($rows, false);
        $this->assertSame(['alarms', 'Boots', 'Cranes', 'Doors'], array_values(array_map($names->get_item(...), $rows)));
    }

    /**
     * A linked copy counts by its own version if its source is a file that the list leaves out.
     */
    public function test_linked_copy_of_a_private_file(): void {
        $this->install('1.2', '1.3');
        $private = $this->generator->create_file(
            ['contextid' => \context_user::instance(get_admin()->id)->id, 'component' => 'user', 'filearea' => 'private'],
            $this->generator->make_package('Hnd.Box', '1.2')
        );
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->getDataGenerator()->create_course()->id]);
        $copy = $this->generator->create_linked_copy([
            'contextid' => \context_module::instance($page->cmid)->id,
            'component' => 'mod_page',
            'filearea' => 'content',
        ], $private);
        $this->check_site();

        $this->assertEquals([1, 'old'], [$this->get_row($copy)->linked, $this->get_row($copy)->state]);
        $this->assertSame(['old' => 1, 'attention' => 0, 'current' => 0, 'linked' => 0], report::get_totals());
        $this->assertEquals(1, report::get_types()['Hnd.Box']->olditems);
        $this->assertSame(1, (new report(['state' => 'old'] + self::NOFILTERS))->count());
        $this->assertSame(0, (new report(['state' => 'linked'] + self::NOFILTERS))->count());
    }

    /**
     * A row that goes while a download is under way is left out, and all others come.
     */
    public function test_row_that_goes_during_a_download(): void {
        global $DB;

        $this->install('1.2');
        $row = $this->create_item('1.2');
        $this->check_site();
        $row = $this->get_row($row);
        for ($i = 1; $i <= limits::DOWNLOAD + 2; $i++) {
            $row->pathnamehash = sha1("Item $i");
            $lastid = $DB->insert_record(scan::FILES, $row);
        }
        $rows = (new report(self::NOFILTERS))->get_all_rows();
        $this->assertNotEquals($lastid, $rows->current()->file->id);

        // The first part is read by now, the second one is not.
        $DB->delete_records(scan::FILES, ['id' => $lastid]);
        $ids = array_map(static fn($item) => (int) $item->file->id, iterator_to_array($rows, false));
        $this->assertCount(limits::DOWNLOAD + 2, $ids);
        $this->assertNotContains((int) $lastid, $ids);
    }

    /**
     * The list comes in parts without gaps or repeats.
     */
    public function test_get_rows_in_parts(): void {
        $this->create_list();
        $report = new report(self::NOFILTERS);
        $all = array_keys($report->get_rows(0, 50));
        $this->assertSame($all, [...array_keys($report->get_rows(0, 3)), ...array_keys($report->get_rows(3, 3))]);
        $ids = array_map(static fn($item) => (int) $item->file->id, iterator_to_array($report->get_all_rows(), false));
        $this->assertEquals($all, $ids);
    }

    /**
     * Items and places have names that people know, and an address.
     */
    public function test_names(): void {
        $course = $this->create_list();
        $rows = (new report(self::NOFILTERS))->get_rows(0, 50);
        $names = new names($rows, false);
        $found = [];
        foreach ($rows as $row) {
            $url = $names->get_url($row);
            $found["$row->component/$row->filearea/$row->state"] = [
                $names->get_item($row),
                $names->get_course($row),
                $names->get_place($row),
                $url ? $url->get_path(false) : null,
            ];
        }
        $path = static fn($page) => (new \core\url($page))->get_path(false);
        $site = get_site()->fullname;

        $this->assertSame([
            'Fire exits',
            'Safety & health',
            'H5P activity',
            $path('/mod/h5pactivity/view.php'),
        ], $found['mod_h5pactivity/package/old']);
        $this->assertSame([
            'Ladders',
            'Safety & health',
            'Content bank',
            $path('/contentbank/view.php'),
        ], $found['contentbank/public/current']);
        $this->assertSame(
            ['Lost', $site, 'Content bank', $path('/contentbank/view.php')],
            $found['contentbank/public/missing']
        );
        $this->assertSame([
            'made.h5p',
            'Safety & health',
            'Page: Welcome',
            $path('/mod/page/view.php'),
        ], $found['mod_page/content/current']);
        $this->assertSame([
            '100%_done.h5p',
            'Safety & health',
            'Course description',
            $path('/course/view.php'),
        ], $found['course/summary/old']);

        // The same names are safe to put into a page.
        $linked = current(array_filter($rows, static fn($row) => $row->linked));
        $this->assertSame('Safety &amp; health', (new names($rows))->get_course($linked));
        $this->assertSame('Fire exits', $names->get_source($linked));
        $this->assertEquals($course->id, $linked->courseid);
    }

    /**
     * A place that is gone since the check has a name too.
     */
    public function test_names_after_a_deletion(): void {
        $course = $this->create_list();
        delete_course($course, false);
        $rows = (new report(['place' => 'text'] + self::NOFILTERS))->get_rows(0, 50);
        $names = new names($rows);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame('A place that no longer exists', $names->get_course($row));
            $this->assertNull($names->get_url($row));
        }
    }

    /**
     * Sections and descriptions are named after what they belong to.
     */
    public function test_names_of_sections_and_descriptions(): void {
        global $DB;

        $this->install('1.2');
        $course = $this->getDataGenerator()->create_course(['numsections' => 2], ['createsections' => true]);
        $sections = $DB->get_records_menu('course_sections', ['course' => $course->id], 'section', 'section, id');
        $DB->set_field('course_sections', 'name', 'Tools', ['id' => $sections[1]]);
        $label = $this->getDataGenerator()->create_module('label', ['course' => $course->id, 'name' => 'Note']);
        $package = $this->generator->make_package('Hnd.Box', '1.2');
        $contextid = \context_course::instance($course->id)->id;
        $area = ['contextid' => $contextid, 'component' => 'course', 'filearea' => 'section'];
        $files = [
            $this->generator->create_file(['itemid' => $sections[1]] + $area, $package),
            $this->generator->create_file(['itemid' => $sections[2]] + $area, $package),
            $this->generator->create_file([
                'contextid' => \context_module::instance($label->cmid)->id,
                'component' => 'mod_label',
                'filearea' => 'intro',
            ], $package),
        ];
        $this->check_site();

        $rows = array_map(fn($file) => $this->get_row($file), $files);
        $names = new names($rows);
        $this->assertSame('Section: Tools', $names->get_place($rows[0]));
        $this->assertSame('Section: 2', $names->get_place($rows[1]));
        $labelname = $DB->get_field('label', 'name', ['id' => $label->id]);
        $this->assertSame("Description: $labelname", $names->get_place($rows[2]));
        // A label has no page of its own.
        $url = $names->get_url($rows[2]);
        $this->assertStringContainsString('/course/view.php', $url->out(false));
        $this->assertStringEndsWith("#module-$label->cmid", $url->out(false));
    }
}
