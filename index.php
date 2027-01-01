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
 * Lists all H5P content with its versions, and starts and stops the check that makes the list.
 *
 * @package    tool_hndcontentversions
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_hndcontentversions\local\places;
use tool_hndcontentversions\local\report;
use tool_hndcontentversions\local\scan;
use tool_hndcontentversions\output\report_page;

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$type = optional_param('type', report::ALL, PARAM_RAW);
$state = optional_param('state', report::OLD, PARAM_ALPHA);
$place = optional_param('place', report::ALL, PARAM_ALPHA);
$filters = [
    'type' => preg_match('/^[\w.-]{1,255}$/D', $type) ? $type : report::ALL,
    'state' => in_array($state, [...report::GROUPS, report::ALL], true) ? $state : report::OLD,
    'place' => in_array($place, places::ALL, true) ? $place : report::ALL,
    'name' => trim(optional_param('name', '', PARAM_TEXT)),
];
$page = max(0, optional_param('page', 0, PARAM_INT));
$action = optional_param('action', '', PARAM_ALPHA);
$dataformat = optional_param('dataformat', '', PARAM_ALPHA);

admin_externalpage_setup('toolhndcontentversions');
$PAGE->set_url(report_page::get_page_url($filters + ['page' => $page]));

if ($dataformat !== '') {
    require_sesskey();
    \core\dataformat::download_data(
        'h5p-content',
        $dataformat,
        report_page::get_download_columns(),
        (new report($filters))->get_all_rows(),
        (new report_page($filters, $page))->get_download_row(...)
    );
    exit;
}

if ($action !== '' && data_submitted()) {
    require_sesskey();
    match ($action) {
        'start' => scan::start(),
        'stop' => scan::stop(),
        'refresh' => scan::refresh(),
        default => throw new coding_exception('There is no such action.'),
    };
    redirect(report_page::get_page_url());
}

$report = new report_page($filters, $page);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pluginname', 'tool_hndcontentversions'));
echo $OUTPUT->render_from_template('tool_hndcontentversions/report', $report->export_for_template($OUTPUT));
echo $OUTPUT->footer();
