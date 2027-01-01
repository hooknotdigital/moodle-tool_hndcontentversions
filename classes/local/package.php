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

/**
 * Reads from a package which content type and version it needs.
 *
 * Nothing is unpacked. Only the short list at the top of the package is read.
 *
 * @package    tool_hndcontentversions
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class package {
    /** @var string The file in a package that names its libraries. */
    private const LIST = 'h5p.json';

    /**
     * Read a stored file.
     *
     * @param \stored_file $file The package.
     * @return \stdClass|null Object with machinename, major and minor. Null if it cannot be read.
     */
    public static function read(\stored_file $file): ?\stdClass {
        if (!get_file_storage()->get_file_system()->is_file_readable_remotely_by_storedfile($file)) {
            // The record is there but its content is lost.
            return null;
        }
        $path = $file->copy_content_to_temp('tool_hndcontentversions', 'package_');
        if (!$path) {
            return null;
        }
        try {
            return self::read_path($path);
        } finally {
            unlink($path);
        }
    }

    /**
     * Read a package on disk.
     *
     * @param string $path Where it is.
     * @return \stdClass|null
     */
    private static function read_path(string $path): ?\stdClass {
        $zip = new \ZipArchive();
        if (!filesize($path) || $zip->open($path, \ZipArchive::RDONLY) !== true) {
            return null;
        }
        try {
            // The size is checked first, so that a small package cannot unfold into a huge text.
            $entry = $zip->statName(self::LIST);
            if (!$entry || $entry['size'] > limits::JSONSIZE) {
                return null;
            }
            $json = $zip->getFromName(self::LIST, limits::JSONSIZE);
        } finally {
            $zip->close();
        }
        return $json === false ? null : self::parse($json);
    }

    /**
     * Find the main library in the list.
     *
     * @param string $json The list.
     * @return \stdClass|null
     */
    public static function parse(string $json): ?\stdClass {
        $data = json_decode($json, true);
        $name = $data['mainLibrary'] ?? null;
        $libraries = $data['preloadedDependencies'] ?? null;
        if (!is_string($name) || !preg_match('/^[\w.-]{1,255}$/D', $name) || !is_array($libraries)) {
            return null;
        }
        foreach ($libraries as $library) {
            if (is_array($library) && ($library['machineName'] ?? null) === $name) {
                $major = self::parse_number($library['majorVersion'] ?? null);
                $minor = self::parse_number($library['minorVersion'] ?? null);
                if ($major === null || $minor === null) {
                    return null;
                }
                return (object) ['machinename' => $name, 'major' => $major, 'minor' => $minor];
            }
        }
        return null;
    }

    /**
     * Accept a version number from an untrusted list.
     *
     * @param mixed $value What the list holds.
     * @return int|null Null if it is not a sensible number.
     */
    private static function parse_number(mixed $value): ?int {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 9999]]);
        return $number === false ? null : $number;
    }
}
