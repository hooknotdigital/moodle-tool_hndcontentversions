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

#[\PHPUnit\Framework\Attributes\CoversClass(package::class)]
/**
 * Tests of reading a package.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \tool_hndcontentversions\local\package
 */
final class package_test extends check_testcase {
    /**
     * Read a package from its bytes, and make sure that no temporary copy is left.
     *
     * @param string $bytes The bytes.
     * @return \stdClass|null
     */
    private function read(string $bytes): ?\stdClass {
        global $CFG;

        $file = $this->generator->create_file(
            ['contextid' => \context_system::instance()->id, 'component' => 'contentbank', 'filearea' => 'public'],
            $bytes
        );
        $found = package::read($file);
        $this->assertSame([], glob("$CFG->tempdir/tool_hndcontentversions/package_*"));
        $file->delete();
        return $found;
    }

    /**
     * The version of the main library is found, also when other libraries come first.
     */
    public function test_read(): void {
        $expected = (object) ['machinename' => 'Hnd.Box', 'major' => 1, 'minor' => 12];
        $this->assertEquals($expected, $this->read($this->generator->make_package('Hnd.Box', '1.12')));
    }

    /**
     * A real package that Moodle keeps for its own tests can be read.
     */
    public function test_read_real_package(): void {
        global $CFG;

        $found = $this->read(file_get_contents($CFG->dirroot . '/h5p/tests/fixtures/filltheblanks.h5p'));
        $this->assertEquals((object) ['machinename' => 'H5P.Blanks', 'major' => 1, 'minor' => 12], $found);
    }

    /**
     * Files that are no packages give nothing.
     */
    public function test_read_bad_files(): void {
        $this->assertNull($this->read(''));
        $this->assertNull($this->read('This is not a zip file.'));
        $this->assertNull($this->read($this->generator->make_zip(['content/content.json' => '{}'])));
        $this->assertNull($this->read($this->generator->make_zip(['h5p.json' => 'no json'])));
    }

    /**
     * A small file that unfolds into a huge list is not unfolded.
     */
    public function test_read_huge_list(): void {
        $list = json_encode([
            'mainLibrary' => 'Hnd.Box',
            'preloadedDependencies' => [['machineName' => 'Hnd.Box', 'majorVersion' => 1, 'minorVersion' => 2]],
        ]);
        $this->assertNotNull($this->read($this->generator->make_zip(['h5p.json' => $list . str_repeat(' ', 1000)])));
        $huge = $list . str_repeat(' ', limits::JSONSIZE);
        $this->assertNull($this->read($this->generator->make_zip(['h5p.json' => $huge])));
    }

    /**
     * Names and numbers in the list are not trusted.
     *
     * @param mixed $name The name of the main library.
     * @param mixed $major Its major version.
     * @param mixed $minor Its minor version.
     * @param bool $isgood Whether they are acceptable.
     *
     * @dataProvider parse_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('parse_provider')]
    public function test_parse(mixed $name, mixed $major, mixed $minor, bool $isgood): void {
        $found = package::parse(json_encode([
            'mainLibrary' => $name,
            'preloadedDependencies' => [['machineName' => $name, 'majorVersion' => $major, 'minorVersion' => $minor]],
        ]));
        $this->assertSame($isgood, $found !== null);
    }

    /**
     * Cases for test_parse().
     *
     * @return array
     */
    public static function parse_provider(): array {
        return [
            'numbers' => ['Hnd.Box', 1, 2, true],
            'numbers as text' => ['Hnd.Box', '1', '2', true],
            'zero' => ['Hnd.Box', 0, 0, true],
            'script in the name' => ['<script>alert(1)</script>', 1, 2, false],
            'line break in the name' => ["Hnd.Box\n", 1, 2, false],
            'empty name' => ['', 1, 2, false],
            'name is a list' => [['Hnd.Box'], 1, 2, false],
            'negative' => ['Hnd.Box', -1, 2, false],
            'too high' => ['Hnd.Box', 1, 10000, false],
            'fraction' => ['Hnd.Box', 1.5, 2, false],
            'true' => ['Hnd.Box', true, 2, false],
            'text' => ['Hnd.Box', 1, 'two', false],
            'nothing' => ['Hnd.Box', 1, null, false],
        ];
    }

    /**
     * A list of another shape gives nothing.
     */
    public function test_parse_odd_shapes(): void {
        $this->assertNull(package::parse('[]'));
        $this->assertNull(package::parse('7'));
        $this->assertNull(package::parse('{"mainLibrary":"Hnd.Box"}'));
        $this->assertNull(package::parse('{"mainLibrary":"Hnd.Box","preloadedDependencies":"none"}'));
        $this->assertNull(package::parse('{"mainLibrary":"Hnd.Box","preloadedDependencies":["Hnd.Box"]}'));
    }
}
