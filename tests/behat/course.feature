@local @local_rewind @javascript
Feature: Undo changes in a course
  In order to repair more than one activity
  As a teacher
  I need checkpoints and a history of the whole course

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tom       | Teacher  |
      | teacher2 | Tina      | Teacher  |
    And the following "courses" exist:
      | fullname | shortname |
      | Rivers   | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | teacher2 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | course | name  | content     |
      | page     | C1     | Nile  | About Nile  |
      | page     | C1     | Rhine | About Rhine |
      | url      | C1     | Map   |             |

  Scenario: Go back to a checkpoint
    Given I am on the "Rivers" course page logged in as teacher1
    And I navigate to "Course history" in current page administration
    And I set the field "Name of the checkpoint" to "Before the exam"
    And I press "Create checkpoint"
    And I should see "The checkpoint was created."
    And I am on the "Nile" "page activity editing" page
    And I set the field "Name" to "Mile"
    And I press "Save and display"
    And I am on the "Rhine" "page activity editing" page
    And I set the field "Page content" to "Oops"
    And I press "Save and display"
    And I am on the "Rivers" course page
    And I navigate to "Course history" in current page administration
    When I follow "What has changed since then?"
    Then I should see "Mile"
    And I should see "Rhine"
    And I should not see "Map" in the "region-main" "region"
    And I click on "//label[contains(., 'Mile')]/input" "xpath_element"
    And I press "Bring back what is ticked"
    And I should see "Restored: 1"
    And I click on "Continue" "link" in the "region-main" "region"
    And I am on the "Rhine" "page activity" page
    And I should see "About Rhine"
    And I am on the "Mile" "page activity" page
    And I should see "About Nile"

  Scenario: Undo only what one person has done
    Given I am on the "Nile" "page activity editing" page logged in as teacher1
    And I set the field "Page content" to "Text of Tom"
    And I press "Save and display"
    And I am on the "Rhine" "page activity editing" page logged in as teacher2
    And I set the field "Page content" to "Text of Tina"
    And I press "Save and display"
    And I am on the "Rivers" course page
    And I navigate to "Course history" in current page administration
    And I should see "Tom Teacher" in the "Nile" "table_row"
    And I set the field "Person" to "Tina Teacher"
    And I press "Filter"
    And "Nile" "table_row" should not exist
    When I follow "Undo these changes"
    Then I should not see "Nile" in the "region-main" "region"
    And I press "Bring back what is ticked"
    And I should see "Restored: 1"
    And I am on the "Rhine" "page activity" page
    And I should see "About Rhine"
    And I am on the "Nile" "page activity" page
    And I should see "Text of Tom"

  Scenario: A subsection has a history
    Given I enable "subsection" "mod" plugin
    And the following "activities" exist:
      | activity   | course | name  |
      | subsection | C1     | Delta |
    And I am on the "Rivers" course page logged in as teacher1
    And I navigate to "Course history" in current page administration
    When I click on "Delta" "link" in the "region-main" "region"
    Then I should see "History of Delta"
    And I should see "All versions"

  Scenario: An administrator sees the overview
    Given I log in as "admin"
    When I navigate to "Reports > Rewind" in site administration
    Then I should see "Rewind: overview"
    And I should see "History and undo" in the "Page" "table_row"
    And I should see "History of the common settings" in the "Wiki" "table_row"

  @accessibility
  Scenario: The pages are accessible
    Given I am on the "Nile" "page activity editing" page logged in as teacher1
    And I set the following fields to these values:
      | Name         | Mile                    |
      | Page content | The Nile flows to north |
    And I press "Save and display"
    When I follow "See what changed or undo it"
    Then the "[data-rwd-region='history']" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I am on the "Rivers" course page
    And I navigate to "Course history" in current page administration
    And I set the field "Name of the checkpoint" to "Now"
    And I press "Create checkpoint"
    And the "#region-main" "css_element" should meet accessibility standards
    And I follow "Undo these changes"
    And the "#region-main" "css_element" should meet accessibility standards
