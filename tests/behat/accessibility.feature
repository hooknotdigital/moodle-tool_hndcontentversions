@tool @tool_hndcontentversions @javascript @accessibility
Feature: Everybody can use the list of H5P items
  In order to plan the upgrade with any device
  As a site manager
  I need a page that meets the accessibility standards

  Scenario: The page before and after a check
    Given the following "courses" exist:
      | fullname      | shortname |
      | Safety basics | SAFE      |
    And the following "tool_hndcontentversions > libraries" exist:
      | name    | title | version |
      | Hnd.Box | Box   | 1.2     |
      | Hnd.Box | Box   | 1.4     |
    And the following "tool_hndcontentversions > items" exist:
      | name       | type    | version | course | place    | opened | unfinished |
      | Fire exits | Hnd.Box | 1.2     | SAFE   | activity | 1      | 2          |
      | Ladders    | Hnd.Box | 1.2     | SAFE   | page     | 0      | 0          |
    And I am on the "tool_hndcontentversions > Report" page logged in as admin
    And the page should meet accessibility standards
    When I press "Check this site"
    Then the page should meet accessibility standards
    And I run all adhoc tasks
    And I follow "Refresh"
    And I should see "Fire exits"
    And the page should meet accessibility standards

  Scenario: The headings of the list stay whole beside a very long name
    Given the following "courses" exist:
      | fullname      | shortname |
      | Safety basics | SAFE      |
    And the following "tool_hndcontentversions > libraries" exist:
      | name    | title | version |
      | Hnd.Box | Box   | 1.2     |
      | Hnd.Box | Box   | 1.4     |
    And the following "tool_hndcontentversions > items" exist:
      | name | type | version | course | place | opened | unfinished |
      | AverylongnamewithoutspacesAverylongnamewithoutspacesAverylongnamewithoutspacesAverylongnamewithoutspacesAverylongnamewithoutspacesAverylongnamewithoutspacesAverylongnamewithoutspacesAverylongnamewithoutspaces | Hnd.Box | 1.2 | SAFE | activity | 0 | 0 |
    And I am on the "tool_hndcontentversions > Report" page logged in as admin
    When I press "Check this site"
    And I run all adhoc tasks
    And I follow "Refresh"
    Then I should see "Averylongname"
    And no word in the table headings of the H5P report should be broken
