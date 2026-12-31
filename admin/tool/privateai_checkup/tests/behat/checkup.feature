@tool @tool_privateai_checkup
Feature: Check a course for old dates and gaps
  In order to start a term without surprises
  As a teacher
  I need to see what is wrong in my course and where to fix it

  Background:
    Given the following "courses" exist:
      | fullname       | shortname | startdate     | numsections |
      | Marine biology | C1        | ##1 May 2026## | 1           |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Miller   |
      | student1 | James     | Carter   |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name         | section | duedate         |
      | assign   | C1     | Field report | 1       | ##12 May 2025## |

  Scenario: A teacher finds, dismisses and fixes an old date without any AI server
    Given I am on the "C1" "Course" page logged in as "teacher1"
    When I navigate to "Course check-up" in current page administration
    Then I should see "The search for contradictions with AI is off here."
    And I press "Check now"
    And I should see "Ends before the course starts"
    And I should see "Field report" in the ".tool-privateai-checkup" "css_element"
    And I press "Dismiss: Field report"
    And I should see "Nothing found."
    And I press "Show again: Field report"
    And I should see "The finding is back in the list."
    And I click on "[aria-label='Fix: Field report']" "css_element"
    And I should see "Due date"

  @javascript @accessibility
  Scenario: A teacher describes a picture and takes it back
    Given the following "activities" exist:
      | activity | course | name   | section | content                                              |
      | page     | C1     | Rivers | 1       | <p>Water</p><img src="https://example.invalid/r.png"> |
    And I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Course check-up" in current page administration
    And I press "Check now"
    When I click on "[aria-label='Fix: Rivers']" "css_element"
    Then I should see "This picture is on another website"
    And the "region-main" "region" should meet accessibility standards
    And I press "Save"
    And I should see "Write a description, or tick that the picture is only decoration."
    And I set the field "Description" to "A river from the hills to the sea"
    And I press "Save"
    And I should see "Saved in the text of the course."
    And I am on the "Rivers" "page activity" page
    And "//img[@alt='A river from the hills to the sea']" "xpath_element" should exist
    And I press the "back" button in the browser
    And I press "Undo"
    And I should see "The description was taken back."
    And I am on the "Rivers" "page activity" page
    And "//img[@alt='A river from the hills to the sea']" "xpath_element" should not exist

  Scenario: Learners do not see the check-up
    Given I am on the "C1" "Course" page logged in as "student1"
    Then I should not see "Course check-up"

  @javascript
  Scenario: A learner does not get to the pages of the teacher by their address
    When I am on the "C1" "Course" page logged in as "student1"
    Then these pages of the course "C1" are closed:
      | /admin/tool/privateai_checkup/index.php |
    And I am on the "C1" "Course" page logged in as "teacher1"
    And these pages of the course "C1" are open:
      | /admin/tool/privateai_checkup/index.php |
