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

use core_h5p\factory;
use tool_hndcontentversions\check_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../check_testcase.php');

#[\PHPUnit\Framework\Attributes\CoversClass(fault::class)]
/**
 * Tests of the look for Moodle's fault with upgrade scripts.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \tool_hndcontentversions\local\fault
 */
final class fault_test extends check_testcase {
    /**
     * Make a stand-in for Moodle's H5P code.
     *
     * @param string|null $script What it says when it is asked for a script.
     * @return factory
     */
    private function make_factory(?string $script): factory {
        \core_h5p\local\library\autoloader::register();
        $storage = $this->createStub(\core_h5p\file_storage::class);
        $storage->method('getUpgradeScript')->willReturn($script);
        $core = $this->createStub(\core_h5p\core::class);
        $core->fs = $storage;
        $factory = $this->createStub(factory::class);
        $factory->method('get_core')->willReturn($core);
        return $factory;
    }

    /**
     * Without a script nobody can tell.
     */
    public function test_not_known(): void {
        $this->assertNull(fault::find());

        // A script in a folder deeper inside is not the one that Moodle looks for.
        $library = $this->generator->create_library(['name' => 'Hnd.Box', 'version' => '1.2']);
        $this->store_script($library, '/Hnd.Box-1.2/src/');
        $this->assertNull(fault::find());
    }

    /**
     * The answer depends on whether Moodle finds a script that is there.
     */
    public function test_found_and_not_found(): void {
        $library = $this->generator->create_library(['name' => 'Hnd.Box', 'version' => '1.2']);
        $this->store_script($library, '/Hnd.Box-1.2/');

        $this->assertTrue(fault::find($this->make_factory(null)));
        $this->assertFalse(fault::find($this->make_factory('/libraries/1/Hnd.Box-1.2/upgrades.js')));
    }

    /**
     * The real code of Moodle has the fault in every version before 5.1.7, and in 5.2 before 5.2.3.
     */
    public function test_real_code(): void {
        global $CFG;

        $library = $this->generator->create_library(['name' => 'Hnd.Box', 'version' => '1.2']);
        $this->store_script($library, '/Hnd.Box-1.2/');
        $release = preg_replace('/^(\d+\.\d+(\.\d+)?).*$/s', '$1', $CFG->release);
        $hasfault = version_compare($release, '5.1.7', '<')
            || (version_compare($release, '5.2', '>=') && version_compare($release, '5.2.3', '<'));
        $this->assertSame($hasfault, fault::find());
    }

    /**
     * The real code of every version finds a script that has both names.
     */
    public function test_real_code_with_both_names(): void {
        $library = $this->generator->create_library(['name' => 'Hnd.Box', 'version' => '1.2']);
        $this->store_script($library, '/Hnd.Box-1.2/');
        $this->store_script($library, '/Hnd.Box-1.2/', 'upgrade.js');
        $this->assertFalse(fault::find());
    }
}
