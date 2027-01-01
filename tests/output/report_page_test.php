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

namespace tool_hndcontentversions\output;

use core\output\renderer_base;
use tool_hndcontentversions\check_testcase;
use tool_hndcontentversions\local\limits;
use tool_hndcontentversions\local\report;
use tool_hndcontentversions\local\scan;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../check_testcase.php');

#[\PHPUnit\Framework\Attributes\CoversClass(report_page::class)]
/**
 * Tests of what the page says.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \tool_hndcontentversions\output\report_page
 */
final class report_page_test extends check_testcase {
    /** @var array Filters that let everything through. */
    private const NOFILTERS = ['type' => 'all', 'state' => 'all', 'place' => 'all', 'name' => ''];

    /** @var renderer_base What draws the page. */
    private renderer_base $output;

    #[\Override]
    protected function setUp(): void {
        global $PAGE;

        parent::setUp();
        $this->setAdminUser();
        $PAGE->set_url(report_page::get_page_url());
        $PAGE->set_context(\context_system::instance());
        $this->output = $PAGE->get_renderer('core');
    }

    /**
     * What the page gives to its template.
     *
     * @param array $filters Filters that differ from none.
     * @param int $page Which page of the list, from 0.
     * @return array
     */
    private function get_page(array $filters = [], int $page = 0): array {
        return (new report_page($filters + self::NOFILTERS, $page))->export_for_template($this->output);
    }

    /**
     * The page as HTML.
     *
     * @return string
     */
    private function get_html(): string {
        return $this->output->render_from_template('tool_hndcontentversions/report', $this->get_page());
    }

    /**
     * Who may see the page.
     */
    public function test_permission(): void {
        $this->assertSame(
            ['manager'],
            array_values(array_map(
                static fn($role) => $role->shortname,
                get_roles_with_capability('tool/hndcontentversions:view', CAP_ALLOW, \context_system::instance())
            ))
        );
    }

    /**
     * Before the first check there is an explanation and a button.
     */
    public function test_first_visit(): void {
        $page = $this->get_page();
        $this->assertTrue($page['progress']['intro']);
        $this->assertSame('Check this site', $page['progress']['start']);
        $this->assertNull($page['list']);

        $html = $this->get_html();
        $this->assertStringContainsString('It changes nothing.', $html);
        $this->assertStringNotContainsString('<table', $html);
    }

    /**
     * The page follows a check from the button to the end.
     */
    public function test_progress(): void {
        global $DB;

        $clock = $this->mock_clock_with_frozen();
        scan::start();
        $progress = $this->get_page()['progress'];
        $this->assertStringContainsString('begins in a minute', $progress['lines'][0]);
        $this->assertNull($progress['start']);
        $this->assertTrue($progress['canstop']);

        $clock->bump(limits::WAITTOOLONG + 1);
        $this->assertStringContainsString('cron', $this->get_page()['progress']['lines'][0]);

        $DB->update_record(scan::TABLE, [
            'id' => scan::get_newest()->id,
            'status' => scan::RUNNING,
            'lastfileid' => 1000,
            'maxfileid' => 5000,
            'timeprogress' => $clock->time(),
        ]);
        $this->assertStringContainsString('about 20%', $this->get_page()['progress']['lines'][0]);

        $clock->bump(limits::STALLED + 1);
        $progress = $this->get_page()['progress'];
        $this->assertSame(['The check has stopped. Start it again.'], $progress['lines']);
        $this->assertSame('Check this site', $progress['start']);
        $this->assertFalse($progress['canstop']);

        scan::stop();
        $this->assertSame(['The check was stopped.'], $this->get_page()['progress']['lines']);
    }

    /**
     * A site without H5P content gets a sentence and no empty table.
     */
    public function test_no_content(): void {
        $this->check_site();
        $html = $this->get_html();
        $this->assertStringContainsString('No H5P content was found in the content bank', $html);
        $this->assertStringNotContainsString('<table', $html);
    }

