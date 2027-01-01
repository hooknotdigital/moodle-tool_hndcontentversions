@tool @tool_hndcontentversions
Feature: See which H5P items use an old version
  In order to plan the upgrade of our H5P content
  As a site manager
  I need a list of old items and what stands in the way

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | manager1 | Mia       | Manager  |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And the following "courses" exist:
      | fullname      | shortname |
      | Safety basics | SAFE      |
    And the following "tool_hndcontentversions > libraries" exist:
      | name     | title | version |
      | Hnd.Box  | Box   | 1.2     |
      | Hnd.Box  | Box   | 1.4     |
      | Hnd.Note | Note  | 1.0     |

  Scenario: A site without H5P content
    Given I log in as "manager1"
    When I navigate to "H5P > Hooknot Content Version Report" in site administration
    Then I should see "It changes nothing."
    And I press "Check this site"
    And I should see "The check begins in a minute or two"
    And I run all adhoc tasks
    And I follow "Refresh"
    And I should see "No H5P content was found in the content bank"

  Scenario: Stop a check and start it again
    Given I am on the "tool_hndcontentversions > Report" page logged in as manager1
    When I press "Check this site"
    And I press "Stop the check"
    Then I should see "The check was stopped."
    And I press "Check this site"
    And I should see "The check begins in a minute or two"

  Scenario: Find old items and filter the list
    Given the following "tool_hndcontentversions > items" exist:
      | name       | type     | version | course | place       | opened | unfinished |
      | Fire exits | Hnd.Box  | 1.2     | SAFE   | activity    | 1      | 2          |
      | Ladders    | Hnd.Box  | 1.4     | SAFE   | contentbank | 1      | 0          |
      | Welcome    | Hnd.Note | 1.1     | SAFE   | page        | 0      | 0          |
    And I am on the "tool_hndcontentversions > Report" page logged in as manager1
    And I press "Check this site"
    And I run all adhoc tasks
    When I follow "Refresh"
    Then I should see "An item is old when a newer version of its content type"
    And I should see "This report changes nothing"
    And I should see "1 old item"
    And I should see "1 item needs attention"
    And I should see "1 item is up to date"
    And I should see "1.2. Version 1.4 is installed." in the "Fire exits" "table_row"
    And I should see "Moodle has saved progress of 2 people." in the "Fire exits" "table_row"
    And I should not see "Ladders"
    And I set the field "State" to "Needs attention"
    And I press "Filter"
    And I should see "Needs version 1.1, which is not installed." in the "Page: Welcome" "table_row"
    And I should not see "Fire exits"
    And I set the field "State" to "Old"
    And I set the field "Place" to "Content bank"
    And I press "Filter"
    And I should see "No items match."
    And I follow "Clear the filters"
    And I should see "3 items"
    And I should see "Ladders"
    And I set the field "Name contains" to "ladd"
    And I press "Filter"
    And I should see "1 item"
    And I should see "Ladders"
    And I should not see "Page: Welcome"
    And I set the field "Name contains" to ""
    And I press "Filter"
    And I click on "made.h5p" "link" in the "Page: Welcome" "table_row"
    And I should see "Welcome" in the "page-header" "region"

  Scenario: Bring the list up to date after a content type was installed
    Given the following "tool_hndcontentversions > items" exist:
      | name    | type     | version | course |
      | Welcome | Hnd.Note | 1.0     | SAFE   |
    And I am on the "tool_hndcontentversions > Report" page logged in as manager1
    And I press "Check this site"
    And I run all adhoc tasks
    And I follow "Refresh"
    And I should see "No old items"
    And I should see "There are no old items."
    And I should not see "Clear the filters"
    And I follow "Show all items"
    And I should see "Welcome"
    And the following "tool_hndcontentversions > libraries" exist:
      | name     | title | version |
      | Hnd.Note | Note  | 1.1     |
    When I am on the "tool_hndcontentversions > Report" page
    And I press "Update the list"
    Then I should see "1.0. Version 1.1 is installed." in the "Welcome" "table_row"
    And I should not see "Update the list"

  @javascript
  Scenario: Download the list
    Given the following "tool_hndcontentversions > items" exist:
      | name       | type    | version | course | place    | opened |
      | Fire exits | Hnd.Box | 1.2     | SAFE   | activity | 1      |
    And I am on the "tool_hndcontentversions > Report" page logged in as manager1
    And I press "Check this site"
    And I run all adhoc tasks
    And I follow "Refresh"
    When I set the field "Download this list" to "Comma separated values (.csv)"
    Then the "Download" button of the H5P report should download a file that:
      | Contains text | Fire exits    |
      | Contains text | Box,Hnd.Box   |
      | Contains text | 1.2,1.4,Old   |

  Scenario: A teacher cannot open the page
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tom       | Teacher  |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | SAFE   | editingteacher |
    When I log in as "teacher1"
    Then I should be refused the "Report" page of the H5P report
