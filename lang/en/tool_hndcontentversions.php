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
 * English words of Hooknot Content Version Report.
 *
 * @package    tool_hndcontentversions
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['about_old'] = 'An item is old when a newer version of its content type, such as Multiple Choice, is installed and can be used. Old items normally go on working, so you can leave them as they are.';
$string['about_report'] = 'This report changes nothing and upgrades no items.';
$string['about_saving'] = 'If somebody edits an old item in Moodle and saves it, Moodle converts it to the newest installed version. Download a copy of the item first, and look at the item afterwards. Do not do this where the list speaks of a new main version.';
$string['checkagain'] = 'Check again';
$string['checkedon'] = 'Checked on {$a}.';
$string['checking'] = 'Checking: about {$a}% of the site\'s files are done. Most of them are not H5P. Refresh this page in a minute.';
$string['checkneedscron'] = 'The check has not started. It runs in the background and needs Moodle\'s cron. Ask the person who looks after your server whether cron is running.';
$string['checkstalled'] = 'The check has stopped. Start it again.';
$string['checkstart'] = 'Check this site';
$string['checkstop'] = 'Stop the check';
$string['checkstopped'] = 'The check was stopped.';
$string['checkstoppedlist'] = 'The last check was stopped before the end. Some items below may be from an earlier check.';
$string['checkwaiting'] = 'The check begins in a minute or two and works in the background.';
$string['clearfilters'] = 'Clear the filters';
$string['colitem'] = 'Item';
$string['colitems'] = 'Items';
$string['colnewest'] = 'Newest installed';
$string['colnotes'] = 'Notes';
$string['colnotes_help'] = 'Hidden parts: an item can hold other items, such as a question inside a presentation. These are its nested items. Moodle hides a nested item when its version does not suit the item around it. The hidden part is still in the stored data.

Older nested items: this is normal. They are converted together with the item around them.

Saved progress: Moodle saves it when somebody leaves an item, also if they only opened it or have finished it. So this number can be higher than the number of people with unfinished work.

Linked copies: a copy that is linked to its source always shows what the source shows. Links that are written into a text cannot be counted.