    /**
     * The list says what is known about an item.
     */
    public function test_row(): void {
        $this->install('1.2', '1.4');
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Safety basics']);
        $this->create_item('1.2', [
            'name' => 'Fire <script>exits',
            'courseid' => $course->id,
            'place' => 'activity',
            'opened' => 1,
            'unfinished' => 3,
        ]);
        $this->check_site();

        $row = $this->get_page()['list']['rows'][0];
        $this->assertSame('Safety basics, H5P activity', $row['where']);
        $this->assertSame('Box', $row['type']);
        $this->assertSame('1.2. Version 1.4 is installed.', $row['version']);
        $this->assertSame(['Moodle has saved progress of 3 people. Some may only have opened the item.'], $row['notes']);
        $this->assertStringNotContainsString('<script>exits', $this->get_html());
        $this->assertStringContainsString('1 old item', $this->get_html());
    }

    /**
     * Each state has its own words.
     */
    public function test_words_of_states(): void {
        global $DB;

        $this->install('1.2', '1.4', '2.0');
        $find = fn() => $this->get_page()['list']['rows'][0];

        $file = $this->create_item('1.4', ['opened' => 1]);
        $this->check_site();
        $this->assertStringContainsString('Version 2.0 is installed.', $find()['version']);

        $DB->set_field('h5p_libraries', 'enabled', 0, ['minorversion' => 2]);
        scan::refresh();
        $this->assertStringContainsString('switched off', $find()['notes'][0]);

        $DB->set_field('h5p_libraries', 'enabled', 0, ['minorversion' => 4]);
        scan::refresh();
        $this->assertSame('1.4. This version is switched off, so Moodle does not show the item.', $find()['version']);

        $DB->delete_records('h5p');
        $DB->delete_records('h5p_libraries', ['minorversion' => 4]);
        scan::refresh();
        $this->assertSame('Moodle last showed it with version 1.4. That version is no longer installed. '
            . 'Check the site again to see what the item needs now.', $find()['version']);

        // Version 1.2 is still off, so Moodle would not open the item at all.
        $this->check_site();
        $this->assertSame('Needs version 1.4, which is not installed.', $find()['version']);
        $DB->set_field('h5p_libraries', 'enabled', 1);
        scan::refresh();
        $brings = 'Needs version 1.4, which is not installed. '
            . 'If the file holds that version, Moodle can install it when somebody opens the item.';
        $this->assertSame("$brings If not, Moodle may show the item with version 2.0 without converting it, "
            . 'and parts may be missing.', $find()['version']);
        $this->assertSame(['Not unpacked by Moodle yet'], $find()['notes']);
        // Without a newer version there is nothing that Moodle could use in its place.
        $DB->delete_records('h5p_libraries', ['majorversion' => 2]);
        scan::refresh();
        $this->assertSame($brings, $find()['version']);

        $DB->set_field(scan::FILES, 'state', 'toobig', ['pathnamehash' => $file->get_pathnamehash()]);
        $this->assertStringContainsString('larger than 250', $find()['version']);
        $DB->set_field(scan::FILES, 'state', 'unreadable', ['pathnamehash' => $file->get_pathnamehash()]);
        $this->assertSame('The file could not be read.', $find()['version']);
    }

    /**
     * An item is not called up to date when a newer version is installed that Moodle cannot use.
     */
    public function test_newer_version_that_cannot_be_used(): void {
        global $DB;

        $this->install('1.2', '1.4');
        $this->create_item('1.2', ['opened' => 1]);
        $DB->set_field('h5p_libraries', 'enabled', 0, ['minorversion' => 4]);
        $this->check_site();
        $list = $this->get_page()['list'];
        $this->assertSame('1.4, switched off', $list['types'][0]['newest']);
        $this->assertSame('1.2. Version 1.4 is installed, but it is switched off.', $list['rows'][0]['version']);
        $this->assertSame(['old' => 0, 'attention' => 1, 'current' => 0, 'linked' => 0], report::get_totals());
        $row = (new report_page(self::NOFILTERS, 0))->get_download_row((new report(self::NOFILTERS))->get_all_rows()->current());
        $this->assertSame(['1.4, switched off', 'Newer version cannot be used'], [$row['newest'], $row['state']]);

        $DB->set_field('h5p_libraries', 'enabled', 1);
        $DB->set_field('h5p_libraries', 'coreminor', 999, ['minorversion' => 4]);
        scan::refresh();
        $list = $this->get_page()['list'];
        $this->assertSame('1.4, needs a newer Moodle', $list['types'][0]['newest']);
        $this->assertSame('1.2. Version 1.4 is installed, but it needs a newer Moodle.', $list['rows'][0]['version']);

        // If that version was removed since the list was made, the page does not speak of it.
        $DB->delete_records('h5p_libraries', ['minorversion' => 4]);
        $this->assertSame('1.2.', $this->get_page()['list']['rows'][0]['version']);
    }

