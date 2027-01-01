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

#[\PHPUnit\Framework\Attributes\CoversClass(checker::class)]
/**
 * Tests of the check.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \tool_hndcontentversions\local\checker
 */
final class checker_test extends check_testcase {
    /**
     * An item that was never opened gets its version from the package.
     */
    public function test_unopened(): void {
        $this->install('1.2', '1.4');
        $course = $this->getDataGenerator()->create_course();
        $file = $this->create_item('1.2', ['courseid' => $course->id]);
        $this->check_site();

        $row = $this->get_row($file);
        $this->assertSame('old', $row->state);
        $this->assertSame('Hnd.Box', $row->machinename);
        $this->assertEquals([1, 2, 4], [$row->major, $row->minor, $row->targetminor]);
        $this->assertEquals(0, $row->opened);
        $this->assertEquals($course->id, $row->courseid);
        $this->assertSame('contentbank', $row->place);
        $this->assertNull($row->hiddenparts);
        $this->assertEquals(1, scan::get_newest(scan::DONE)->items);
    }

    /**
     * An opened item has the version of its working copy, whatever the package says.
     */
    public function test_opened(): void {
        $this->install('1.2', '1.3');
        $file = $this->create_item('1.2');
        $this->generator->create_working_copy($file, 'Hnd.Box', '1.3');
        $this->check_site();

        $row = $this->get_row($file);
        $this->assertSame('current', $row->state);
        $this->assertEquals([1, 3], [$row->opened, $row->minor]);
        $this->assertEquals(0, $row->duplicates);
    }

    /**
     * A working copy of an older file does not count.
     */
    public function test_changed_since_it_was_opened(): void {
        global $DB;

        $this->install('1.2', '1.3');
        $file = $this->create_item('1.2', ['opened' => 1]);
        $DB->set_field('h5p', 'contenthash', sha1('something older'), ['pathnamehash' => $file->get_pathnamehash()]);
        $this->check_site();

        $row = $this->get_row($file);
        $this->assertEquals([2, 2], [$row->opened, $row->minor]);
    }

    /**
     * More than one working copy of a file is noticed.
     */
    public function test_two_working_copies(): void {
        $this->install('1.2');
        $file = $this->create_item('1.2', ['opened' => 1]);
        $this->generator->create_working_copy($file, 'Hnd.Box', '1.2');
        $this->check_site();

        $this->assertEquals(1, $this->get_row($file)->duplicates);
    }

    /**
     * A linked copy is known as one, and its source knows how many there are.
     */
    public function test_linked_copy(): void {
        $this->install('1.2', '1.3');
        $source = $this->create_item('1.2', ['opened' => 1]);
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $copy = $this->generator->create_linked_copy([
            'contextid' => \context_module::instance($page->cmid)->id,
            'component' => 'mod_page',
            'filearea' => 'content',
        ], $source);
        $this->check_site();

        $row = $this->get_row($copy);
        $this->assertEquals(1, $row->linked);
        $this->assertSame($source->get_pathnamehash(), $row->sourcehash);
        $this->assertSame('old', $row->state);
        $this->assertEquals([0, 1], [$this->get_row($source)->linked, $this->get_row($source)->aliases]);
        $this->assertSame(['old' => 1, 'attention' => 0, 'current' => 0, 'linked' => 1], report::get_totals());
    }

    /**
     * A file that is kept on another website is noted without a look at it.
     */
    public function test_file_on_another_website(): void {
        global $DB;

        $this->install('1.2');
        $file = $this->create_item('1.2');
        $this->getDataGenerator()->create_repository_type('webdav');
        $repository = $this->getDataGenerator()->create_repository('webdav');
        $referenceid = $DB->insert_record('files_reference', [
            'repositoryid' => $repository->id,
            'reference' => 'made.h5p',
            'referencehash' => sha1('made.h5p'),
            'lastsync' => null,
        ]);
        $DB->set_field('files', 'referencefileid', $referenceid, ['id' => $file->get_id()]);
        $this->check_site();

        $row = $this->get_row($file);
        $this->assertSame('unreadable', $row->state);
        $this->assertEquals(1, $row->linked);
        $this->assertNull($row->sourcehash);
        $this->assertNull($DB->get_field('files_reference', 'lastsync', ['id' => $referenceid]));
    }

