# Hooknot Content Version Report (tool_hndcontentversions)

A report for administrators of Moodle™ sites, made by Hooknot Digital. It lists the H5P content in the content bank, in H5P activities and in course texts. For each item it shows where it is, which version of its content type it uses and whether a newer one is installed. H5P files in other places are only counted.

**This version is a report. It upgrades nothing and changes nothing.**

The plugin writes only to its own two tables, and it adds a task that Moodle's cron runs. It does not alter your H5P content, your files or the progress of learners.

This is the first version (0.1.0, beta). It has been tested on test sites with Moodle 4.5, 5.2 and 5.3, on MariaDB and PostgreSQL, and with made-up content. One of the sites had 20,000 H5P items. It has not been tried yet on a site that was in use for years. So try it first on a copy of your site, and have a backup before you install it on the live one.

## Requirements

- Moodle 4.5 to 5.3
- PHP 8.1 or later
- Cron must be running. The check works in the background.

## Installing

1. Unzip it so that the plugin sits in `admin/tool/hndcontentversions` (on Moodle 5.1 and later, `public/admin/tool/hndcontentversions`).
2. Visit Site administration > Notifications, or run `php admin/cli/upgrade.php`, to finish the install.

## Where to find it

Site administration > H5P > Hooknot Content Version Report. People with the permission "See the report of old H5P content, and start or stop its check" (`tool/hndcontentversions:view`) may use it. Managers have it. There is no second permission, because the buttons change nothing but the tool's own list.

The list shows names of items in all courses and categories, hidden ones too. Give the permission only to people who may see them.

## What it does

- **Check this site** looks through the site's file records in the background. You can leave the page, and you can stop the check.
- **Content types** shows how many items of each type there are and how many are old.
- **Items** shows each item with its place, its version and notes. You can filter the list, look for a name as the page shows it, and download the list.
- **Update the list** appears after a content type was installed, removed or switched, and after an upgrade of Moodle. It brings the versions, the states and the warning up to date without checking the whole site again. It does not look inside the items. So the numbers of hidden parts and older nested items may be missing until the next check. If a content type was deleted, check the site again: only that shows which version its items need now.
- **A warning** appears, after the first check, if this Moodle does not convert old items when somebody saves them. On such a site, saving an old item in the editor can damage it. Moodle 4.5 and 5.0 have this fault, and so do 5.1 before 5.1.7 and 5.2 before 5.2.3.

## How long it takes

On two test sites with 20,000 H5P items among 320,000 file records the first check took nine and twelve minutes. A later check took about four. The check works in short slices. The longest slice took 23 seconds. The slices we measured needed about 25 MB of memory each. Your site may be slower, above all if the files are kept outside the server. "Update the list" took seven seconds.

## Downloads

You can download the list as it is filtered, in every format that your site offers.

- For a long list choose CSV, Excel, OpenDocument, JSON or HTML. 20,000 items took 14 to 22 seconds.
- **PDF is only for short lists.** Moodle's PDF writer is slow: 100 items took 20 seconds and 1,000 items more than three minutes. A web server may give up before that.
- "Content type" holds the name that the page shows. "Machine name" holds H5P's own name for it, such as `H5P.MultiChoice`.
- Version numbers are text, not numbers. If you open the CSV file in a spreadsheet by double click, 1.10 may turn into 1.1. The Excel and OpenDocument files keep them.
- A name that begins with `=`, `+`, `-` or `@` gets an apostrophe in front of it in CSV, Excel and OpenDocument files, so that no spreadsheet takes it for a formula. Moodle does this.

## What the states mean

| State | Meaning |
|---|---|
| Old | A newer version with the same main number is installed and can be used, such as 1.27 for an item with 1.22 |
| Needs attention | One of these: only a new main version is installed; a newer version is installed but switched off, or it needs a newer Moodle; the version that the item needs is not installed or is switched off; the file could not be read, or is larger than 250 MB and was never opened |
| Up to date | Nothing newer is installed |
| Linked copies | Copies that are linked to another item in the list. They show what their source shows. A copy linked to a file outside the list, such as a private file, counts by its own version in one of the other groups |

Old items normally go on working. Reasons to upgrade are new features, fixes and accessibility.

## What to know

- The tool compares with what is installed on your site. It does not ask any other website, so it cannot say that a newer version exists elsewhere.
- It lists H5P files in the content bank, in H5P activities, and in course texts: descriptions, pages, book chapters, lesson pages, sections and text blocks.
- Files in other places are only counted, with the name of the place. Such places are assignments, forums, private files, folders, questions and the descriptions of course categories. Some of these files belong to learners, others to staff. The tool does not tell them apart.
- "Saved progress" is what Moodle keeps when somebody leaves an H5P activity. Moodle also keeps it when they only opened the activity, or looked at it again after they had finished. So the number can be higher than the number of people with unfinished work, and it may never become 0.
- An item can need a version that is not installed only because nobody has opened it yet. Many files, such as those from h5p.org, hold their content types. Moodle installs them when somebody opens the item, if the person who added the file may install content types. The tool does not look for this, so such an item stays under "Needs attention" until it was opened and the site was checked again.
- A file can be in one of the listed places without being shown in any text. The tool cannot tell.
- Links to H5P content that are written into a text cannot be counted. "Used in" counts linked files only.
- Hidden parts are counted only for old items that somebody has opened. If the data of an item cannot be read for this, the item stays in the list and the note says that they were not counted. An item that became old after the last check says that they have not been counted yet.
- Items of the older H5P plugin (`mod_hvp`) are counted, not listed. That plugin has its own page for upgrades.
- The tool does not look for items that were damaged earlier by the fault in Moodle. Their version number looks right, so the list shows them like any other item.
- An item that was deleted since the last check stays in the list until the next one.
- An item that was never opened must be read once from its package. If your files are kept outside the server, the first check fetches them and can be slow.
- If one item ends the background process, for example because it needs too much memory, the check marks it as unreadable and goes past it. Moodle needs one to two hours to notice that a process has ended in this way. You need not wait: after 30 minutes the page says that the check has stopped, and the button carries it on. The next check reads the item again.

## Privacy

The tool stores no data about people. It counts for how many people Moodle has saved progress in an item, never who they are. It sends nothing to other websites.

## Removing it

Removing the plugin deletes its two tables. Your H5P content is not touched.

## Trademarks

H5P is a registered trademark of H5P Group. The word Moodle and associated Moodle logos are trademarks or registered trademarks of Moodle Pty Ltd or its related affiliates. This plugin is made by Hooknot Digital. It is not affiliated with, endorsed by or certified by H5P Group or Moodle.

## Licence

GNU GPL v3 or later. Copyright 2026 Rohin Grover, Hooknot Digital.
