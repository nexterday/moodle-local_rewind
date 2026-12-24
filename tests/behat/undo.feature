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

  Scenario: Undo right after saving a page, and undo the undo
    Given the following "activities" exist:
      | activity | course | name   | intro       | content                 |
      | page     | C1     | Week 1 | About water | The Nile flows to north |
    And I am on the "Week 1" "page activity editing" page logged in as teacher1
    And I should not see "Students have already worked here"
    And I set the following fields to these values:
      | Name         | Weak 1      |
      | Page content | Overwritten |
    And I press "Save and display"
    And I should see "Overwritten"
    When I follow "See what changed or undo it"
    Then I should see "Weak 1" in the "[data-rwd-bundle='instance.name']" "css_element"
    And I should see "Week 1" in the "[data-rwd-bundle='instance.name']" "css_element"
    And I should see "The Nile flows to north" in the ".rwd-preview" "css_element"
    And I press "Bring this back"
    And I should see "Restored. Settings changed: 2."
    And I should see "There is no student work here yet."
    And I am on the "Week 1" "page activity" page
    And I should see "The Nile flows to north"
    And I should not see "Overwritten"
    And I navigate to "History" in current page administration
    And I press "Bring this back"
    And I should see "Restored. Settings changed: 2."
    And I am on the "Weak 1" "page activity" page
    And I should see "Overwritten"

  Scenario: Bring back one paragraph and keep the rest
    Given the following "activities" exist:
      | activity | course | name   | content                                             |
      | page     | C1     | Week 1 | <p>The Nile flows north.</p><p>The Rhine too.</p> |
    And I am on the "Week 1" "page activity editing" page logged in as teacher1
    And I set the following fields to these values:
      | Name         | Weak 1                                               |
      | Page content | <p>The Nile flows south.</p><p>The Rhine as well.</p> |
    And I press "Save and display"
    And I follow "See what changed or undo it"
    When I press "Deselect all"
    And I click on "[data-rwd-bundle='instance.content'] input[name='bundles[]']" "css_element"
    And I click on "//*[@data-rwd-bundle='instance.content']/descendant::input[@name='places[]'][last()]" "xpath_element"
    And I press "Bring this back"
    Then I should see "Restored. Settings changed: 1."
    And I am on the "Weak 1" "page activity" page
    And I should see "The Nile flows north."
    And I should see "The Rhine as well."

  Scenario: Undo a change to an assignment that has a submission
    Given the following "activities" exist:
      | activity | course | name  | intro              | assignsubmission_onlinetext_enabled | assignsubmission_file_enabled | submissiondrafts |
      | assign   | C1     | Essay | Write about rivers | 1                                   | 0                             | 0                |
    And the following "mod_assign > submissions" exist:
      | assign | user     | onlinetext          |
      | Essay  | student1 | My text about delta |
    And I am on the "Essay" "assign activity editing" page logged in as teacher1
    And I should see "Students have already worked here (submissions or attempts: 1)."
    And I set the following fields to these values:
      | Assignment name  | Wrong name |
      | Description      | Oops       |
      | Online text      | 0          |
      | File submissions | 1          |
    And I press "Save and display"
    When I follow "See what changed or undo it"
    And I should see "Online text"
    And I should see "File submissions"
    And I press "Bring this back"
    Then I should see "Checked: submissions: 1"
    And I should see "None were changed by this."
    And I am on the "Essay" "assign activity" page
    And I should see "Write about rivers"
    And I should not see "Oops"
    And I am on the "Essay" "assign activity" page logged in as student1
    And I should see "My text about delta"
    And I should see "Submitted for grading"

  Scenario: Move through the versions with the slider
    Given the following "activities" exist:
      | activity | course | name  | content    |
      | page     | C1     | Lakes | First text |
    And I am on the "Lakes" "page activity editing" page logged in as teacher1
    And I set the field "Page content" to "Second text"
    And I press "Save and display"
    And I am on the "Lakes" "page activity editing" page
    And I set the field "Name" to "Seas"
    And I press "Save and display"
    When I navigate to "History" in current page administration
    And I click on "#rwd-slider" "css_element"
    And I press the home key
    Then I should see "First text" in the ".rwd-preview" "css_element"
    And I press the end key
    And I should see "The activity already matches this version."
    And I set the field "Compare with" to "0"
    And I press "Compare"
    And I should see "What is different"

  Scenario: A student has no history, and a teacher cannot erase
    Given the following "activities" exist:
      | activity | course | name   | content   |
      | page     | C1     | Week 1 | Some text |
    When I am on the "Week 1" "page activity" page logged in as student1
    Then I should not see "History"
    And I am on the "Rivers" course page
    And I should not see "Course history"
    And I am on the "Week 1" "page activity" page logged in as teacher1
    And I navigate to "History" in current page administration
    And I should not see "Erase this version for good"
    And I am on the "Week 1" "page activity" page logged in as admin
    And I navigate to "History" in current page administration
    And I follow "Erase this version for good"
    And I press "Erase for good"
    And I should see "Versions erased: 1"
    And I should see "There are no saved versions yet."

  Scenario: A deleted chapter of a book comes back
    Given the following "activities" exist:
      | activity | course | name  |
      | book     | C1     | Atlas |
    And the following "mod_book > chapters" exist:
      | book  | title  | content       | pagenum |
      | Atlas | Africa | About Africa  | 1       |
      | Atlas | Europe | About Europe  | 2       |
    And I am on the "Atlas" "book activity editing" page logged in as teacher1
    And I press "Save and display"
    And I turn editing mode on
    And I click on "Delete chapter \"2. Europe\"" "link" in the "Table of contents" "block"
    And I click on "Yes" "button" in the "Confirmation" "dialogue"
    And I navigate to "History" in current page administration
    And I should see "Chapter \"Europe\""
    When I press "Bring this back"
    Then I should see "Restored."
    And I am on the "Atlas" "book activity" page
    And I should see "Europe"