    /**
     * Files of learners and private files are only counted. Working copies are not even that.
     */
    public function test_other_places(): void {
        global $DB;

        $this->install('1.2');
        $user = $this->getDataGenerator()->create_user();
        $usercontextid = \context_user::instance($user->id)->id;
        $systemid = \context_system::instance()->id;
        $block = $this->getDataGenerator()->create_block('html', ['parentcontextid' => $usercontextid]);
        $places = [
            [$systemid, 'mod_forum', 'attachment'],
            [$systemid, 'mod_forum', 'post'],
            [$usercontextid, 'user', 'private'],
            [$usercontextid, 'user', 'draft'],
            [$systemid, 'core_h5p', 'export'],
            [\context_block::instance($block->id)->id, 'block_html', 'content'],
        ];
        foreach ($places as [$contextid, $component, $filearea]) {
            $this->generator->create_file(
                ['contextid' => $contextid, 'component' => $component, 'filearea' => $filearea],
                $this->generator->make_package('Hnd.Box', '1.2')
            );
        }
        $this->check_site();

        $this->assertSame(0, $DB->count_records(scan::FILES));
        $elsewhere = json_decode(scan::get_newest()->elsewhere, true);
        ksort($elsewhere);
        $this->assertSame(['block_html' => 1, 'mod_forum' => 2, 'user' => 1], $elsewhere);
    }

    /**
     * One file that cannot be read does not end the check, and the log says nothing private.
     */
    public function test_bad_file(): void {
        $this->install('1.2');
        $systemid = \context_system::instance()->id;
        $area = ['contextid' => $systemid, 'component' => 'contentbank', 'filearea' => 'public', 'itemid' => 77];
        $bad = $this->generator->create_file($area, 'This is not a package.');
        $lost = $this->generator->create_file(['itemid' => 78] + $area, 'The content of this one is lost.');
        $good = $this->create_item('1.2');

        $path = get_file_storage()->get_file_system()->get_local_path_from_storedfile($lost);
        unlink($path);
        $log = $this->check_site();

        $this->assertSame('unreadable', $this->get_row($bad)->state);
        $this->assertSame('unreadable', $this->get_row($lost)->state);
        $this->assertSame('current', $this->get_row($good)->state);
        $this->assertStringNotContainsString('made.h5p', $log);
        $this->assertSame(scan::DONE, scan::get_newest()->status);
    }

    /**
     * A very large file is not copied.
     */
    public function test_large_file(): void {
        global $DB;

        $this->install('1.2');
        $file = $this->create_item('1.2');
        $DB->set_field('files', 'filesize', limits::PACKAGESIZE + 1, ['id' => $file->get_id()]);
        $this->check_site();
        $this->assertSame('toobig', $this->get_row($file)->state);

        // Once it is opened, its version is known.
        $this->generator->create_working_copy($file, 'Hnd.Box', '1.2');
        $this->check_site();
        $this->assertSame('current', $this->get_row($file)->state);
    }

    /**
     * The check goes on in the next slice where the last one ended.
     */
    public function test_slices(): void {
        global $DB;

        $this->install('1.2');
        for ($i = 0; $i < 5; $i++) {
            $this->create_item('1.2', ['name' => "Item $i"]);
        }
        scan::start();
        $id = scan::get_newest()->id;

        $this->assertTrue((new checker($id, items: 2))->run());
        $this->assertSame(2, $DB->count_records(scan::FILES));
        $this->assertSame(scan::RUNNING, scan::get_newest()->status);
        $this->assertTrue((new checker($id, items: 2))->run());
        $this->assertFalse((new checker($id, items: 2))->run());
        $this->assertSame(5, $DB->count_records(scan::FILES));
        $this->assertEquals([scan::DONE, 5], [scan::get_newest()->status, scan::get_newest()->items]);

        // Nothing is done twice.
        $this->assertFalse((new checker($id))->run());
        $this->assertEquals(5, scan::get_newest()->items);
    }

    /**
     * A slice ends when its time is over.
     */
    public function test_time_limit(): void {
        $this->install('1.2');
        $this->create_item('1.2');
        $this->mock_clock_with_frozen();
        scan::start();
        $id = scan::get_newest()->id;

        $this->assertTrue((new checker($id, seconds: 0))->run());
        $this->assertEquals(0, scan::get_newest()->items);
        $this->assertFalse((new checker($id))->run());
        $this->assertEquals(1, scan::get_newest()->items);
    }

