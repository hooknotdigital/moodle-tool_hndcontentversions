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

namespace tool_hndcontentversions;

use tool_hndcontentversions\local\scan;

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * Tests of who may open the page and use its buttons. They run the page itself.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class index_test extends \advanced_testcase {
    /**
     * @var string A format that does not exist. A real one would end the whole test run without a word, and with success,
     *             because the page ends with exit after a download.
     */
    private const NOFORMAT = 'nosuchformat';

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Open the page and see which error ends it.
     *
     * @param array $get What the address holds.
     * @param array $post What a form sends.
     * @return string|null The code of the error. Null if there was none.
     */
    private function open_page(array $get = [], array $post = []): ?string {
        // The page expects to find these where a script finds them.
        global $CFG, $OUTPUT, $PAGE;

        // Moodle keeps the menu of the last person until it is told to make a new one.
        require_once($CFG->libdir . '/adminlib.php');
        admin_get_root(true, false);
        $PAGE = new \moodle_page();
        $_GET = $get;
        $_POST = $post;
        ob_start();
        try {
            require(__DIR__ . '/../index.php');
            return null;
        } catch (\moodle_exception $error) {
            return $error->errorcode;
        } finally {
            ob_end_clean();
            $_GET = [];
            $_POST = [];
        }
    }

    /**
     * Log in as a new manager of the site.
     *
     * @return int The id of the role.
     */
    private function log_in_as_manager(): int {
        global $DB;

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        $user = $this->getDataGenerator()->create_user();
        role_assign($roleid, $user->id, \context_system::instance()->id);
        $this->setUser($user);
        return $roleid;
    }

    /**
     * A teacher is refused, and so is a manager who lost the permission.
     */
    public function test_refused(): void {
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $this->assertSame('accessdenied', $this->open_page());
        $this->assertSame('accessdenied', $this->open_page(['dataformat' => self::NOFORMAT, 'sesskey' => sesskey()]));
        $this->assertSame('accessdenied', $this->open_page([], ['action' => 'start', 'sesskey' => sesskey()]));
        $this->assertNull(scan::get_newest());

        $roleid = $this->log_in_as_manager();
        assign_capability('tool/hndcontentversions:view', CAP_PROHIBIT, $roleid, \context_system::instance()->id, true);
        $this->assertSame('accessdenied', $this->open_page());
    }

    /**
     * The buttons and the download do nothing without the key of the session.
     */
    public function test_session_key(): void {
        $this->log_in_as_manager();
        $this->assertSame('invalidsesskey', $this->open_page(['dataformat' => self::NOFORMAT, 'sesskey' => 'wrong']));
        $this->assertSame('invalidsesskey', $this->open_page([], ['action' => 'start', 'sesskey' => 'wrong']));
        $this->assertNull(scan::get_newest());

        // With the key the page gets as far as the download, and Moodle does not know the format.
        $this->assertSame('codingerror', $this->open_page(['dataformat' => self::NOFORMAT, 'sesskey' => sesskey()]));

        // With the key the buttons work. In a test Moodle cannot go on to the next page, and says so.
        $this->assertSame('redirecterrordetected', $this->open_page([], ['action' => 'start', 'sesskey' => sesskey()]));
        $this->assertSame(scan::WAITING, scan::get_newest()->status);
        $this->assertSame('invalidsesskey', $this->open_page([], ['action' => 'stop', 'sesskey' => 'wrong']));
        $this->assertSame(scan::WAITING, scan::get_newest()->status);
        $this->assertSame('redirecterrordetected', $this->open_page([], ['action' => 'stop', 'sesskey' => sesskey()]));
        $this->assertSame(scan::STOPPED, scan::get_newest()->status);
    }
}