Not unpacked yet: Moodle unpacks an item when somebody opens it for the first time. After a course was copied or restored, that is the first time in the new course.';
$string['colold'] = 'Old';
$string['coltype'] = 'Content type';
$string['colversion'] = 'Version';
$string['colwhere'] = 'Where';
$string['contenttypes'] = 'Content types';
$string['coursewithplace'] = '{$a->course}, {$a->place}';
$string['download_aliases'] = 'Used in other places';
$string['download_attempts'] = 'Attempts';
$string['download_course'] = 'Course';
$string['download_courseid'] = 'Course ID';
$string['download_filename'] = 'File name';
$string['download_filesize'] = 'Size in bytes';
$string['download_hiddenparts'] = 'Hidden parts';
$string['download_item'] = 'Item';
$string['download_linked'] = 'Linked copy';
$string['download_machinename'] = 'Machine name';
$string['download_nestedold'] = 'Older nested items';
$string['download_newest'] = 'Newest installed';
$string['download_opened'] = 'Unpacked by Moodle';
$string['download_place'] = 'Place';
$string['download_state'] = 'State';
$string['download_timechecked'] = 'Checked on';
$string['download_type'] = 'Content type';
$string['download_unfinished'] = 'People with saved progress';
$string['download_version'] = 'Version';
$string['downloadlist'] = 'Download this list';
$string['elsewhere'] = 'H5P files in other places';
$string['elsewhere_desc'] = 'The list does not include these files. Some may be learners\' own files, so this tool only counts them and stores nothing else about them.';
$string['fault'] = 'Do not edit old H5P items on this site.';
$string['fault_fix'] = 'The fix is in Moodle 5.1.7, 5.2.3 and later. Moodle 4.5 and 5.0 do not have it.';
$string['fault_what'] = 'When somebody edits an old item and saves it, this Moodle gives it the new version number but does not convert its content. Parts of the item may be lost. This tool does not look for items already saved this way.';
$string['filter'] = 'Filter';
$string['filtername'] = 'Name contains';
$string['filterplace'] = 'Place';
$string['filterstate'] = 'State';
$string['group_attention'] = 'Needs attention';
$string['group_current'] = 'Up to date';
$string['group_linked'] = 'Linked copies';
$string['group_old'] = 'Old';
$string['hndcontentversions:view'] = 'See the report of old H5P content, and start or stop its check';
$string['intro'] = 'This looks through the site\'s files for H5P content and lists which items use an old version. It changes nothing. On a large site it can take an hour or more, in the background.';
$string['itemcount_many'] = '{$a} items';
$string['itemcount_none'] = 'No items';
$string['itemcount_one'] = '1 item';
$string['kind_activity'] = 'H5P activity';
$string['kind_block'] = 'Text block';
$string['kind_book'] = 'Book chapter';
$string['kind_contentbank'] = 'Content bank';
$string['kind_intro'] = 'Description';
$string['kind_lesson'] = 'Lesson page';
$string['kind_page'] = 'Page';
$string['kind_section'] = 'Section';
$string['kind_summary'] = 'Course description';
$string['newestoff'] = '{$a}, switched off';
$string['newesttoonew'] = '{$a}, needs a newer Moodle';
$string['noitems'] = 'No H5P content was found in the content bank, in H5P activities or in course texts.';
$string['nomatch'] = 'No items match.';
$string['noolditems'] = 'There are no old items.';
$string['note_attempts_many'] = '{$a} attempts';
$string['note_attempts_none'] = 'No attempts';
$string['note_attempts_one'] = '1 attempt';
$string['note_changed'] = 'Changed since Moodle last unpacked it';
$string['note_duplicates'] = 'Moodle holds more than one unpacked copy of this item. Open it to see whether it is right.';
$string['note_hidden_many'] = '{$a} parts of this item are hidden';
$string['note_hidden_none'] = 'No parts of this item are hidden';
$string['note_hidden_one'] = '1 part of this item is hidden';
$string['note_linked'] = 'A copy linked to {$a}';
$string['note_linkedelsewhere'] = 'A copy linked to a file outside this list, such as a private file. It counts by its own version.';
$string['note_nested_many'] = 'Contains {$a} older nested items';
$string['note_nested_none'] = 'Contains no older nested items';
$string['note_nested_one'] = 'Contains 1 older nested item';
$string['note_notcounted'] = 'Hidden parts were not counted: the item holds too much data or could not be read.';
$string['note_notcountedyet'] = 'Hidden parts have not been counted yet. Check the site again to count them.';
$string['note_typeoff'] = 'A version of this content type is switched off. If somebody changes this item, Moodle cannot show it until that version is switched on again.';
$string['note_unfinished_many'] = 'Moodle has saved progress of {$a} people. Some may only have opened the item.';
$string['note_unfinished_none'] = 'Moodle has no saved progress';
$string['note_unfinished_one'] = 'Moodle has saved progress of 1 person, who may only have opened the item.';
$string['note_unopened'] = 'Not unpacked by Moodle yet';
$string['note_usedin_many'] = 'Used in {$a} other places';
$string['note_usedin_none'] = 'Used in no other place';
$string['note_usedin_one'] = 'Used in 1 other place';
$string['notinstalled'] = 'Not installed';
$string['notknown'] = 'Not known';
$string['olderplugin_many'] = 'The older H5P plugin has {$a} items. This list does not include them.';
$string['olderplugin_none'] = 'The older H5P plugin has no items.';
$string['olderplugin_one'] = 'The older H5P plugin has 1 item. This list does not include it.';
$string['olderpluginlink'] = 'Open the page of that plugin';
$string['opened_0'] = 'No';
$string['opened_1'] = 'Yes';
$string['opened_2'] = 'Changed since';
$string['outdated'] = 'The content types or Moodle itself changed after this list was made.';
$string['outdatedrefresh'] = 'Update the list';
$string['place_activity'] = 'H5P activities';
$string['place_contentbank'] = 'Content bank';
$string['place_text'] = 'Text in courses';
$string['placegone'] = 'A place that no longer exists';
$string['placewithname'] = '{$a->place}: {$a->name}';
$string['pluginname'] = 'Hooknot Content Version Report';
$string['privacy:metadata'] = 'This version lists H5P content. It stores for how many people Moodle has saved progress, never who they are.';
$string['refreshpage'] = 'Refresh';
$string['showall'] = 'Show all items';
$string['state_attaches'] = 'If not, Moodle may show the item with version {$a->newest} without converting it, and parts may be missing.';
$string['state_brings'] = 'If the file holds that version, Moodle can install it when somebody opens the item.';
$string['state_missing'] = 'Needs version {$a->version}, which is not installed.';
$string['state_neweroff'] = 'Version {$a->newest} is installed, but it is switched off.';
$string['state_newmajor'] = 'Version {$a->newer} is installed. That is a new main version, and Moodle has no safe way to convert the item to it.';
$string['state_off'] = 'This version is switched off, so Moodle does not show the item.';
$string['state_offunopened'] = 'A version of this content type is switched off, so Moodle cannot open the item.';
$string['state_old'] = '{$a->version}. Version {$a->target} is installed.';
$string['state_removed'] = 'Moodle last showed it with version {$a->version}. That version is no longer installed. Check the site again to see what the item needs now.';
$string['state_toobig'] = 'Not read: larger than {$a}, and Moodle has not unpacked it yet.';
$string['state_toonew'] = 'Version {$a->newest} is installed, but it needs a newer Moodle.';
$string['state_unreadable'] = 'The file could not be read.';
$string['state_version'] = '{$a->version}.';
$string['statename_blocked'] = 'Newer version cannot be used';
$string['statename_current'] = 'Up to date';
$string['statename_missing'] = 'Version not installed';
$string['statename_newmajor'] = 'Only a new main version';
$string['statename_off'] = 'Switched off';
$string['statename_old'] = 'Old';
$string['statename_toobig'] = 'Too large to read';
$string['statename_unreadable'] = 'Could not be read';
$string['task_checksite'] = 'Look for H5P content';
$string['total_attention_many'] = '{$a} items need attention';
$string['total_attention_none'] = 'No items need attention';
$string['total_attention_one'] = '1 item needs attention';
$string['total_current_many'] = '{$a} items are up to date';
$string['total_current_none'] = 'No items are up to date';
$string['total_current_one'] = '1 item is up to date';
$string['total_linked_many'] = '{$a} linked copies';
$string['total_linked_none'] = 'No linked copies';
$string['total_linked_one'] = '1 linked copy';
$string['total_old_many'] = '{$a} old items';
$string['total_old_none'] = 'No old items';
$string['total_old_one'] = '1 old item';
