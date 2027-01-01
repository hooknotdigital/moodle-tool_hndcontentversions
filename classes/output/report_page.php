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

namespace tool_hndcontentversions\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use core\url;
use tool_hndcontentversions\local\limits;
use tool_hndcontentversions\local\names;
use tool_hndcontentversions\local\places;
use tool_hndcontentversions\local\report;
use tool_hndcontentversions\local\scan;
use tool_hndcontentversions\local\versions;
use tool_hndcontentversions\local\words;

/**
 * The page with all H5P items and what stands in the way of upgrading them.
 *
 * @package    tool_hndcontentversions
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_page implements renderable, templatable {
    /** @var array Parts of Moodle that are not plugins => the string with their name, and the component of that string. */
    private const PARTS = [
        'badges' => ['badges', 'badges'],
        'blog' => ['blogs', 'blog'],
        'calendar' => ['calendar', 'calendar'],
        'cohort' => ['cohorts', 'cohort'],
        'contentbank' => ['contentbank', 'contentbank'],
        'course' => ['courses', 'moodle'],
        'coursecat' => ['coursecategories', 'moodle'],
        'grade' => ['grades', 'moodle'],
        'grading' => ['gradingmanagement', 'grading'],
        'group' => ['groups', 'moodle'],
        'question' => ['questionbank', 'question'],
        'tag' => ['tags', 'tag'],
        'user' => ['privatefiles', 'moodle'],
    ];

    /** @var versions What is installed. */
    private versions $versions;

    /**
     * Set what the page shows.
     *
     * @param array $filters The filters: type, state, place and name.
     * @param int $page Which page of the list, from 0.
     */
    public function __construct(
        /** @var array The filters: type, state, place and name. */
        private readonly array $filters,
        /** @var int Which page of the list, from 0. */
        private readonly int $page,
    ) {
        $this->versions = new versions();
    }

    /**
     * The address of the page.
     *
     * @param array $params Parameters of the address.
     * @return url
     */
    public static function get_page_url(array $params = []): url {
        return new url('/admin/tool/hndcontentversions/index.php', $params);
    }

    #[\Override]
    public function export_for_template(renderer_base $output) {
        global $CFG;

        $newest = scan::get_newest();
        $done = scan::get_newest(scan::DONE);
        return [
            'action' => self::get_page_url()->out(false),
            'sesskey' => sesskey(),
            'isfault' => $done && $done->fault,
            'progress' => $this->get_progress($newest, $done),
            'isoutdated' => $done && scan::is_outdated($done, $this->versions),
            'list' => $done ? $this->get_list($done, $output) : null,
            // From Moodle 5.0 on the old class draws an arrow that is dark on dark, and on top of the words from right to left.
            'selectclass' => $CFG->branch < 500 ? 'custom-select' : 'form-select',
        ];
    }

    /**
     * What the page says about the check itself, and which button it offers.
     *
     * @param \stdClass|null $newest The newest check.
     * @param \stdClass|null $done The newest check that reached the end.
     * @return array
     */
    private function get_progress(?\stdClass $newest, ?\stdClass $done): array {
        $progress = [
            'intro' => !$newest,
            'lines' => [],
            'refreshurl' => null,
            'start' => get_string($done ? 'checkagain' : 'checkstart', 'tool_hndcontentversions'),
            'canstop' => false,
        ];
        if ($done) {
            $progress['lines'][] = get_string('checkedon', 'tool_hndcontentversions', words::moment($done->timefinished));
        }
        if (!$newest || $newest->status === scan::DONE) {
            return $progress;
        }
        if ($newest->status === scan::STOPPED) {
            $progress['lines'][] = get_string($done ? 'checkstoppedlist' : 'checkstopped', 'tool_hndcontentversions');
            return $progress;
        }
        if (scan::is_stalled($newest)) {
            $progress['lines'][] = get_string('checkstalled', 'tool_hndcontentversions');
            $progress['start'] = get_string('checkstart', 'tool_hndcontentversions');
            return $progress;
        }

        $progress['start'] = null;
        $progress['canstop'] = true;
        $progress['refreshurl'] = self::get_page_url($this->filters)->out(false);
        if ($newest->status === scan::RUNNING) {
            $progress['lines'][] = get_string(
                'checking',
                'tool_hndcontentversions',
                words::number((int) floor(100 * $newest->lastfileid / max(1, $newest->maxfileid)))
            );
        } else if (scan::now() - $newest->timecreated > limits::WAITTOOLONG) {
            $progress['lines'][] = get_string('checkneedscron', 'tool_hndcontentversions');
        } else {
            $progress['lines'][] = get_string('checkwaiting', 'tool_hndcontentversions');
        }
        return $progress;
    }

    /**
     * Everything about the items that were found.
     *
     * @param \stdClass $done The check that found them.
     * @param renderer_base $output What draws the page.
     * @return array
     */
    private function get_list(\stdClass $done, renderer_base $output): array {
        $report = new report($this->filters);
        $count = $report->count();
        $totals = report::get_totals();
        $types = report::get_types();
        // The list may have become shorter since somebody kept the address of a page.
        $page = min($this->page, max(0, (int) ceil($count / limits::PERPAGE) - 1));
        $rows = $report->get_rows($page * limits::PERPAGE, limits::PERPAGE);
        $names = new names($rows);
        return [
            'hasitems' => array_sum($totals) > 0,
            // Without the script of a content type nobody can tell what saving does here. The warning covers the bad case.
            'issavingsafe' => $done->fault !== null && !$done->fault,
            'totals' => array_map(static fn($group, $total) => [
                'text' => words::counted("total_$group", $total),
                'url' => self::get_page_url(['state' => $group])->out(false),
            ], array_keys($totals), $totals),
            'types' => $this->get_types($types),
            'filter' => $this->get_filter_form($types),
            'count' => words::counted('itemcount', $count),
            'hasrows' => $count > 0,
            'isfirstview' => $report->is_first_view(),
            'noteshelp' => $output->help_icon('colnotes', 'tool_hndcontentversions'),
            'rows' => array_map(fn($row) => $this->get_row($row, $names), array_values($rows)),
            'paging' => $output->paging_bar($count, $page, limits::PERPAGE, self::get_page_url($this->filters)),
            'download' => $count ? $output->download_dataformat_selector(
                get_string('downloadlist', 'tool_hndcontentversions'),
                self::get_page_url()->out(false),
                'dataformat',
                $this->filters
            ) : '',
            'elsewhere' => $this->get_elsewhere($done),
            'older' => $this->get_older_plugin($done),
        ];
    }

    /**
     * The table of content types.
     *
     * @param \stdClass[] $types What the report gave.
     * @return array
     */
    private function get_types(array $types): array {
        $rows = [];
        foreach ($types as $type) {
            $rows[] = [
                'name' => $this->versions->get_title($type->machinename),
                'old' => words::number($type->olditems),
                'newest' => $this->describe_newest($type->machinename),
                'items' => words::number($type->items),
                'url' => self::get_page_url([
                    'type' => $type->machinename,
                    'state' => $type->olditems > 0 ? report::OLD : report::ALL,
                ])->out(false),
            ];
        }
        return $rows;
    }

    /**
     * The newest installed version of a content type, and why Moodle cannot use it if that is so.
     *
     * @param string $machinename The machine name.
     * @return string
     */
    private function describe_newest(string $machinename): string {
        $newest = $this->versions->get_newest($machinename);
        if (!$newest) {
            return get_string('notinstalled', 'tool_hndcontentversions');
        }
        $version = "$newest->majorversion.$newest->minorversion";
        if (versions::is_usable($newest)) {
            return $version;
        }
        return get_string($newest->enabled ? 'newesttoonew' : 'newestoff', 'tool_hndcontentversions', $version);
    }

    /**
     * The form with the filters.
     *
     * @param \stdClass[] $types What the report gave.
     * @return array
     */
    private function get_filter_form(array $types): array {
        $all = [report::ALL => get_string('all')];
        $titles = array_map(fn($type) => $this->versions->get_title($type->machinename), $types);
        \core_collator::asort($titles);
        $groups = array_combine(report::GROUPS, array_map(
            static fn($group) => get_string("group_$group", 'tool_hndcontentversions'),
            report::GROUPS
        ));
        $places = array_combine(places::ALL, array_map(
            static fn($place) => get_string("place_$place", 'tool_hndcontentversions'),
            places::ALL
        ));
        return [
            'clearurl' => self::get_page_url(['state' => report::ALL])->out(false),
            'name' => $this->filters['name'],
            'types' => $this->get_options($all + $titles, 'type'),
            'states' => $this->get_options($groups + $all, 'state'),
            'places' => $this->get_options($all + $places, 'place'),
        ];
    }

    /**
     * The options of a list.
     *
     * @param array $options Value => plain text.
     * @param string $filter Which filter it is.
     * @return array
     */
    private function get_options(array $options, string $filter): array {
        return array_map(fn($value, $text) => [
            'value' => $value,
            'text' => $text,
            'selected' => (string) $value === $this->filters[$filter],
        ], array_keys($options), $options);
    }

    /**
     * One item in the list.
     *
     * @param \stdClass $row The row.
     * @param names $names The names of the places.
     * @return array
     */
    private function get_row(\stdClass $row, names $names): array {
        $url = $names->get_url($row);
        $notes = $this->get_notes($row, $names);
        return [
            'name' => $names->get_item($row),
            'where' => get_string('coursewithplace', 'tool_hndcontentversions', [
                'course' => $names->get_course($row),
                'place' => $names->get_place($row),
            ]),
            'url' => $url ? $url->out(false) : null,
            'type' => $row->machinename === null
                ? get_string('notknown', 'tool_hndcontentversions')
                : $this->versions->get_title($row->machinename),
            'version' => $this->describe_version($row),
            'hasnotes' => (bool) $notes,
            'notes' => $notes,
        ];
    }

    /**
     * Say which version an item needs and what that means.
     *
     * @param \stdClass $row The row.
     * @return string
     */
    private function describe_version(\stdClass $row): string {
        $a = [
            'version' => "$row->major.$row->minor",
            'target' => "$row->major.$row->targetminor",
            'newer' => "$row->newermajor.$row->newerminor",
        ];
        $newest = $row->machinename === null ? null : $this->versions->get_newest($row->machinename);
        // The content types may have changed since the check.
        $isnewer = $newest && versions::is_newer($newest, (int) $row->major, (int) $row->minor);
        $a['newest'] = $newest ? "$newest->majorversion.$newest->minorversion" : '';
        $lines = [];
        switch ($row->state) {
            case versions::CURRENT:
                return $a['version'];
            case versions::OLD:
                $lines[] = get_string('state_old', 'tool_hndcontentversions', $a);
                if ($row->newermajor !== null) {
                    $lines[] = get_string('state_newmajor', 'tool_hndcontentversions', $a);
                }
                break;
            case versions::NEWMAJOR:
                $lines[] = get_string('state_version', 'tool_hndcontentversions', $a);
                $lines[] = get_string('state_newmajor', 'tool_hndcontentversions', $a);
                break;
            case versions::BLOCKED:
                $lines[] = get_string('state_version', 'tool_hndcontentversions', $a);
                if ($isnewer && !versions::is_usable($newest)) {
                    $lines[] = get_string($newest->enabled ? 'state_toonew' : 'state_neweroff', 'tool_hndcontentversions', $a);
                }
                break;
            case versions::MISSING:
                if ($row->opened == 1) {
                    // The version is that of the working copy, which went with the content type. The file may need another.
                    return get_string('state_removed', 'tool_hndcontentversions', $a);
                }
                $lines[] = get_string('state_missing', 'tool_hndcontentversions', $a);
                // Moodle refuses the file as long as any version of the type is off.
                if (!$row->typeoff) {
                    $lines[] = get_string('state_brings', 'tool_hndcontentversions');
                    if ($isnewer) {
                        $lines[] = get_string('state_attaches', 'tool_hndcontentversions', $a);
                    }
                }
                break;
            case versions::OFF:
                $lines[] = get_string('state_version', 'tool_hndcontentversions', $a);
                $lines[] = get_string($row->opened == 1 ? 'state_off' : 'state_offunopened', 'tool_hndcontentversions');
                break;
            case versions::TOOBIG:
                return get_string('state_toobig', 'tool_hndcontentversions', display_size(limits::PACKAGESIZE, 0));
            default:
                return get_string('state_unreadable', 'tool_hndcontentversions');
        }
        return implode(' ', $lines);
    }

    /**
     * What else there is to know about an item, the most important first.
     *
     * @param \stdClass $row The row.
     * @param names $names The names of the places.
     * @return string[] HTML.
     */
    private function get_notes(\stdClass $row, names $names): array {
        $notes = [];
        if ($row->hiddenparts > 0) {
            $notes[] = words::counted('note_hidden', $row->hiddenparts);
        } else if ($row->hiddenparts === null && $row->state === versions::OLD && $row->opened == 1) {
            $notes[] = get_string($row->nestedtried ? 'note_notcounted' : 'note_notcountedyet', 'tool_hndcontentversions');
        }
        if ($row->unfinished > 0) {
            $notes[] = words::counted('note_unfinished', $row->unfinished);
        }
        if ($row->aliases > 0) {
            $notes[] = words::counted('note_usedin', $row->aliases);
        }
        if ($row->linked) {
            $source = $names->get_source($row);
            $notes[] = $source === null
                ? get_string('note_linkedelsewhere', 'tool_hndcontentversions')
                : get_string('note_linked', 'tool_hndcontentversions', $source);
        }
        if (!in_array($row->state, [versions::UNREADABLE, versions::TOOBIG], true) && $row->opened != 1) {
            $notes[] = get_string($row->opened == 2 ? 'note_changed' : 'note_unopened', 'tool_hndcontentversions');
        }
        if ($row->duplicates) {
            $notes[] = get_string('note_duplicates', 'tool_hndcontentversions');
        }
        if ($row->typeoff && $row->opened == 1 && $row->state !== versions::OFF) {
            $notes[] = get_string('note_typeoff', 'tool_hndcontentversions');
        }
        if ($row->nestedold > 0) {
            $notes[] = words::counted('note_nested', $row->nestedold);
        }
        if ($row->attempts > 0) {
            $notes[] = words::counted('note_attempts', $row->attempts);
        }
        return $notes;
    }

    /**
     * The files that are only counted.
     *
     * @param \stdClass $done The check.
     * @return array
     */
    private function get_elsewhere(\stdClass $done): array {
        $places = [];
        foreach (json_decode($done->elsewhere ?? '', true) ?: [] as $component => $count) {
            if (isset(self::PARTS[$component])) {
                $name = get_string(...self::PARTS[$component]);
            } else if (get_string_manager()->string_exists('pluginname', $component)) {
                $name = get_string('pluginname', $component);
            } else {
                $name = $component;
            }
            $places[] = ['name' => $name, 'count' => words::number($count)];
        }
        \core_collator::asort_array_of_arrays_by_key($places, 'name');
        return array_values($places);
    }

    /**
     * What to say about items of the older H5P plugin.
     *
     * @param \stdClass $done The check.
     * @return array|null Null if there are none.
     */
    private function get_older_plugin(\stdClass $done): ?array {
        global $CFG;

        if (!$done->hvpitems) {
            return null;
        }
        $page = '/mod/hvp/library_list.php';
        return [
            'text' => words::counted('olderplugin', $done->hvpitems),
            'url' => file_exists($CFG->dirroot . $page) ? (new url($page))->out(false) : null,
        ];
    }

    /**
     * The columns of the downloaded list.
     *
     * @return array Key => heading.
     */
    public static function get_download_columns(): array {
        $columns = ['type', 'machinename', 'filename', 'item', 'courseid', 'course', 'place', 'version', 'newest', 'state',
            'opened', 'hiddenparts', 'unfinished', 'linked', 'aliases', 'attempts', 'nestedold', 'filesize', 'timechecked'];
        $headings = array_map(static fn($column) => get_string("download_$column", 'tool_hndcontentversions'), $columns);
        return array_combine($columns, $headings);
    }

    /**
     * Turn an item into a row of the downloaded list.
     *
     * @param \stdClass $item Object with file and names, as the report gives it.
     * @param bool $ishtml Whether the format takes cells as HTML, as the web page and the PDF do.
     * @return array
     */
    public function get_download_row(\stdClass $item, bool $ishtml = false): array {
        $row = $item->file;
        $notknown = get_string('notknown', 'tool_hndcontentversions');
        $hasversion = $row->machinename !== null;
        // The database gives numbers as text. JSON keeps the difference, and so do the spreadsheets of some Moodle versions.
        $number = static fn($value) => $value === null ? null : (int) $value;
        $cells = [
            'type' => $hasversion ? $this->versions->get_title($row->machinename) : $notknown,
            'machinename' => $row->machinename ?? $notknown,
            'filename' => $row->filename,
            'item' => $item->names->get_item($row),
            'courseid' => $number($row->courseid),
            'course' => $item->names->get_course($row),
            'place' => $item->names->get_place($row),
            'version' => $hasversion ? "$row->major.$row->minor" : $notknown,
            'newest' => $hasversion ? $this->describe_newest($row->machinename) : $notknown,
            'state' => get_string("statename_$row->state", 'tool_hndcontentversions'),
            'opened' => get_string("opened_$row->opened", 'tool_hndcontentversions'),
            'hiddenparts' => $number($row->hiddenparts) ?? $notknown,
            'unfinished' => $number($row->unfinished),
            'linked' => get_string($row->linked ? 'yes' : 'no'),
            'aliases' => $number($row->aliases),
            'attempts' => $number($row->attempts),
            'nestedold' => $number($row->nestedold) ?? $notknown,
            'filesize' => $number($row->filesize),
            'timechecked' => words::moment($row->timechecked),
        ];
        if (!$ishtml) {
            return $cells;
        }
        // Moodle's PDF leaves a cell empty that holds only the digit 0, so the digit is written as an entity.
        return array_map(static fn($cell) => $cell === 0 ? '&#48;' : s($cell), $cells);
    }
}
