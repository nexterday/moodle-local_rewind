@local @local_rewind @javascript
Feature: Undo a change to an activity
  In order to recover from a mistake
  As a teacher
  I need to bring an activity back to an earlier version without losing student work

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tom       | Teacher  |
      | student1 | Sam       | Student  |
    And the following "courses" exist:
      | fullname | shortname |
      | Rivers   | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |

  Scenario: Undo right after saving a page
    Given the following "activities" exist:
      | activity | course | name   | intro       | content                 |
      | page     | C1     | Week 1 | About water | The Nile flows to north |
    And I am on the "Week 1" "page activity editing" page logged in as teacher1
    When I set the following fields to these values:
      | Name         | Weak 1      |
      | Page content | Overwritten |
    And I press "Save and display"
    And I should see "Overwritten"
    And I follow "See what changed or undo it"
    Then I should see "Weak 1" in the "Name" "table_row"
    And I should see "Week 1" in the "Name" "table_row"
    And I press "Restore this version"
    And I should see "Student work was not touched."
    And I am on the "Week 1" "page activity" page
    And I should see "The Nile flows to north"
    And I should not see "Overwritten"

  Scenario: Undo a change to an assignment that has a submission
    Given the following "activities" exist:
      | activity | course | name  | intro              | assignsubmission_onlinetext_enabled | assignsubmission_file_enabled | submissiondrafts |
      | assign   | C1     | Essay | Write about rivers | 1                                   | 0                             | 0                |
    And the following "mod_assign > submissions" exist:
      | assign | user     | onlinetext          |
      | Essay  | student1 | My text about delta |
    And I am on the "Essay" "assign activity editing" page logged in as teacher1
    When I set the following fields to these values:
      | Assignment name | Wrong name |
      | Description     | Oops       |
      | Online text     | 0          |
      | File submissions | 1         |
    And I press "Save and display"
    And I follow "See what changed or undo it"
    And I should see "Online text"
    And I should see "File submissions" in the "File submissions" "table_row"
    And I press "Restore this version"
    Then I should see "Restored"
    And I am on the "Essay" "assign activity" page
    And I should see "Write about rivers"
    And I should not see "Oops"
    And I am on the "Essay" "assign activity" page logged in as student1
    And I should see "My text about delta"
    And I should see "Submitted for grading"
