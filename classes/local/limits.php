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
 * Limits that keep the check gentle on large sites.
 *
 * @package    tool_hndcontentversions
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class limits {
    /** @var int How many file ids one query looks at. */
    public const IDS = 20000;

    /** @var int How many files one query returns. */
    public const BATCH = 500;

    /** @var int How many seconds one slice works. */
    public const SLICESECONDS = 120;

    /** @var int How many items one slice checks. */
    public const SLICEITEMS = 500;

    /** @var int How many seconds a slice waits when another one is running. */
    public const LOCKDELAY = 60;

    /** @var int After how many seconds without a start the page mentions cron. */
    public const WAITTOOLONG = 15 * MINSECS;

    /** @var int After how many seconds without progress a check counts as stuck. */
    public const STALLED = 30 * MINSECS;

    /** @var int After how many seconds a stuck check is begun again from the start. */
    public const TOOOLD = DAYSECS;

    /** @var int The largest package that is read, in bytes. */
    public const PACKAGESIZE = 250 * 1024 * 1024;

    /** @var int The largest list of versions inside a package, in bytes. */
    public const JSONSIZE = 1024 * 1024;

    /** @var int The largest content whose nested items are counted, in characters. */
    public const CONTENTSIZE = 5 * 1024 * 1024;

    /** @var int How many rows a page shows. */
    public const PERPAGE = 50;

    /** @var int How many rows a download reads at a time. */
    public const DOWNLOAD = 200;
}
