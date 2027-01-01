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

#[\PHPUnit\Framework\Attributes\CoversClass(nested::class)]
/**
 * Tests of counting the items inside an item.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \tool_hndcontentversions\local\nested
 */
final class nested_test extends check_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $text = '[{"name":"text","type":"text"}]';
        $this->generator->create_library(['name' => 'Hnd.Box', 'version' => '1.2', 'semantics' => self::SEMANTICS]);
        $this->generator->create_library(['name' => 'Hnd.Note', 'version' => '1.0', 'semantics' => $text]);
        $this->generator->create_library(['name' => 'Hnd.Note', 'version' => '1.1', 'semantics' => $text]);
    }

    /**
     * A part that the outer type accepts is not hidden. One with another version is.
     */
    public function test_hidden_parts(): void {
        $count = static fn(string ...$names) => nested::count('Hnd.Box 1.2', self::make_nested_data(...$names), new versions());

        $this->assertSame(['hiddenparts' => 0, 'nestedold' => 0], $count());
        $this->assertSame(['hiddenparts' => 0, 'nestedold' => 0], $count('Hnd.Note 1.1', 'Hnd.Note 1.1'));
        $this->assertSame(['hiddenparts' => 1, 'nestedold' => 0], $count('Hnd.Note 1.1', 'Hnd.Note 1.0'));
    }

    /**
     * A part is older when a newer minor version of its type is installed.
     */
    public function test_older_parts(): void {
        $this->generator->create_library(['name' => 'Hnd.Note', 'version' => '1.2']);
        $found = nested::count('Hnd.Box 1.2', self::make_nested_data('Hnd.Note 1.1', 'Hnd.Note 1.1'), new versions());
        $this->assertSame(['hiddenparts' => 0, 'nestedold' => 2], $found);
    }

    /**
     * Moodle's messages about hidden parts do not wait for the next page.
     */
    public function test_no_messages_left(): void {
        global $SESSION;

        nested::count('Hnd.Box 1.2', self::make_nested_data('Hnd.Note 1.0'), new versions());
        $this->assertEmpty(array_filter((array) ($SESSION->core_h5p_messages ?? [])));
    }

    /**
     * Data that is no object cannot be counted.
     */
    public function test_unreadable(): void {
        $this->assertNull(nested::count('Hnd.Box 1.2', '', new versions()));
        $this->assertNull(nested::count('Hnd.Box 1.2', '[]', new versions()));
        $this->assertNull(nested::count('Hnd.Box 1.2', '{"title":', new versions()));
    }

    /**
     * Parts are found at any depth. Texts that only look like parts are not counted.
     */
    public function test_find(): void {
        $data = json_decode('{"a":{"library":"Hnd.Box 1.2","params":{"parts":[{"library":"Hnd.Note 1.1","params":{}}]}},'
            . '"b":{"library":"Hnd.Note 1.1"},"c":{"library":"a library","params":{}},"library":"Hnd.Note 1.1"}');
        $found = nested::find($data);
        sort($found);
        $this->assertSame(['Hnd.Box 1.2', 'Hnd.Note 1.1'], $found);
    }
}
