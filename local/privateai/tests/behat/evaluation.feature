@local @local_privateai @javascript
Feature: Compare AI models with test questions
  In order to choose a model before learners use it
  As an administrator
  I need a demo course and test runs with understandable scores

  Background:
    Given Private AI is ready to use

  Scenario: Create the demo course and test the current model
    Given I log in as "admin"
    And I am on the "local_privateai > Model tests" page
    When I press "Create the demo course"
    Then I should see "The demo course is ready."
    And I run all adhoc tasks
    And I press "Start a test run"
    And I should see "The test run is queued."
    And I should see "Waiting for the next background run." in the "mock-chat" "table_row"
    And I run all adhoc tasks
    And I should see "Finished." in the "mock-chat" "table_row"
    And I should not see "Best result"
    And I click on "Answers" "link" in the "mock-chat" "table_row"
    And I should see "Mock answer: What are clouds made of?"
    And I should see "The answer should cite: Stages of the water cycle"
    And I click on "Back to the comparison" "link"
    And I click on "Open the demo course" "link"
    And I should see "Stages of the water cycle"

  Scenario: Remove the demo course
    Given I log in as "admin"
    And I am on the "local_privateai > Model tests" page
    And I press "Create the demo course"
    When I press "Remove the demo course"
    Then I should see "The demo course was removed."
    And I should see "No course has test questions yet."

  Scenario: A teacher writes test questions
    Given the following "courses" exist:
      | fullname   | shortname |
      | Statistics | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Miller   |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | course | name     | content                     |
      | page     | C1     | Averages | The median is robust.       |
    And I am on the "C1" "local_privateai > Test questions" page logged in as "teacher1"
    When I set the following fields to these values:
      | Question                 | Why is the median robust? |
      | Activity with the answer | Averages                  |
    And I press "Save question"
    Then I should see "Averages" in the "Why is the median robust?" "table_row"
    And I should not see "Compare models with these questions"
    And I click on "Edit" "link" in the "Why is the median robust?" "table_row"
    And I set the field "Question" to "What is the median?"
    And I press "Save question"
    And I click on "Delete: What is the median?" "button"
    And I should see "The question was deleted."
    And I should see "No test questions yet."
