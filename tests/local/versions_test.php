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

#[\PHPUnit\Framework\Attributes\CoversClass(versions::class)]
/**
 * Tests of the rule for old and new versions.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \tool_hndcontentversions\local\versions
 */
final class versions_test extends check_testcase {
    /**
     * The state follows from what is installed.
     *
     * @param array $installed Versions that are installed and switched on.
     * @param array $off Versions that are installed and switched off.
     * @param string $version The version of the item.
     * @param bool $isopened Whether Moodle has a working copy.
     * @param array $expected State, newest minor version and newer main version.
     *
     * @dataProvider state_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('state_provider')]
    public function test_get_state(array $installed, array $off, string $version, bool $isopened, array $expected): void {
        $this->install(...$installed);
        foreach ($off as $switchedoff) {
            $this->generator->create_library(['name' => 'Hnd.Box', 'version' => $switchedoff, 'enabled' => 0]);
        }
        // Another content type must make no difference.
        $this->generator->create_library(['name' => 'Hnd.Note', 'version' => '1.50']);

        [$major, $minor] = explode('.', $version);
        $state = (new versions())->get_state('Hnd.Box', (int) $major, (int) $minor, $isopened);

        $newer = $state['newermajor'] === null ? null : "{$state['newermajor']}.{$state['newerminor']}";
        $this->assertSame($expected, [$state['state'], $state['targetminor'], $newer]);
        $this->assertSame((int) (bool) $off, $state['typeoff']);
    }

    /**
     * Cases for test_get_state().
     *
     * @return array
     */
    public static function state_provider(): array {
        return [
            'nothing newer' => [['1.2'], [], '1.2', true, ['current', null, null]],
            'newer minor version' => [['1.2', '1.4', '1.3'], [], '1.2', true, ['old', 4, null]],
            'numbers, not text' => [['1.9', '1.10'], [], '1.9', true, ['old', 10, null]],
            'older one installed too' => [['1.9', '1.10'], [], '1.10', true, ['current', null, null]],
            'only a newer main version' => [['1.2', '2.0'], [], '1.2', true, ['newmajor', null, '2.0']],
            'both' => [['1.2', '1.3', '2.0', '3.1'], [], '1.2', true, ['old', 3, '3.1']],
            'not installed' => [['1.3'], [], '1.2', false, ['missing', 3, null]],
            'nothing installed' => [[], [], '1.2', false, ['missing', null, null]],
            'own version off' => [['1.3'], ['1.2'], '1.2', true, ['off', 3, null]],
            'newest version off, opened' => [['1.2', '1.3'], ['1.4'], '1.2', true, ['old', 3, null]],
            'newest version off, not opened' => [['1.2', '1.3'], ['1.4'], '1.2', false, ['off', 3, null]],
            'only a switched off version is newer' => [['1.2'], ['1.3'], '1.2', true, ['blocked', null, null]],
            'only a switched off main version is newer' => [['1.2'], ['2.0'], '1.2', true, ['blocked', null, null]],
            'an older version is switched off' => [['1.2'], ['1.1'], '1.2', true, ['current', null, null]],
        ];
    }

    /**
     * A version that needs a newer H5P than Moodle has cannot be used.
     */
    public function test_too_new_for_moodle(): void {
        $this->install('1.2');
        $this->generator->create_library(['name' => 'Hnd.Box', 'version' => '1.3', 'needs' => '1.999']);
        $this->assertSame('blocked', (new versions())->get_state('Hnd.Box', 1, 2, true)['state']);

        $this->generator->create_library(['name' => 'Hnd.Box', 'version' => '1.4', 'needs' => '1.28']);
        $this->assertSame(4, (new versions())->get_state('Hnd.Box', 1, 2, true)['targetminor']);
    }

    /**
     * The title comes from the newest version.
     */
    public function test_get_title(): void {
        $this->generator->create_library(['name' => 'Hnd.Box', 'title' => 'New box', 'version' => '1.10']);
        $this->generator->create_library(['name' => 'Hnd.Box', 'title' => 'Old box', 'version' => '1.9']);

        $versions = new versions();
        $this->assertSame('New box', $versions->get_title('Hnd.Box'));
        $this->assertSame('Hnd.Unknown', $versions->get_title('Hnd.Unknown'));
        $this->assertNull($versions->get_newest('Hnd.Unknown'));
    }

    /**
     * The fingerprint changes with every change that matters, and with no other.
     */
    public function test_get_fingerprint(): void {
        global $CFG, $DB;

        $this->install('1.2');
        $first = (new versions())->get_fingerprint();
        $DB->set_field('h5p_libraries', 'patchversion', 7);
        $this->assertSame($first, (new versions())->get_fingerprint());

        $DB->set_field('h5p_libraries', 'enabled', 0, ['machinename' => 'Hnd.Box']);
        $off = (new versions())->get_fingerprint();
        $this->assertNotSame($first, $off);

        $this->install('1.3');
        $new = (new versions())->get_fingerprint();
        $this->assertNotSame($off, $new);

        // A type may need a newer H5P than Moodle has, and an upgrade of Moodle may bring one.
        $DB->set_field('h5p_libraries', 'coreminor', 999, ['machinename' => 'Hnd.Box', 'minorversion' => 3]);
        $needs = (new versions())->get_fingerprint();
        $this->assertNotSame($new, $needs);

        $CFG->version = (string) ($CFG->version + 1);
        $this->assertNotSame($needs, (new versions())->get_fingerprint());
    }
}