    /**
     * The page and the download name the same newest version, and the page does not contradict itself.
     */
    public function test_newest_version(): void {
        $this->install('1.1', '1.3', '2.0');
        $this->create_item('1.1', ['opened' => 1]);
        $this->check_site();

        $list = $this->get_page()['list'];
        $this->assertSame('2.0', $list['types'][0]['newest']);
        $this->assertSame('1.1. Version 1.3 is installed. Version 2.0 is installed. That is a new main version, '
            . 'and Moodle has no safe way to convert the item to it.', $list['rows'][0]['version']);
        $row = (new report_page(self::NOFILTERS, 0))->get_download_row((new report(self::NOFILTERS))->get_all_rows()->current());
        $this->assertSame('2.0', $row['newest']);
    }

    /**
     * Above the list the page says what old means and that it changes nothing. It speaks of saving only where that is safe.
     */
    public function test_explanation(): void {
        global $DB;

        $this->install('1.2', '1.4');
        $this->create_item('1.2');
        $this->check_site();
        $saving = 'Moodle converts it to the newest installed version';
        foreach ([[null, false], [1, false], [0, true]] as [$fault, $issafe]) {
            $DB->set_field(scan::TABLE, 'fault', $fault);
            $html = $this->get_html();
            $this->assertStringContainsString('An item is old when', $html);
            $this->assertStringContainsString('This report changes nothing', $html);
            $this->assertSame($issafe, str_contains($html, $saving));
        }
    }

    /**
     * A site without old items hears just that. Only somebody who chose a filter is told to clear it.
     */
    public function test_no_old_items(): void {
        $this->install('1.2');
        $this->create_item('1.2');
        $this->check_site();

        $draw = fn($filters) => $this->output->render_from_template(
            'tool_hndcontentversions/report',
            $this->get_page($filters)
        );
        $html = $draw(['state' => 'old']);
        $this->assertStringContainsString('There are no old items.', $html);
        $this->assertStringContainsString('Show all items', $html);
        $this->assertStringNotContainsString('Clear the filters', $html);
        $html = $draw(['state' => 'old', 'place' => 'text']);
        $this->assertStringContainsString('No items match.', $html);
        $this->assertStringContainsString('Clear the filters', $html);
    }

    /**
     * The page tells an item that was not looked into yet from one that could not be read, and names no false reason.
     */
    public function test_words_about_hidden_parts(): void {
        $semantics = '[{"name":"parts","type":"list","max":3,"field":{"name":"part","type":"text"}}]';
        $this->generator->create_library(['name' => 'Hnd.Box', 'version' => '1.2', 'semantics' => $semantics]);
        $this->generator->create_library(['name' => 'Hnd.Case', 'version' => '1.2', 'semantics' => self::SEMANTICS]);
        $text = '[{"name":"text","type":"text"}]';
        $this->generator->create_library(['name' => 'Hnd.Note', 'version' => '1.0', 'semantics' => $text]);
        // Moodle's validator stops at the data of the first item. The second one has a hidden part.
        $odd = $this->create_item('1.2');
        $this->generator->create_working_copy($odd, 'Hnd.Box', '1.2', '{"parts":"none"}');
        $case = $this->create_item('1.2', ['type' => 'Hnd.Case']);
        $this->generator->create_working_copy($case, 'Hnd.Case', '1.2', self::make_nested_data('Hnd.Note 1.0'));
        $notes = fn() => array_column($this->get_page()['list']['rows'], 'notes');
        $this->check_site();
        $this->assertSame([[], []], $notes());

        $this->install('1.3');
        $this->generator->create_library(['name' => 'Hnd.Case', 'version' => '1.3']);
        scan::refresh();
        $notyet = ['Hidden parts have not been counted yet. Check the site again to count them.'];
        $this->assertSame([$notyet, $notyet], $notes());

        $this->check_site();
        $this->assertSame([
            ['Hidden parts were not counted: the item holds too much data or could not be read.'],
            ['1 part of this item is hidden'],
        ], $notes());
    }

