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

namespace tool_hndcontentversions\privacy;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Tests of what the tool says about personal data.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \tool_hndcontentversions\privacy\provider
 */
final class provider_test extends \advanced_testcase {
    /**
     * The reason exists, and it is true: no table has a field for a person.
     */
    public function test_nothing_about_people(): void {
        global $DB;

        $this->assertTrue(get_string_manager()->string_exists(provider::get_reason(), 'tool_hndcontentversions'));
        foreach (['tool_hndcontentversions_scan', 'tool_hndcontentversions_file'] as $table) {
            $this->assertEmpty(preg_grep('/user/', array_keys($DB->get_columns($table))));
        }
    }
}
