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

/**
 * Finds out whether this Moodle skips the upgrade scripts of content types.
 *
 * Some versions look for a script under a wrong name. An old item that is saved there gets the new version number and
 * keeps its old data. The behaviour is tested, not the version of Moodle, so that a mended site is not blamed.
 *
 * @package    tool_hndcontentversions
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class fault {
    /**
     * Ask Moodle for a script that is known to be there.
     *
     * @param factory|null $factory Gives Moodle's H5P code. Leave it out for the real one.
     * @return bool|null Null if no content type has a script, so that nobody can tell.
     */
    public static function find(?factory $factory = null): ?bool {
        global $DB;

        $libraries = $DB->get_records_sql(
            "SELECT f.id, l.machinename, l.majorversion, l.minorversion, f.filepath
               FROM {files} f
               JOIN {h5p_libraries} l ON l.id = f.itemid
              WHERE f.filename = :filename AND f.component = :component AND f.filearea = :filearea AND f.contextid = :contextid
           ORDER BY f.id",
            [
                'filename' => 'upgrades.js',
                'component' => 'core_h5p',
                'filearea' => 'libraries',
                'contextid' => \context_system::instance()->id,
            ]
        );
        foreach ($libraries as $library) {
            // A script deeper inside a library is not the one that Moodle looks for.
            if ($library->filepath !== "/$library->machinename-$library->majorversion.$library->minorversion/") {
                continue;
            }
            $storage = ($factory ?? new factory())->get_core()->fs;
            return !$storage->getUpgradeScript($library->machinename, $library->majorversion, $library->minorversion);
        }
        return null;
    }
}
