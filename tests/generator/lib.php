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

/**
 * Makes content types and H5P items for tests.
 *
 * The packages are made up here. They hold only what Moodle and the tool read from them.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_hndcontentversions_generator extends component_generator_base {
    /**
     * Install a content type without its files.
     *
     * @param array|stdClass $record Has name and version ("1.2"), and optionally title, enabled, semantics and needs (the
     *                               version of H5P that it needs).
     * @return stdClass The library.
     */
    public function create_library(array|stdClass $record): stdClass {
        global $DB;

        $record = (array) $record + ['title' => $record['name'], 'enabled' => 1, 'semantics' => '[]', 'needs' => '1.0'];
        [$major, $minor] = explode('.', $record['version']);
        $library = $this->datagenerator->get_plugin_generator('core_h5p')->create_library_record(
            $record['name'],
            $record['title'],
            (int) $major,
            (int) $minor,
            1,
            $record['semantics'],
            null,
            null,
            null,
            (bool) $record['enabled']
        );
        [$library->coremajor, $library->coreminor] = explode('.', $record['needs']);
        $DB->update_record('h5p_libraries', $library);
        return $library;
    }

    /**
     * Make a package.
     *
     * @param string $type The content type.
     * @param string $version Its version.
     * @param string $title The title. Another title gives another content.
     * @return string The bytes.
     */
    public function make_package(string $type, string $version, string $title = 'Item'): string {
        [$major, $minor] = explode('.', $version);
        return $this->make_zip(['h5p.json' => json_encode([
            'title' => $title,
            'mainLibrary' => $type,
            'preloadedDependencies' => [
                ['machineName' => 'Hnd.Other', 'majorVersion' => 9, 'minorVersion' => 9],
                ['machineName' => $type, 'majorVersion' => $major, 'minorVersion' => $minor],
            ],
        ]), 'content/content.json' => '{}']);
    }

    /**
     * Make a zip file.
     *
     * @param array $files Name => content.
     * @return string The bytes.
     */
    public function make_zip(array $files): string {
        $path = make_request_directory() . '/made.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        return file_get_contents($path);
    }

    /**
     * Create an H5P item.
     *
     * @param array|stdClass $record Has type, version and name, and optionally courseid (0 for the whole site), place
     *                               (contentbank, activity or page), opened (1 makes the working copy) and unfinished (for how
     *                               many people Moodle has saved progress. Moodle does that for activities only).
     * @return stored_file
     */
    public function create_item(array|stdClass $record): stored_file {
        $record = (array) $record + ['courseid' => 0, 'place' => 'contentbank', 'opened' => 0, 'unfinished' => 0];
        $filerecord = $this->create_place($record);
        $file = $this->create_file($filerecord, $this->make_package($record['type'], $record['version'], $record['name']));
        if ($record['opened']) {
            $this->create_working_copy($file, $record['type'], $record['version']);
        }
        for ($i = 0; $i < $record['unfinished']; $i++) {
            $this->create_unfinished_work($file, $this->datagenerator->create_user()->id);
        }
        return $file;
    }

    /**
     * Create the activity or the entry in the content bank that an item belongs to.
     *
     * @param array $record What create_item() got.
     * @return array Where the file goes.
     */
    private function create_place(array $record): array {
        global $USER;

        if ($record['place'] === 'contentbank') {
            $context = $record['courseid'] ? context_course::instance($record['courseid']) : context_system::instance();
            $contents = $this->datagenerator->get_plugin_generator('core_contentbank')->generate_contentbank_data(
                'contenttype_h5p',
                1,
                (int) get_admin()->id,
                $context,
                true,
                'made.h5p',
                $record['name']
            );
            $itemid = reset($contents)->get_id();
            get_file_storage()->delete_area_files($context->id, 'contentbank', 'public', $itemid);
            return ['contextid' => $context->id, 'component' => 'contentbank', 'filearea' => 'public', 'itemid' => $itemid];
        }

        $user = $USER;
        // The generator of the H5P activity needs somebody who uploads its first file.
        $this->set_user(get_admin());
        $module = $this->datagenerator->create_module(
            $record['place'] === 'activity' ? 'h5pactivity' : 'page',
            ['course' => $record['courseid'], 'name' => $record['name']]
        );
        $this->set_user($user);
        $contextid = context_module::instance($module->cmid)->id;
        if ($record['place'] === 'activity') {
            get_file_storage()->delete_area_files($contextid, 'mod_h5pactivity', 'package');
            return ['contextid' => $contextid, 'component' => 'mod_h5pactivity', 'filearea' => 'package', 'itemid' => 0];
        }
        return ['contextid' => $contextid, 'component' => 'mod_page', 'filearea' => 'content', 'itemid' => 0];
    }

    /**
     * Store a file.
     *
     * @param array $filerecord Has contextid, component, filearea and optionally itemid and filename.
     * @param string $content The bytes.
     * @return stored_file
     */
    public function create_file(array $filerecord, string $content): stored_file {
        return get_file_storage()->create_file_from_string(
            $filerecord + ['itemid' => 0, 'filepath' => '/', 'filename' => 'made.h5p', 'userid' => get_admin()->id],
            $content
        );
    }

    /**
     * Link a new file to an existing one.
     *
     * @param array $filerecord Has contextid, component, filearea and optionally itemid and filename.
     * @param stored_file $source The existing file.
     * @return stored_file
     */
    public function create_linked_copy(array $filerecord, stored_file $source): stored_file {
        global $CFG, $USER;

        require_once($CFG->dirroot . '/repository/lib.php');
        $user = $USER;
        // Moodle lists only the repositories that the present user may see.
        $this->set_user(get_admin());
        $repositories = repository::get_instances(['type' => 'user']);
        $this->set_user($user);
        return get_file_storage()->create_file_from_reference(
            $filerecord + ['itemid' => 0, 'filepath' => '/', 'filename' => 'made.h5p', 'userid' => get_admin()->id],
            reset($repositories)->id,
            file_storage::pack_reference([
                'contextid' => $source->get_contextid(),
                'component' => $source->get_component(),
                'filearea' => $source->get_filearea(),
                'itemid' => $source->get_itemid(),
                'filepath' => $source->get_filepath(),
                'filename' => $source->get_filename(),
            ])
        );
    }

    /**
     * Note a working copy, as Moodle does when it unpacks a file.
     *
     * @param stored_file $file The file.
     * @param string $type The content type of the copy.
     * @param string $version Its version. It must be installed.
     * @param string $json The data.
     * @return int The id of the copy.
     */
    public function create_working_copy(stored_file $file, string $type, string $version, string $json = '{}'): int {
        global $DB;

        [$major, $minor] = explode('.', $version);
        $conditions = ['machinename' => $type, 'majorversion' => $major, 'minorversion' => $minor];
        $libraryid = $DB->get_field('h5p_libraries', 'id', $conditions, MUST_EXIST);
        $id = $this->datagenerator->get_plugin_generator('core_h5p')->create_h5p_record($libraryid, $json, $json);
        $DB->update_record('h5p', [
            'id' => $id,
            'pathnamehash' => $file->get_pathnamehash(),
            'contenthash' => $file->get_contenthash(),
        ]);
        return $id;
    }

    /**
     * Save the progress of a person in an item.
     *
     * @param stored_file $file The file of the item.
     * @param int $userid Who it is.
     * @param string|null $data The progress. Null is what Moodle leaves when it empties it.
     * @param string $stateid What Moodle calls it: state, or restored if it came with a restored course.
     */
    public function create_unfinished_work(
        stored_file $file,
        int $userid,
        ?string $data = '{"answers":[1]}',
        string $stateid = 'state',
    ): void {
        global $DB;

        $now = \core\di::get(\core\clock::class)->time();
        $DB->insert_record('xapi_states', [
            'component' => $file->get_component(),
            'userid' => $userid,
            'itemid' => $file->get_contextid(),
            'stateid' => $stateid,
            'statedata' => $data,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }
}