    /**
     * An item without notes has an empty cell, which a narrow screen leaves out. The help is outside the table too.
     */
    public function test_no_notes(): void {
        $this->install('1.2');
        $this->create_item('1.2', ['opened' => 1]);
        $this->check_site();

        $row = $this->get_page()['list']['rows'][0];
        $this->assertSame([], $row['notes']);
        $this->assertFalse($row['hasnotes']);
        $html = $this->get_html();
        $this->assertStringContainsString('data-label="Notes"></td>', $html);
        $abovelist = strstr($html, 'tool_hndcontentversions-items', true);
        $this->assertStringContainsString('class="tool-hndcontentversions-noteshelp"', $abovelist);
    }

    /**
     * The warnings above the list appear only when there is a reason.
     */
    public function test_boxes(): void {
        global $DB;

        $this->install('1.2');
        $this->create_item('1.2');
        $this->check_site();
        $page = $this->get_page();
        $this->assertFalse((bool) $page['isfault']);
        $this->assertFalse($page['isoutdated']);

        $DB->set_field(scan::TABLE, 'fault', 1);
        $this->install('1.3');
        $html = $this->get_html();
        $this->assertStringContainsString('Do not edit old H5P items on this site.', $html);
        $this->assertStringContainsString('Update the list', $html);
    }

    /**
     * The lists of the filter have the one class that the theme of this Moodle draws in every direction and colour.
     */
    public function test_class_of_lists(): void {
        global $CFG;

        $this->install('1.2');
        $this->create_item('1.2');
        $this->check_site();
        foreach (['405' => 'custom-select', '500' => 'form-select', '503' => 'form-select'] as $branch => $class) {
            $CFG->branch = (string) $branch;
            $this->assertSame(3, substr_count($this->get_html(), "class=\"$class\""), $branch);
        }
    }

    /**
     * Files in other places are counted by the name of the place.
     */
    public function test_elsewhere(): void {
        $contextid = \context_user::instance(get_admin()->id)->id;
        $this->generator->create_file(['contextid' => $contextid, 'component' => 'user', 'filearea' => 'private'], 'a');
        $this->generator->create_file(['contextid' => $contextid, 'component' => 'mod_forum', 'filearea' => 'post'], 'b');
        $this->generator->create_file(['contextid' => $contextid, 'component' => 'local_gone', 'filearea' => 'files'], 'c');
        $this->generator->create_file(['contextid' => $contextid, 'component' => 'coursecat', 'filearea' => 'description'], 'd');
        $this->generator->create_file(['contextid' => $contextid, 'component' => 'question', 'filearea' => 'questiontext'], 'e');
        $this->check_site();

        $elsewhere = array_column($this->get_page()['list']['elsewhere'], 'count', 'name');
        $this->assertEquals([
            'Course categories' => '1',
            'Forum' => '1',
            'local_gone' => '1',
            'Private files' => '1',
            'Question bank' => '1',
        ], $elsewhere);
    }

    /**
     * A page number past the end of the list shows the last page, and not a list without items.
     */
    public function test_page_past_the_end(): void {
        $this->install('1.2');
        for ($i = 0; $i <= limits::PERPAGE; $i++) {
            $this->create_item('1.2', ['name' => "Item $i"]);
        }
        $this->check_site();

        $this->assertCount(limits::PERPAGE, $this->get_page()['list']['rows']);
        $last = $this->get_page([], 1)['list'];
        $this->assertCount(1, $last['rows']);
        $past = $this->get_page([], 999)['list'];
        $this->assertSame($last['rows'], $past['rows']);
        $this->assertSame($last['paging'], $past['paging']);
        $this->assertSame([], $this->get_page(['name' => 'nothing'], 999)['list']['rows']);
    }