    /**
     * If a slice died inside an item, the next one goes past it.
     */
    public function test_item_that_ends_the_process(): void {
        global $DB;

        $this->install('1.2');
        $first = $this->create_item('1.2', ['name' => 'First']);
        $second = $this->create_item('1.2', ['name' => 'Second']);
        $third = $this->create_item('1.2', ['name' => 'Third']);
        scan::start();
        $id = scan::get_newest()->id;
        $this->assertTrue((new checker($id, items: 1))->run());

        // This is what a process leaves behind when it ends without a word.
        $DB->set_field(scan::TABLE, 'workingfileid', $second->get_id(), ['id' => $id]);
        ob_start();
        $this->assertFalse((new checker($id))->run());
        ob_end_clean();

        $this->assertSame('current', $this->get_row($first)->state);
        $this->assertSame('unreadable', $this->get_row($second)->state);
        $this->assertSame('current', $this->get_row($third)->state);
        $this->assertEquals([scan::DONE, 3, 0], [
            scan::get_newest()->status,
            scan::get_newest()->items,
            scan::get_newest()->workingfileid,
        ]);

        // The next check tries again.
        $this->check_site();
        $this->assertSame('current', $this->get_row($second)->state);
    }

    /**
     * Rows of files that are gone stay until a check has reached the end.
     */
    public function test_deleted_files(): void {
        $this->install('1.2');
        $gone = $this->create_item('1.2', ['name' => 'Gone']);
        $this->create_item('1.2', ['name' => 'First']);
        $this->create_item('1.2', ['name' => 'Second']);
        $this->check_site();
        $gone->delete();

        scan::start();
        $id = scan::get_newest()->id;
        (new checker($id, items: 1))->run();
        $this->assertNotFalse($this->get_row($gone));
        (new checker($id))->run();
        $this->assertFalse($this->get_row($gone));
    }

    /**
     * An item that is deleted after the check has passed it is not in the finished list.
     */
    public function test_item_deleted_behind_the_check(): void {
        $this->install('1.2', '1.3');
        $gone = $this->create_item('1.2', ['name' => 'Gone']);
        $course = $this->getDataGenerator()->create_course();
        $lost = $this->create_item('1.2', ['name' => 'Lost', 'courseid' => $course->id, 'place' => 'activity']);
        $stays = $this->create_item('1.2', ['name' => 'Stays']);
        scan::start();
        $id = scan::get_newest()->id;
        $this->assertTrue((new checker($id, items: 2))->run());
        $this->assertNotFalse($this->get_row($gone));
        $this->assertNotFalse($this->get_row($lost));

        $gone->delete();
        delete_course($course, false);
        $this->assertFalse((new checker($id))->run());
        $this->assertSame(scan::DONE, scan::get_newest()->status);
        $this->assertFalse($this->get_row($gone));
        $this->assertFalse($this->get_row($lost));
        $this->assertNotFalse($this->get_row($stays));
        $this->assertSame(1, report::get_totals()['old']);
    }

    /**
     * An item stays in the list when its activity is saved during a check, and an item that is added then is found.
     */
    public function test_files_stored_during_a_check(): void {
        global $DB;

        $this->install('1.2', '1.3');
        $course = $this->getDataGenerator()->create_course();
        $activity = ['courseid' => $course->id, 'place' => 'activity'];
        $this->create_item('1.2', ['name' => 'First'] + $activity);
        $second = $this->create_item('1.2', ['name' => 'Second'] + $activity);
        $this->create_item('1.2', ['name' => 'Third'] + $activity);
        $this->check_site();
        $this->assertSame(3, report::get_totals()['old']);

        scan::start();
        $id = scan::get_newest()->id;
        $this->assertTrue((new checker($id, items: 1))->run());
        // Moodle does this when somebody saves the settings: the same path, but another id.
        $content = $second->get_content();
        $place = [
            'contextid' => $second->get_contextid(),
            'component' => $second->get_component(),
            'filearea' => $second->get_filearea(),
        ];
        $second->delete();
        $again = $this->generator->create_file($place, $content);
        $this->assertSame($second->get_pathnamehash(), $again->get_pathnamehash());
        $added = $this->create_item('1.2', ['name' => 'Added'] + $activity);
        $this->assertFalse((new checker($id))->run());

        $this->assertSame(scan::DONE, scan::get_newest()->status);
        $this->assertSame(4, report::get_totals()['old']);
        $this->assertEquals($id, $this->get_row($again)->scanid);
        $this->assertEquals($id, $this->get_row($added)->scanid);
        $this->assertEquals($DB->get_field_sql('SELECT MAX(id) FROM {files}'), scan::get_newest()->maxfileid);
    }

