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

use core\url;

/**
 * Names and addresses of the places in a part of the list.
 *
 * Everything is read in groups, so that a long list needs no more queries than a short one.
 *
 * @package    tool_hndcontentversions
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class names {
    /** @var \stdClass[] Contexts by id. */
    private array $contexts;

    /** @var \stdClass[] Courses by id. */
    private array $courses;

    /** @var \stdClass[] Items of the content bank by id. */
    private array $contents;

    /** @var \stdClass[] Course categories by id. */
    private array $categories;

    /** @var \stdClass[] Sections by id. */
    private array $sections;

    /** @var \stdClass[] Course modules by id, with the name of the activity. */
    private array $modules = [];

    /** @var \stdClass[] The sources of linked copies by pathnamehash. */
    private array $sources = [];

    /**
     * Read the names for some rows.
     *
     * @param \stdClass[] $rows Rows of the list.
     * @param bool $ishtml Whether the names are for a page. Otherwise they are plain text.
     */
    public function __construct(
        array $rows,
        /** @var bool Whether the names are for a page. */
        private readonly bool $ishtml = true,
    ) {
        global $DB;

        $hashes = array_filter(array_column($rows, 'sourcehash'));
        if ($hashes) {
            $sources = $DB->get_records_list(scan::FILES, 'pathnamehash', array_unique($hashes));
            $this->sources = array_column($sources, null, 'pathnamehash');
            $rows = array_merge($rows, $sources);
        }

        $this->contexts = $this->load('context', array_column($rows, 'contextid'), 'id, contextlevel, instanceid');
        $this->courses = $this->load('course', array_column($rows, 'courseid'), 'id, fullname');
        $bank = array_filter($rows, static fn($row) => $row->place === places::CONTENTBANK);
        $this->contents = $this->load('contentbank_content', array_column($bank, 'itemid'), 'id, name');
        $sections = array_filter($rows, static fn($row) => $row->component === 'course' && $row->filearea === 'section');
        $this->sections = $this->load('course_sections', array_column($sections, 'itemid'), 'id, section, name');
        $this->categories = $this->load('course_categories', $this->get_instances(CONTEXT_COURSECAT), 'id, name');
        $this->load_modules($this->get_instances(CONTEXT_MODULE));
    }

    /**
     * Read records by id.
     *
     * @param string $table The table.
     * @param array $ids The ids. Empty ones are left out.
     * @param string $fields The fields.
     * @return \stdClass[]
     */
    private function load(string $table, array $ids, string $fields): array {
        global $DB;

        $ids = array_unique(array_filter($ids));
        return $ids ? $DB->get_records_list($table, 'id', $ids, '', $fields) : [];
    }

    /**
     * What the contexts of one level belong to.
     *
     * @param int $level The level.
     * @return int[]
     */
    private function get_instances(int $level): array {
        return array_column(array_filter($this->contexts, static fn($context) => $context->contextlevel == $level), 'instanceid');
    }

    /**
     * Read activities with their names, with one query for each kind of activity.
     *
     * @param int[] $cmids Ids of course modules.
     */
    private function load_modules(array $cmids): void {
        global $DB;

        if (!$cmids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($cmids);
        $this->modules = $DB->get_records_sql(
            "SELECT cm.id, cm.instance, m.name AS modname
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module
              WHERE cm.id $insql",
            $params
        );
        $instances = [];
        foreach ($this->modules as $module) {
            $instances[$module->modname][] = $module->instance;
        }
        foreach ($instances as $modname => $ids) {
            $instances[$modname] = $this->load($modname, $ids, 'id, name');
        }
        foreach ($this->modules as $module) {
            $module->name = $instances[$module->modname][$module->instance]->name ?? null;
        }
    }

    /**
     * Prepare a name that a person typed.
     *
     * @param string $name The name.
     * @return string HTML for a page, or plain text.
     */
    private function format(string $name): string {
        // One context for all names. With the context of each course, Moodle would read the filters of each course.
        return format_string($name, true, ['context' => \context_system::instance(), 'escape' => $this->ishtml]);
    }

    /**
     * The activity that a row belongs to.
     *
     * @param \stdClass $row The row.
     * @return \stdClass|null Object with id, modname and name.
     */
    private function get_module(\stdClass $row): ?\stdClass {
        $context = $this->contexts[$row->contextid] ?? null;
        return $context && $context->contextlevel == CONTEXT_MODULE ? $this->modules[$context->instanceid] ?? null : null;
    }

    /**
     * The name of an item: that of the activity or of the entry in the content bank, otherwise that of the file.
     *
     * @param \stdClass $row The row.
     * @return string HTML for a page, or plain text.
     */
    public function get_item(\stdClass $row): string {
        $name = match ($row->place) {
            places::CONTENTBANK => $this->contents[$row->itemid]->name ?? null,
            places::ACTIVITY => $this->get_module($row)->name ?? null,
            default => null,
        };
        if ($name !== null) {
            return $this->format($name);
        }
        return $this->ishtml ? s($row->filename) : $row->filename;
    }

    /**
     * The name of the course, category or site that an item is in.
     *
     * @param \stdClass $row The row.
     * @return string HTML for a page, or plain text.
     */
    public function get_course(\stdClass $row): string {
        global $SITE;

        $context = $this->contexts[$row->contextid] ?? null;
        if (!$context) {
            return get_string('placegone', 'tool_hndcontentversions');
        }
        if ($row->courseid && isset($this->courses[$row->courseid])) {
            return $this->format($this->courses[$row->courseid]->fullname);
        }
        if ($context->contextlevel == CONTEXT_COURSECAT && isset($this->categories[$context->instanceid])) {
            return $this->format($this->categories[$context->instanceid]->name);
        }
        return $this->format($SITE->fullname);
    }

    /**
     * What kind of place an item is in, with the name of the page or section if there is one.
     *
     * @param \stdClass $row The row.
     * @return string HTML for a page, or plain text.
     */
    public function get_place(\stdClass $row): string {
        $kind = places::get_kind($row->component, $row->filearea);
        $place = get_string("kind_$kind", 'tool_hndcontentversions');
        $name = null;
        if ($kind === 'section' && isset($this->sections[$row->itemid])) {
            $section = $this->sections[$row->itemid];
            $name = (string) $section->name === '' ? (string) $section->section : $section->name;
        } else if ($row->place === places::TEXT) {
            $name = $this->get_module($row)->name ?? null;
        }
        if ($name === null) {
            return $place;
        }
        return get_string('placewithname', 'tool_hndcontentversions', ['place' => $place, 'name' => $this->format($name)]);
    }

    /**
     * The page where an item can be seen.
     *
     * @param \stdClass $row The row.
     * @return url|null
     */
    public function get_url(\stdClass $row): ?url {
        if ($row->place === places::CONTENTBANK) {
            return isset($this->contents[$row->itemid]) ? new url('/contentbank/view.php', ['id' => $row->itemid]) : null;
        }
        $module = $this->get_module($row);
        if ($module && !plugin_supports('mod', $module->modname, FEATURE_NO_VIEW_LINK, false)) {
            return new url("/mod/$module->modname/view.php", ['id' => $module->id]);
        }
        if (!$row->courseid || !isset($this->courses[$row->courseid])) {
            return null;
        }
        return new url('/course/view.php', ['id' => $row->courseid], $module ? "module-$module->id" : null);
    }

    /**
     * The name of the file that a linked copy belongs to.
     *
     * @param \stdClass $row The row of the linked copy.
     * @return string|null HTML for a page, or plain text. Null if that file is not in the list.
     */
    public function get_source(\stdClass $row): ?string {
        $source = $this->sources[$row->sourcehash] ?? null;
        return $source ? $this->get_item($source) : null;
    }
}
