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

#[\PHPUnit\Framework\Attributes\CoversClass(places::class)]
/**
 * Tests of the places that are listed.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \tool_hndcontentversions\local\places
 */
final class places_test extends \advanced_testcase {
    /**
     * Teaching places are listed, all others are not.
     *
     * @param string $component The component.
     * @param string $filearea The file area.
     * @param string|null $place The place.
     * @param string|null $kind The kind.
     *
     * @dataProvider place_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('place_provider')]
    public function test_get_place(string $component, string $filearea, ?string $place, ?string $kind = null): void {
        $this->assertSame($place, places::get_place($component, $filearea));
        if ($place !== null) {
            $this->assertSame($kind, places::get_kind($component, $filearea));
            $this->assertContains($kind, places::KINDS);
            $this->assertContains($place, places::ALL);
        }
    }

    /**
     * Cases for test_get_place().
     *
     * @return array
     */
    public static function place_provider(): array {
        return [
            ['contentbank', 'public', 'contentbank', 'contentbank'],
            ['mod_h5pactivity', 'package', 'activity', 'activity'],
            ['mod_h5pactivity', 'intro', 'text', 'intro'],
            ['mod_quiz', 'intro', 'text', 'intro'],
            ['mod_page', 'content', 'text', 'page'],
            ['mod_book', 'chapter', 'text', 'book'],
            ['mod_lesson', 'page_contents', 'text', 'lesson'],
            ['course', 'section', 'text', 'section'],
            ['course', 'summary', 'text', 'summary'],
            ['block_html', 'content', 'text', 'block'],
            ['assignsubmission_file', 'submission_files', null],
            ['assignsubmission_onlinetext', 'submissions_onlinetext', null],
            ['mod_forum', 'post', null],
            ['mod_forum', 'attachment', null],
            ['mod_wiki', 'attachments', null],
            ['user', 'private', null],
            ['user', 'draft', null],
            ['blog', 'post', null],
            ['question', 'questiontext', null],
            ['local_other', 'intro', null],
        ];
    }

    /**
     * Copies that nobody would call content are not even counted.
     */
    public function test_is_ignored(): void {
        $this->assertTrue(places::is_ignored('user', 'draft'));
        $this->assertTrue(places::is_ignored('core_h5p', 'export'));
        $this->assertTrue(places::is_ignored('backup', 'course'));
        $this->assertTrue(places::is_ignored('tool_hndcontentversions', 'original'));
        $this->assertFalse(places::is_ignored('user', 'private'));
        $this->assertFalse(places::is_ignored('mod_forum', 'post'));
    }

    /**
     * Everything below a person is personal.
     */
    public function test_is_personal(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $own = $this->getDataGenerator()->create_block(
            'html',
            ['parentcontextid' => \context_user::instance($user->id)->id]
        );
        $shared = $this->getDataGenerator()->create_block(
            'html',
            ['parentcontextid' => \context_course::instance($course->id)->id]
        );

        $this->assertTrue(places::is_personal(\context_user::instance($user->id)));
        $this->assertTrue(places::is_personal(\context_block::instance($own->id)));
        $this->assertFalse(places::is_personal(\context_block::instance($shared->id)));
        $this->assertFalse(places::is_personal(\context_system::instance()));
    }
}
