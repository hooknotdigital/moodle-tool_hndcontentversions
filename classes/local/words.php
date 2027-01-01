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
 * Sentences with a number in them, and dates.
 *
 * @package    tool_hndcontentversions
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class words {
    /**
     * Choose the form of a sentence that suits a number.
     *
     * @param string $key The name of the string without _none, _one or _many.
     * @param int $count The number.
     * @return string
     */
    public static function counted(string $key, int $count): string {
        $form = match ($count) {
            0 => '_none',
            1 => '_one',
            default => '_many',
        };
        return get_string($key . $form, 'tool_hndcontentversions', self::number($count));
    }

    /**
     * Write a whole number with the separators of the language.
     *
     * @param int $number The number.
     * @return string
     */
    public static function number(int $number): string {
        return number_format($number, 0, '', get_string('thousandssep', 'langconfig'));
    }

    /**
     * Write a day and a time.
     *
     * @param int $time The time.
     * @return string
     */
    public static function moment(int $time): string {
        return userdate($time, get_string('strftimedatetime', 'langconfig'));
    }
}
