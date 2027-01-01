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

use core_h5p\local\library\autoloader;

/**
 * The content types that are installed, and what that means for an item.
 *
 * @package    tool_hndcontentversions
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class versions {
    /** @var string A newer minor version is installed. */
    public const OLD = 'old';

    /** @var string Nothing newer is installed. */
    public const CURRENT = 'current';

    /** @var string A newer version is installed, but it is switched off or needs a newer Moodle. */
    public const BLOCKED = 'blocked';

    /** @var string Only a newer major version is installed. */
    public const NEWMAJOR = 'newmajor';

    /** @var string The version that the item needs is not installed. */
    public const MISSING = 'missing';

    /** @var string Moodle does not show the item, because the content type is switched off. */
    public const OFF = 'off';

    /** @var string The file could not be read. */
    public const UNREADABLE = 'unreadable';

    /** @var string The file is too large to read. */
    public const TOOBIG = 'toobig';

    /** @var string[] The states that need a person. */
    public const ATTENTION = [self::NEWMAJOR, self::BLOCKED, self::MISSING, self::OFF, self::UNREADABLE, self::TOOBIG];

    /** @var \stdClass[] Every installed library by id. */
    private array $libraries;

    /** @var array Machine name => its libraries, the oldest version first. */
    private array $bynames = [];

    /**
     * Read what is installed.
     */
    public function __construct() {
        global $DB;

        $this->libraries = $DB->get_records(
            'h5p_libraries',
            null,
            'id',
            'id, machinename, title, majorversion, minorversion, coremajor, coreminor, enabled'
        );
        foreach ($this->libraries as $library) {
            $this->bynames[$library->machinename][] = $library;
        }
        foreach ($this->bynames as &$libraries) {
            usort($libraries, self::compare(...));
        }
    }

    /**
     * Compare two versions of a library by number, so that 1.9 comes before 1.10.
     *
     * @param \stdClass $one A library.
     * @param \stdClass $two Another one.
     * @return int
     */
    private static function compare(\stdClass $one, \stdClass $two): int {
        return [(int) $one->majorversion, (int) $one->minorversion] <=> [(int) $two->majorversion, (int) $two->minorversion];
    }

    /**
     * Get a library.
     *
     * @param int $id Its id.
     * @return \stdClass|null
     */
    public function get(int $id): ?\stdClass {
        return $this->libraries[$id] ?? null;
    }

    /**
     * Get one version of a library.
     *
     * @param string $machinename The machine name.
     * @param int $major The major version.
     * @param int $minor The minor version.
     * @return \stdClass|null
     */
    public function find(string $machinename, int $major, int $minor): ?\stdClass {
        foreach ($this->bynames[$machinename] ?? [] as $library) {
            if ($library->majorversion == $major && $library->minorversion == $minor) {
                return $library;
            }
        }
        return null;
    }

    /**
     * The title of a content type, as its newest version gives it.
     *
     * @param string $machinename The machine name.
     * @return string Plain text. The machine name if nothing is installed.
     */
    public function get_title(string $machinename): string {
        $libraries = $this->bynames[$machinename] ?? [];
        return $libraries ? end($libraries)->title : $machinename;
    }

    /**
     * The newest installed version of a content type, whether it can be used or not.
     *
     * @param string $machinename The machine name.
     * @return \stdClass|null
     */
    public function get_newest(string $machinename): ?\stdClass {
        $libraries = $this->bynames[$machinename] ?? [];
        return $libraries ? end($libraries) : null;
    }

    /**
     * Whether a library is newer than a version.
     *
     * @param \stdClass $library The library.
     * @param int $major The major version.
     * @param int $minor The minor version.
     * @return bool
     */
    public static function is_newer(\stdClass $library, int $major, int $minor): bool {
        return [(int) $library->majorversion, (int) $library->minorversion] > [$major, $minor];
    }

    /**
     * The version of H5P that Moodle has.
     *
     * @return int[] The major and the minor version.
     */
    private static function get_core_version(): array {
        autoloader::register();
        // phpcs:ignore moodle.NamingConventions.ValidVariableName.VariableNameLowerCase -- The name is H5P's.
        $supported = \Moodle\H5PCore::$coreApi;
        return [(int) $supported['majorVersion'], (int) $supported['minorVersion']];
    }

    /**
     * Whether an item could be brought to this version.
     *
     * @param \stdClass $library The library.
     * @return bool
     */
    public static function is_usable(\stdClass $library): bool {
        return $library->enabled && [(int) $library->coremajor, (int) $library->coreminor] <= self::get_core_version();
    }

    /**
     * Whether a newer minor version of the same major version is installed and usable.
     *
     * @param string $machinename The machine name.
     * @param int $major The major version.
     * @param int $minor The minor version.
     * @return int|null The newest such minor version.
     */
    public function get_target(string $machinename, int $major, int $minor): ?int {
        $target = null;
        foreach ($this->bynames[$machinename] ?? [] as $library) {
            if ($library->majorversion == $major && $library->minorversion > $minor && self::is_usable($library)) {
                $target = (int) $library->minorversion;
            }
        }
        return $target;
    }

    /**
     * Work out the state of an item from the version it needs.
     *
     * @param string $machinename The machine name of its content type.
     * @param int $major Its major version.
     * @param int $minor Its minor version.
     * @param bool $isopened Whether Moodle has a working copy of the present file.
     * @return array The fields state, targetminor, newermajor, newerminor and typeoff.
     */
    public function get_state(string $machinename, int $major, int $minor, bool $isopened): array {
        $libraries = $this->bynames[$machinename] ?? [];
        $own = $this->find($machinename, $major, $minor);
        $isanyoff = (bool) array_filter($libraries, static fn($library) => !$library->enabled);
        $newer = null;
        foreach ($libraries as $library) {
            if ($library->majorversion > $major && self::is_usable($library)) {
                $newer = $library;
            }
        }
        $target = $this->get_target($machinename, $major, $minor);
        $newest = $this->get_newest($machinename);

        // Moodle judges a working copy by its own version. It refuses to unpack a file when any version is switched off.
        $isoff = $own && ($isopened ? !$own->enabled : $isanyoff);
        $state = match (true) {
            !$own => self::MISSING,
            $isoff => self::OFF,
            $target !== null => self::OLD,
            $newer !== null => self::NEWMAJOR,
            self::is_newer($newest, $major, $minor) => self::BLOCKED,
            default => self::CURRENT,
        };
        return [
            'state' => $state,
            'targetminor' => $target,
            'newermajor' => $newer ? (int) $newer->majorversion : null,
            'newerminor' => $newer ? (int) $newer->minorversion : null,
            'typeoff' => (int) $isanyoff,
        ];
    }

    /**
     * A value that changes when a content type is installed, removed or switched on or off, and when Moodle is upgraded.
     *
     * @return string
     */
    public function get_fingerprint(): string {
        global $CFG;

        $libraries = array_map(static fn($library) => [
            (int) $library->id,
            $library->machinename,
            (int) $library->majorversion,
            (int) $library->minorversion,
            (int) $library->coremajor,
            (int) $library->coreminor,
            (int) $library->enabled,
        ], array_values($this->libraries));
        return sha1(json_encode([(string) $CFG->version, self::get_core_version(), $libraries]));
    }
}