    /**
     * A file that is there keeps its row, even if the check did not meet it.
     */
    public function test_file_that_was_not_met(): void {
        global $DB;

        $this->install('1.2');
        $file = $this->create_item('1.2');
        $this->check_site();

        // This stands for a file that is stored again after the last look: its path is there, but the check does not see it.
        $DB->set_field('files', 'filename', 'made.txt', ['id' => $file->get_id()]);
        $this->check_site();
        $this->assertSame('current', $this->get_row($file)->state);

        $DB->delete_records('files', ['id' => $file->get_id()]);
        $this->check_site();
        $this->assertFalse($this->get_row($file));
    }

    /**
     * When the content type of a working copy is deleted, the version comes from the package and not from the last check.
     */
    public function test_deleted_content_type(): void {
        global $DB;

        $this->install('1.7');
        $file = $this->create_item('1.2');
        $this->generator->create_working_copy($file, 'Hnd.Box', '1.7');
        $this->check_site();
        $this->assertEquals([1, 7], [$this->get_row($file)->opened, $this->get_row($file)->minor]);

        // Moodle deletes the working copies together with the content type, and leaves the file.
        $DB->delete_records('h5p', ['pathnamehash' => $file->get_pathnamehash()]);
        $DB->delete_records('h5p_libraries', ['machinename' => 'Hnd.Box']);
        $this->install('1.2');
        $this->check_site();

        $row = $this->get_row($file);
        $this->assertEquals([0, 2], [$row->opened, $row->minor]);
        $this->assertSame('current', $row->state);
    }

    /**
     * A working copy whose content type is gone does not count as one.
     */
    public function test_working_copy_without_content_type(): void {
        global $DB;

        $this->install('1.2');
        $file = $this->create_item('1.2', ['opened' => 1]);
        $DB->set_field('h5p', 'mainlibraryid', 0, ['pathnamehash' => $file->get_pathnamehash()]);
        $this->check_site();

        $row = $this->get_row($file);
        $this->assertEquals([0, 2], [$row->opened, $row->minor]);
        $this->assertSame('current', $row->state);
    }

    /**
     * If the nested items cannot be counted, the rest of the row is still there.
     */
    public function test_nested_items_that_cannot_be_counted(): void {
        // Moodle's validator stops with an error at a text in the place of a list that has a limit.
        $semantics = '[{"name":"parts","type":"list","max":3,"field":{"name":"part","type":"text"}}]';
        $this->generator->create_library(['name' => 'Hnd.Box', 'version' => '1.2', 'semantics' => $semantics]);
        $this->install('1.3');
        $course = $this->getDataGenerator()->create_course();
        $file = $this->create_item('1.2', ['courseid' => $course->id, 'place' => 'activity', 'unfinished' => 1]);
        $this->generator->create_working_copy($file, 'Hnd.Box', '1.2', '{"parts":"none"}');
        $log = $this->check_site();

        $row = $this->get_row($file);
        $this->assertSame('old', $row->state);
        $this->assertEquals([1, 2, 3, 1], [$row->major, $row->minor, $row->targetminor, $row->unfinished]);
        $this->assertNull($row->hiddenparts);
        $this->assertNull($row->nestedold);
        $this->assertEquals(1, $row->nestedtried);
        $this->assertStringContainsString('could not be counted: TypeError', $log);
    }

    /**
     * A stopped check does nothing more and is not marked as done.
     */
    public function test_stop(): void {
        $this->install('1.2');
        $this->create_item('1.2', ['name' => 'First']);
        $this->create_item('1.2', ['name' => 'Second']);
        scan::start();
        $id = scan::get_newest()->id;
        (new checker($id, items: 1))->run();
        scan::stop();

        $this->assertFalse((new checker($id))->run());
        $this->assertEquals([scan::STOPPED, 1], [scan::get_newest()->status, scan::get_newest()->items]);
    }

