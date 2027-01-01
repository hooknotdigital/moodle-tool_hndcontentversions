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
 * Knows which files are teaching content.
 *
 * Files in every other place are only counted, because they may belong to a learner.
 *
 * @package    tool_hndcontentversions
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class places {
    /** @var string The content bank. */
    public const CONTENTBANK = 'contentbank';

    /** @var string The H5P activity. */
    public const ACTIVITY = 'activity';

    /** @var string A text in a course. */
    public const TEXT = 'text';

    /** @var string[] All places, in the order of the filter. */
    public const ALL = [self::CONTENTBANK, self::ACTIVITY, self::TEXT];

    /** @var array Component and file area => place and what the area is called. */
    private const LISTED = [
        'contentbank/public' => [self::CONTENTBANK, 'contentbank'],
        'mod_h5pactivity/package' => [self::ACTIVITY, 'activity'],
        'mod_page/content' => [self::TEXT, 'page'],
        'mod_book/chapter' => [self::TEXT, 'book'],
        'mod_lesson/page_contents' => [self::TEXT, 'lesson'],
        'course/section' => [self::TEXT, 'section'],
        'course/summary' => [self::TEXT, 'summary'],
        'block_html/content' => [self::TEXT, 'block'],
    ];

    /** @var string[] Names of the kinds of area. */
    public const KINDS = ['contentbank', 'activity', 'page', 'book', 'lesson', 'section', 'summary', 'block', 'intro'];

    /**
     * Look up a file area.
     *
     * @param string $component The component of the file.
     * @param string $filearea Its file area.
     * @return array|null The place and the kind. Null if files there are not listed.
     */
    private static function find(string $component, string $filearea): ?array {
        if ($filearea === 'intro' && str_starts_with($component, 'mod_')) {
            return [self::TEXT, 'intro'];
        }
        return self::LISTED["$component/$filearea"] ?? null;
    }

    /**
     * The place of a file.
     *
     * @param string $component The component of the file.
     * @param string $filearea Its file area.
     * @return string|null Null if files there are not listed.
     */
    public static function get_place(string $component, string $filearea): ?string {
        return self::find($component, $filearea)[0] ?? null;
    }

    /**
     * What kind of area a listed file is in.
     *
     * @param string $component The component of the file.
     * @param string $filearea Its file area.
     * @return string One of KINDS.
     */
    public static function get_kind(string $component, string $filearea): string {
        return self::find($component, $filearea)[1];
    }

    /**
     * Whether a file is a copy that nobody would call content.
     *
     * @param string $component The component of the file.
     * @param string $filearea Its file area.
     * @return bool
     */
    public static function is_ignored(string $component, string $filearea): bool {
        return in_array($component, ['core_h5p', 'backup', 'tool_hndcontentversions'], true)
            || ($component === 'user' && $filearea === 'draft');
    }

    /**
     * Whether a context belongs to one person, such as a text block on a dashboard.
     *
     * @param \context $context The context.
     * @return bool
     */
    public static function is_personal(\context $context): bool {
        foreach ($context->get_parent_contexts(true) as $parent) {
            if ($parent->contextlevel == CONTEXT_USER) {
                return true;
            }
        }
        return false;
    }
}
