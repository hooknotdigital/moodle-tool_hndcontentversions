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

#[\PHPUnit\Framework\Attributes\CoversClass(words::class)]
/**
 * Tests of sentences with a number.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \tool_hndcontentversions\local\words
 */
final class words_test extends \advanced_testcase {
    /**
     * Every sentence with a number has a form for none, one and many.
     */
    public function test_counted(): void {
        $strings = get_string_manager()->load_component_strings('tool_hndcontentversions', 'en');
        $keys = [];
        foreach (array_keys($strings) as $key) {
            if (preg_match('/^(.+)_(none|one|many)$/', $key, $match)) {
                $keys[$match[1]] = true;
            }
        }
        $this->assertNotEmpty($keys);
        foreach (array_keys($keys) as $key) {
            $this->assertStringNotContainsString('0', words::counted($key, 0));
            $this->assertStringContainsString('1 ', words::counted($key, 1));
            $this->assertStringContainsString('1,234', words::counted($key, 1234));
        }
    }

    /**
     * Zero is a number like any other.
     */
    public function test_number(): void {
        $this->assertSame('0', words::number(0));
        $this->assertSame('1,200,000', words::number(1200000));
    }
}
