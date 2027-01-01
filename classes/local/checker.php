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
 * Walks through the files of the site and notes the H5P content.
 *
 * It works in slices. Before each item it notes which one it has in hand. If the process dies there, for example because
 * the memory ran out, the next slice marks that item as unreadable and goes past it.
 *
 * Only the tables of this tool are written.
 *
 * @package    tool_hndcontentversions
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class checker {
    /** @var \stdClass|null The check. Null if it no longer exists. */
    private ?\stdClass $scan;

    /** @var array Component => number of files that are only counted. */
    private array $elsewhere;

    /** @var versions What is installed. */
    private versions $versions;

    /**
     * Prepare a slice.
     *
     * @param int $scanid Which check.
     * @param int $seconds After how many seconds the slice ends.
     * @param int $items After how many items the slice ends.
     */
    public function __construct(
        /** @var int Which check. */
        private readonly int $scanid,
        /** @var int After how many seconds the slice ends. */
        private readonly int $seconds = limits::SLICESECONDS,
        /** @var int After how many items the slice ends. */
        private readonly int $items = limits::SLICEITEMS,
    ) {
        global $DB;

        $this->scan = $DB->get_record(scan::TABLE, ['id' => $scanid]) ?: null;
        $this->elsewhere = json_decode($this->scan->elsewhere ?? '', true) ?: [];
        $this->versions = new versions();
    }

    /**
     * Do one slice.
     *
     * @return bool Whether another slice is needed.
     */
    public function run(): bool {
        global $DB;

        if (!$this->scan || !scan::is_active($this->scan)) {
            return false;
        }
        raise_memory_limit(MEMORY_EXTRA);
        $this->pass_stuck_item();
        $this->save_place();
        $DB->set_field(scan::TABLE, 'status', scan::RUNNING, ['id' => $this->scanid, 'status' => scan::WAITING]);

        $end = scan::now() + $this->seconds;
        $left = $this->items;
        $iscleared = false;
        while (true) {
            if ($this->scan->lastfileid >= $this->scan->maxfileid && !$this->take_in_new_files()) {
                if ($iscleared) {
                    break;
                }
                // A file that is stored again at this very moment loses its row. So the walk looks for new files once more.
                $this->remove_gone_files();
                $iscleared = true;
                continue;
            }
            $to = min($this->scan->lastfileid + limits::IDS, $this->scan->maxfileid);
            $files = $this->get_files($to);
            foreach ($files as $file) {
                if ($this->is_only_counted($file)) {
                    $this->scan->lastfileid = $file->id;
                    continue;
                }
                if ($left-- <= 0 || scan::now() >= $end) {
                    $this->save_place();
                    return $this->is_wanted();
                }
                $this->save_place($file->id);
                if (!$this->is_wanted()) {
                    return false;
                }
                $this->check($file);
                $this->scan->lastfileid = $file->id;
                $this->scan->items++;
                $this->save_place();
            }
            if (count($files) < limits::BATCH) {
                $this->scan->lastfileid = $to;
            }
            $this->save_place();
            if (!$this->is_wanted()) {
                return false;
            }
            if (scan::now() >= $end) {
                return true;
            }
        }
        $this->finish();
        return false;
    }

    /**
     * Go on to the files that were stored since the check began.
     *
     * Moodle stores the file of an activity again, with a new id, each time somebody saves the settings.
     *
     * @return bool Whether there are any.
     */
    private function take_in_new_files(): bool {
        global $DB;

        $maxfileid = (int) $DB->get_field_sql('SELECT MAX(id) FROM {files}');
        if ($maxfileid <= $this->scan->maxfileid) {
            return false;
        }
        $this->scan->maxfileid = $maxfileid;
        $DB->set_field(scan::TABLE, 'maxfileid', $maxfileid, ['id' => $this->scanid]);
        return true;
    }

    /**
     * Get the next H5P files.
     *
     * @param int $to The last id to look at.
     * @return \stdClass[]
     */
    private function get_files(int $to): array {
        global $DB;

        // The reference is in a table of its own. Without it, a linked copy looks like any other file.
        return $DB->get_records_sql(
            'SELECT f.id, f.pathnamehash, f.contenthash, f.contextid, f.component, f.filearea, f.itemid, f.filename, f.filesize,
                    f.referencefileid, r.repositoryid, r.reference
               FROM {files} f
          LEFT JOIN {files_reference} r ON r.id = f.referencefileid
              WHERE f.id > :last AND f.id <= :to AND ' . $DB->sql_like('f.filename', ':name', false) . '
           ORDER BY f.id',
            ['last' => $this->scan->lastfileid, 'to' => $to, 'name' => '%.h5p'],
            0,
            limits::BATCH
        );
    }

    /**
     * Whether a file is not listed. It is counted for its component, unless it is only a working copy.
     *
     * @param \stdClass $file The file.
     * @return bool
     */
    private function is_only_counted(\stdClass $file): bool {
        if (places::is_ignored($file->component, $file->filearea)) {
            return true;
        }
        if (places::get_place($file->component, $file->filearea) !== null) {
            $context = \context::instance_by_id($file->contextid, IGNORE_MISSING);
            if ($context && !places::is_personal($context)) {
                return false;
            }
        }
        $this->elsewhere[$file->component] = ($this->elsewhere[$file->component] ?? 0) + 1;
        return true;
    }

    /**
     * Whether nobody stopped the check.
     *
     * @return bool
     */
    private function is_wanted(): bool {
        global $DB;

        return $DB->record_exists(scan::TABLE, ['id' => $this->scanid, 'status' => scan::RUNNING]);
    }

    /**
     * Store how far the check is. The state is left alone, because somebody may have pressed Stop.
     *
     * @param int $workingfileid The file that is about to be checked, or 0.
     */
    private function save_place(int $workingfileid = 0): void {
        global $DB;

        $DB->update_record(scan::TABLE, [
            'id' => $this->scanid,
            'lastfileid' => $this->scan->lastfileid,
            'workingfileid' => $workingfileid,
            'items' => $this->scan->items,
            'elsewhere' => json_encode($this->elsewhere),
            'timeprogress' => scan::now(),
        ]);
    }

    /**
     * If the slice before this one died inside an item, note that item as unreadable and go past it.
     */
    private function pass_stuck_item(): void {
        global $DB;

        if (!$this->scan->workingfileid) {
            return;
        }
        $file = $DB->get_record('files', ['id' => $this->scan->workingfileid]);
        if ($file) {
            mtrace("The last slice ended inside file record $file->id. It is passed over.");
            $this->save_row($this->make_row($file));
            $this->scan->items++;
        }
        $this->scan->lastfileid = $this->scan->workingfileid;
    }

    /**
     * Check one file and store what was found. Nothing that is wrong with one file ends the check.
     *
     * @param \stdClass $file The file with its reference.
     */
    private function check(\stdClass $file): void {
        try {
            $row = $this->examine($file);
        } catch (\Throwable $error) {
            // The message could hold something private. The kind of error is enough to go on.
            mtrace("File record $file->id could not be read: " . get_class($error));
            $row = $this->make_row($file);
        }
        if ($row) {
            $this->save_row($row);
        }
    }

    /**
     * Start a row for a file, as if it could not be read.
     *
     * @param \stdClass $file The file.
     * @return \stdClass
     */
    private function make_row(\stdClass $file): \stdClass {
        $context = \context::instance_by_id($file->contextid, IGNORE_MISSING);
        $coursecontext = $context ? $context->get_course_context(false) : false;
        return (object) [
            'scanid' => $this->scanid,
            'pathnamehash' => $file->pathnamehash,
            'contenthash' => $file->contenthash,
            'contextid' => $file->contextid,
            'courseid' => $coursecontext ? $coursecontext->instanceid : null,
            'component' => $file->component,
            'filearea' => $file->filearea,
            'itemid' => $file->itemid,
            'filename' => $file->filename,
            'filesize' => $file->filesize,
            'place' => places::get_place($file->component, $file->filearea),
            'state' => versions::UNREADABLE,
            'linked' => (int) !empty($file->referencefileid),
            'sourcehash' => null,
            'opened' => 0,
            'duplicates' => 0,
            'typeoff' => 0,
            'machinename' => null,
            'major' => null,
            'minor' => null,
            'targetminor' => null,
            'newermajor' => null,
            'newerminor' => null,
            'nestedold' => null,
            'hiddenparts' => null,
            'nestedtried' => 0,
            'unfinished' => 0,
            'attempts' => 0,
            'aliases' => 0,
            'timechecked' => scan::now(),
        ];
    }

    /**
     * Store a row in the place of an older one for the same file.
     *
     * @param \stdClass $row The row.
     */
    private function save_row(\stdClass $row): void {
        global $DB;

        $id = $DB->get_field(scan::FILES, 'id', ['pathnamehash' => $row->pathnamehash]);
        if ($id) {
            $row->id = $id;
            $DB->update_record(scan::FILES, $row);
        } else {
            $DB->insert_record(scan::FILES, $row);
        }
    }

    /**
     * Find out everything about a file.
     *
     * @param \stdClass $file The file with its reference.
     * @return \stdClass|null The row. Null if the file is gone.
     */
    private function examine(\stdClass $file): ?\stdClass {
        global $DB;

        $row = $this->make_row($file);
        if ($row->linked) {
            $row->sourcehash = $this->find_source($file);
            if ($row->sourcehash === null) {
                // It is kept on another website. Reading it would send a request there.
                return $row;
            }
        }
        // The source is read in place of a linked copy, because reading the copy could make Moodle write to its record.
        $stored = get_file_storage()->get_file_by_hash($row->sourcehash ?? $row->pathnamehash);
        if (!$stored && !$row->linked) {
            return null;
        }

        $copy = $this->find_working_copy($row);
        $library = $copy ? $this->versions->get($copy->mainlibraryid) : null;
        if ($library) {
            $needed = (object) [
                'machinename' => $library->machinename,
                'major' => (int) $library->majorversion,
                'minor' => (int) $library->minorversion,
            ];
        } else {
            // A copy whose content type is gone cannot be shown, so it counts as none.
            $row->opened = $copy ? 0 : $row->opened;
            $needed = $this->read_package($row, $stored ?: null);
        }
        if ($needed) {
            $row->machinename = $needed->machinename;
            $row->major = $needed->major;
            $row->minor = $needed->minor;
            $state = $this->versions->get_state($needed->machinename, $needed->major, $needed->minor, $row->opened === 1);
            $row = (object) ($state + (array) $row);
        }
        if ($library && $row->state === versions::OLD) {
            // Data over the limit counts as tried. Another check would not get further.
            $row->nestedtried = 1;
            if ($copy->contentlength <= limits::CONTENTSIZE) {
                $row = (object) ($this->count_nested($row, $copy->id, $file->id) + (array) $row);
            }
        }

        $aliases = $row->linked ? [] : get_file_storage()->get_references_by_storedfile($stored);
        $row->aliases = count($aliases);
        $row->unfinished = $this->count_unfinished($row, $aliases);
        $row->attempts = $this->count_attempts($row);
        return $row;
    }

    /**
     * Count the nested items of an opened item. If that fails, everything else about the item is still true.
     *
     * @param \stdClass $row The row.
     * @param int $copyid The working copy.
     * @param int $fileid The file record, for the log.
     * @return array The fields hiddenparts and nestedold. Empty if they could not be counted.
     */
    private function count_nested(\stdClass $row, int $copyid, int $fileid): array {
        global $DB;

        $json = (string) $DB->get_field('h5p', 'jsoncontent', ['id' => $copyid]);
        try {
            return nested::count("$row->machinename $row->major.$row->minor", $json, $this->versions) ?? [];
        } catch (\Throwable $error) {
            // Moodle's validator stops at data of an unexpected kind, and at an accepted type that is not installed.
            mtrace("Nested items of file record $fileid could not be counted: " . get_class($error));
            return [];
        }
    }

    /**
     * Find the file that a linked copy points to.
     *
     * @param \stdClass $file The linked copy.
     * @return string|null The pathnamehash of the source. Null if the source is not a file of this Moodle.
     */
    private function find_source(\stdClass $file): ?string {
        global $CFG;

        require_once($CFG->dirroot . '/repository/lib.php');
        $repository = \repository::get_repository_by_id($file->repositoryid, \context_system::instance());
        if (!$repository->has_moodle_files()) {
            return null;
        }
        $source = \file_storage::unpack_reference($file->reference, true);
        return \file_storage::get_pathname_hash(
            $source['contextid'],
            $source['component'],
            $source['filearea'],
            $source['itemid'],
            $source['filepath'],
            $source['filename']
        );
    }

    /**
     * Find the unpacked copy that Moodle shows, and note on the row whether it suits the file.
     *
     * @param \stdClass $row The row. Its fields opened and duplicates are set.
     * @return \stdClass|null Object with id, mainlibraryid and contentlength. Null if the file was never opened or changed since.
     */
    private function find_working_copy(\stdClass $row): ?\stdClass {
        global $DB;

        $copies = $DB->get_records_select(
            'h5p',
            'pathnamehash = :pathnamehash',
            ['pathnamehash' => $row->pathnamehash],
            'id',
            'id, contenthash, mainlibraryid, ' . $DB->sql_length('jsoncontent') . ' AS contentlength'
        );
        $row->duplicates = (int) (count($copies) > 1);
        foreach ($copies as $copy) {
            if ($copy->contenthash === $row->contenthash) {
                $row->opened = 1;
                return $copy;
            }
        }
        $row->opened = $copies ? 2 : 0;
        return null;
    }

    /**
     * Read the version out of the file, or take it from the last check if it was read then and the file is still the same.
     *
     * @param \stdClass $row The row. Its state is set if the file is too large.
     * @param \stored_file|null $stored The file. Null if the source of a linked copy is gone.
     * @return \stdClass|null Object with machinename, major and minor.
     */
    private function read_package(\stdClass $row, ?\stored_file $stored): ?\stdClass {
        global $DB;

        $fields = 'contenthash, opened, machinename, major, minor';
        $known = $DB->get_record(scan::FILES, ['pathnamehash' => $row->pathnamehash], $fields);
        // The version of an opened item came from Moodle's working copy. The file may need another one.
        $isread = $known && $known->machinename !== null && $known->opened != 1;
        if ($isread && $known->contenthash === $row->contenthash) {
            return (object) [
                'machinename' => $known->machinename,
                'major' => (int) $known->major,
                'minor' => (int) $known->minor,
            ];
        }
        if ($row->filesize > limits::PACKAGESIZE) {
            $row->state = versions::TOOBIG;
            return null;
        }
        return $stored ? package::read($stored) : null;
    }

    /**
     * Count the people whose progress Moodle has saved, in an item and its linked copies.
     *
     * Moodle also saves the progress of somebody who only opened the item, so this is not the number of unfinished tries.
     *
     * @param \stdClass $row The row.
     * @param \stored_file[] $aliases The linked copies.
     * @return int
     */
    private function count_unfinished(\stdClass $row, array $aliases): int {
        global $DB;

        // Moodle saves progress by context, and only for the package of an activity. A file in its description has none.
        $contextids = $row->place === places::ACTIVITY ? [$row->contextid] : [];
        foreach ($aliases as $alias) {
            if (places::get_place($alias->get_component(), $alias->get_filearea()) === places::ACTIVITY) {
                $contextids[] = $alias->get_contextid();
            }
        }
        if (!$contextids) {
            return 0;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_unique($contextids), SQL_PARAMS_NAMED, 'context');
        // Progress that came with a restored course is called "restored" until the person comes back.
        return $DB->count_records_sql(
            "SELECT COUNT(DISTINCT userid)
               FROM {xapi_states}
              WHERE component = :component AND itemid $insql AND stateid IN (:saved, :restored) AND statedata IS NOT NULL",
            $params + ['component' => 'mod_h5pactivity', 'saved' => 'state', 'restored' => 'restored']
        );
    }

    /**
     * Count the attempts at an H5P activity.
     *
     * @param \stdClass $row The row.
     * @return int
     */
    private function count_attempts(\stdClass $row): int {
        global $DB;

        if ($row->place !== places::ACTIVITY || !$DB->get_manager()->table_exists('h5pactivity_attempts')) {
            return 0;
        }
        return $DB->count_records_sql(
            "SELECT COUNT(a.id)
               FROM {h5pactivity_attempts} a
               JOIN {course_modules} cm ON cm.instance = a.h5pactivityid
               JOIN {modules} m ON m.id = cm.module AND m.name = 'h5pactivity'
               JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :level
              WHERE ctx.id = :contextid",
            ['level' => CONTEXT_MODULE, 'contextid' => $row->contextid]
        );
    }

    /**
     * Take the files out of the list that are gone, also those that were deleted after this check had passed them.
     */
    private function remove_gone_files(): void {
        global $DB;

        $DB->delete_records_select(
            scan::FILES,
            'NOT EXISTS (
                SELECT 1
                  FROM {files} f
                  JOIN {context} ctx ON ctx.id = f.contextid
                 WHERE f.pathnamehash = {' . scan::FILES . '}.pathnamehash)'
        );
    }

    /**
     * Close the check.
     */
    private function finish(): void {
        global $DB;

        $hvpitems = $DB->get_manager()->table_exists('hvp') ? $DB->count_records('hvp') : null;
        $DB->update_record(scan::TABLE, [
            'id' => $this->scanid,
            'hvpitems' => $hvpitems,
            'timefinished' => scan::now(),
        ]);
        $DB->set_field(scan::TABLE, 'status', scan::DONE, ['id' => $this->scanid, 'status' => scan::RUNNING]);
        if (!$DB->record_exists(scan::TABLE, ['id' => $this->scanid, 'status' => scan::DONE])) {
            return;
        }
        $DB->delete_records_select(scan::TABLE, 'id < :scanid', ['scanid' => $this->scanid]);

        // Content types may have changed between two slices. This gives all rows the same view of them, and looks for the fault.
        scan::refresh();
    }
}
