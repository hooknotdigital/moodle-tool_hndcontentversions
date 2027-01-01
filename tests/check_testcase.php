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

use tool_hndcontentversions\local\checker;
use tool_hndcontentversions\local\scan;

/**
 * What the tests of the check have in common.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class check_testcase extends \advanced_testcase {
    /** @var string What the outer content type accepts: a title and a list of notes in version 1.1. */
    protected const SEMANTICS = '[{"name":"title","type":"text"},'
        . '{"name":"parts","type":"list","field":{"name":"part","type":"library","options":["Hnd.Note 1.1"]}}]';

    /** @var \tool_hndcontentversions_generator Makes content types and items. */
    protected \tool_hndcontentversions_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('tool_hndcontentversions');
    }

    /**
     * Check the whole site at once.
     *
     * @return string What the check wrote to the log.
     */
    protected function check_site(): string {
        scan::start();
        ob_start();
        (new checker(scan::get_newest()->id))->run();
        return ob_get_clean();
    }

    /**
     * The row for a file.
     *
     * @param \stored_file $file The file.
     * @return \stdClass|false
     */
    protected function get_row(\stored_file $file): \stdClass|false {
        global $DB;

        return $DB->get_record(scan::FILES, ['pathnamehash' => $file->get_pathnamehash()]);
    }

    /**
     * Store a script of a library.
     *
     * @param \stdClass $library The library.
     * @param string $path The folder.
     * @param string $name The name of the file.
     */
    protected function store_script(\stdClass $library, string $path, string $name = 'upgrades.js'): void {
        $this->generator->create_file([
            'contextid' => \context_system::instance()->id,
            'component' => 'core_h5p',
            'filearea' => 'libraries',
            'itemid' => $library->id,
            'filepath' => $path,
            'filename' => $name,
        ], 'var made = {};');
    }

    /**
     * Make the data of an item.
     *
     * @param string ...$names The content types of its parts.
     * @return string
     */
    protected static function make_nested_data(string ...$names): string {
        return json_encode(['title' => 'Box', 'parts' => array_map(
            static fn($name) => ['library' => $name, 'params' => ['text' => 'A note']],
            $names
        )]);
    }

    /**
     * Install versions of a content type.
     *
     * @param string ...$versions The versions.
     */
    protected function install(string ...$versions): void {
        foreach ($versions as $version) {
            $this->generator->create_library(['name' => 'Hnd.Box', 'title' => 'Box', 'version' => $version]);
        }
    }

    /**
     * Create an item of that content type.
     *
     * @param string $version Its version.
     * @param array $record What else the generator should know.
     * @return \stored_file
     */
    protected function create_item(string $version, array $record = []): \stored_file {
        return $this->generator->create_item($record + ['name' => 'Fire exits', 'type' => 'Hnd.Box', 'version' => $version]);
    }
}
