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
 * Counts the items inside an item.
 *
 * @package    tool_hndcontentversions
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class nested {
    /**
     * Count the parts that Moodle hides, and the parts that have a newer version.
     *
     * Moodle hides a nested item when the type around it does not accept its version. It stays in the stored data.
     *
     * @param string $library The content type of the item with its version, such as "H5P.Column 1.16".
     * @param string $json The stored data of the item.
     * @param versions $versions What is installed.
     * @return array|null The fields hiddenparts and nestedold. Null if the data cannot be read.
     */
    public static function count(string $library, string $json, versions $versions): ?array {
        // Objects stay objects: as an array, an empty one could not be told from an empty list.
        $params = json_decode($json);
        if (!is_object($params)) {
            return null;
        }
        $before = count(self::find($params));
        $after = self::find(self::clean($library, $params));
        $old = 0;
        foreach ($after as $name) {
            [$machinename, $version] = explode(' ', $name);
            [$major, $minor] = array_map(intval(...), explode('.', $version));
            $old += (int) ($versions->get_target($machinename, $major, $minor) !== null);
        }
        return ['hiddenparts' => $before - count($after), 'nestedold' => $old];
    }

    /**
     * Find the content types of all nested items.
     *
     * @param mixed $data The data of an item.
     * @return string[] Names with versions. One that is used twice is there twice.
     */
    public static function find(mixed $data): array {
        $found = [];
        $todo = [$data];
        while ($todo) {
            $value = array_pop($todo);
            if (is_object($value)) {
                $value = get_object_vars($value);
                $name = $value['library'] ?? null;
                if (isset($value['params']) && is_string($name) && preg_match('/^[\w.-]{1,255} \d{1,5}\.\d{1,5}$/D', $name)) {
                    $found[] = $name;
                }
            }
            if (is_array($value)) {
                array_push($todo, ...array_values(array_filter($value, static fn($part) => is_object($part) || is_array($part))));
            }
        }
        return $found;
    }

    /**
     * Let Moodle's own validator take out what it would not show. This happens in memory only.
     *
     * @param string $library The content type with its version.
     * @param \stdClass $params The data. It is changed.
     * @return mixed What is left.
     */
    private static function clean(string $library, \stdClass $params): mixed {
        // The validator remembers the libraries of earlier items, so every item gets a new one.
        $factory = new factory();
        $holder = (object) ['library' => $library, 'params' => $params];
        try {
            $factory->get_content_validator()->validateLibrary($holder, (object) ['options' => [$library]]);
        } finally {
            // Its messages wait in the session for a page. No page should show them.
            $factory->get_framework()->getMessages('error');
            $factory->get_framework()->getMessages('info');
        }
        return $holder->params ?? null;
    }
}