    /**
     * Hidden and older parts are counted for an opened old item.
     */
    public function test_nested_items(): void {
        global $DB;

        $this->generator->create_library(['name' => 'Hnd.Box', 'version' => '1.2', 'semantics' => self::SEMANTICS]);
        $this->install('1.3');
        $text = '[{"name":"text","type":"text"}]';
        foreach (['1.0', '1.1', '1.2'] as $version) {
            $this->generator->create_library(['name' => 'Hnd.Note', 'version' => $version, 'semantics' => $text]);
        }
        $file = $this->create_item('1.2');
        $json = self::make_nested_data('Hnd.Note 1.0', 'Hnd.Note 1.1', 'Hnd.Note 1.1');
        $copyid = $this->generator->create_working_copy($file, 'Hnd.Box', '1.2', $json);
        $this->check_site();
        $this->assertEquals([1, 2], [$this->get_row($file)->hiddenparts, $this->get_row($file)->nestedold]);

        // Too much data is not counted, and the row says so.
        $huge = json_encode(['title' => str_repeat('a', limits::CONTENTSIZE)]);
        $DB->set_field('h5p', 'jsoncontent', $huge, ['id' => $copyid]);
        $this->check_site();
        $this->assertSame('old', $this->get_row($file)->state);
        $this->assertNull($this->get_row($file)->hiddenparts);
    }

    /**
     * People with saved progress are counted once, also when they use a linked copy or came with a restored course.
     */
    public function test_unfinished_work_and_attempts(): void {
        $this->install('1.2', '1.3');
        $course = $this->getDataGenerator()->create_course();
        $source = $this->create_item('1.2', ['courseid' => $course->id, 'place' => 'activity']);
        // Another activity whose package is only a link to the first one.
        $other = $this->create_item('1.2', ['courseid' => $course->id, 'place' => 'activity']);
        $place = ['contextid' => $other->get_contextid(), 'component' => 'mod_h5pactivity', 'filearea' => 'package'];
        $other->delete();
        $copy = $this->generator->create_linked_copy($place, $source);
        // A file in the description of the activity. Moodle saves no progress for it.
        $intro = $this->generator->create_file(
            ['contextid' => $source->get_contextid(), 'filearea' => 'intro'] + $place,
            $this->generator->make_package('Hnd.Box', '1.2')
        );
        [$one, $two, $three, $four] = array_map(fn() => $this->getDataGenerator()->create_user()->id, range(1, 4));
        $this->generator->create_unfinished_work($source, $one);
        $this->generator->create_unfinished_work($copy, $one);
        $this->generator->create_unfinished_work($copy, $two);
        $this->generator->create_unfinished_work($source, $three, null);
        $this->generator->create_unfinished_work($source, $four, '{"answers":[1]}', 'restored');
        $this->generator->create_unfinished_work($source, $one, '{"answers":[1]}', 'restored');

        $cm = get_coursemodule_from_id('h5pactivity', \context::instance_by_id($source->get_contextid())->instanceid);
        $activities = $this->getDataGenerator()->get_plugin_generator('mod_h5pactivity');
        foreach ([$one, $one, $two] as $userid) {
            $activities->create_content((object) ['id' => $cm->instance], ['cmid' => $cm->id, 'userid' => $userid]);
        }
        $this->check_site();

        $this->assertEquals([3, 3], [$this->get_row($source)->unfinished, $this->get_row($source)->attempts]);
        $this->assertEquals([2, 0], [$this->get_row($copy)->unfinished, $this->get_row($copy)->attempts]);
        $this->assertEquals([0, 0], [$this->get_row($intro)->unfinished, $this->get_row($intro)->attempts]);
    }

    /**
     * A check changes nothing outside the tables of the tool.
     */
    public function test_nothing_is_changed(): void {
        global $DB;

        $this->install('1.2', '1.3');
        $courseid = $this->getDataGenerator()->create_course()->id;
        $source = $this->create_item('1.2', ['courseid' => $courseid, 'place' => 'activity', 'opened' => 1, 'unfinished' => 1]);
        $this->create_item('1.2', ['name' => 'Not opened']);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $courseid]);
        $this->generator->create_linked_copy([
            'contextid' => \context_module::instance($page->cmid)->id,
            'component' => 'mod_page',
            'filearea' => 'content',
        ], $source);
        $tables = ['files', 'files_reference', 'h5p', 'h5p_libraries', 'h5p_contents_libraries', 'xapi_states',
            'contentbank_content'];
        $read = static fn() => array_map(static fn($table) => $DB->get_records($table, null, 'id'), $tables);

        $before = $read();
        $this->check_site();
        $this->assertEquals($before, $read());
    }
}