    /**
     * Every downloaded row has a value for every column.
     */
    public function test_download(): void {
        $this->install('1.2', '1.4');
        $this->create_item('1.2', ['name' => 'Fire & exits', 'opened' => 1]);
        $this->generator->create_file([
            'contextid' => \context_system::instance()->id,
            'component' => 'contentbank',
            'filearea' => 'public',
            'itemid' => 77,
        ], 'This is not a package.');
        $this->check_site();

        $columns = array_keys(report_page::get_download_columns());
        $rows = array_map(
            (new report_page(self::NOFILTERS, 0))->get_download_row(...),
            iterator_to_array((new report(self::NOFILTERS))->get_all_rows(), false)
        );
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame($columns, array_keys($row));
        }
        $good = current(array_filter($rows, static fn($row) => $row['machinename'] === 'Hnd.Box'));
        $this->assertSame('Box', $good['type']);
        $this->assertSame(['Fire & exits', '1.2', '1.4'], [$good['item'], $good['version'], $good['newest']]);
        $this->assertSame(['Old', 'Yes', 0], [$good['state'], $good['opened'], (int) $good['hiddenparts']]);
        $bad = current(array_filter($rows, static fn($row) => $row['machinename'] !== 'Hnd.Box'));
        $this->assertSame(['Not known', 'Not known', 'Could not be read'], [$bad['type'], $bad['version'], $bad['state']]);

        // The web page and the PDF take each cell as HTML.
        $items = [];
        $page = new report_page(self::NOFILTERS, 0);
        foreach ((new report(self::NOFILTERS))->get_all_rows() as $item) {
            $row = $page->get_download_row($item, true);
            $this->assertSame($columns, array_keys($row));
            $items[] = $row['item'];
        }
        $this->assertContains('Fire &amp; exits', $items);
    }

    /**
     * Numbers are handed to the download as numbers, and the PDF shows a zero.
     */
    public function test_download_numbers(): void {
        $this->install('1.2', '1.4');
        $course = $this->getDataGenerator()->create_course();
        $this->create_item('1.2', ['courseid' => $course->id, 'place' => 'activity', 'opened' => 1, 'unfinished' => 3]);
        $this->check_site();

        $item = (new report(self::NOFILTERS))->get_all_rows()->current();
        $page = new report_page(self::NOFILTERS, 0);
        $row = $page->get_download_row($item);
        $this->assertSame((int) $course->id, $row['courseid']);
        $this->assertSame(3, $row['unfinished']);
        $this->assertSame((int) $item->file->filesize, $row['filesize']);
        foreach (['hiddenparts', 'aliases', 'attempts', 'nestedold'] as $column) {
            $this->assertSame(0, $row[$column], $column);
        }
        // Version 1.10 must not become the number 1.1.
        $this->assertSame('1.2', $row['version']);

        // Moodle's PDF leaves out a cell that holds only a 0.
        $html = $page->get_download_row($item, true);
        $this->assertSame(['3', '&#48;'], [$html['unfinished'], $html['attempts']]);

        // A size that is not known stays empty.
        $item->file->filesize = null;
        $this->assertNull($page->get_download_row($item)['filesize']);
        $this->assertSame('', $page->get_download_row($item, true)['filesize']);
    }

    /**
     * A long list needs no more queries than a short one.
     */
    public function test_queries(): void {
        global $DB;

        $this->install('1.2', '1.4');
        // Both lists hold all kinds of place, each item in a course of its own.
        foreach (['few' => 6, 'many' => 48] as $name => $items) {
            for ($i = 0; $i < $items; $i++) {
                $course = $this->getDataGenerator()->create_course();
                $file = $this->create_item('1.2', [
                    'name' => "$name $i",
                    'courseid' => $course->id,
                    'place' => ['contentbank', 'activity', 'page'][$i % 3],
                ]);
                $file->rename('/', "$name$i.h5p");
            }
        }
        $this->check_site();

        $measure = function (string $name) use ($DB): int {
            // The first call fills the caches.
            $this->get_page(['name' => $name]);
            $before = $DB->perf_get_reads();
            $page = $this->get_page(['name' => $name]);
            $this->assertCount($name === 'few' ? 6 : 48, $page['list']['rows']);
            return $DB->perf_get_reads() - $before;
        };
        $few = $measure('few');
        $this->assertSame($few, $measure('many'));
        $this->assertLessThanOrEqual(20, $few);
    }
}
