@local @local_privateai @javascript @accessibility
Feature: Change the AI model without a surprise
  In order to use a better model without harming anybody
  As an administrator
  I need to compare it, try it in some courses, switch and go back

  Background:
    Given Private AI is ready to use
    And the following "courses" exist:
      | fullname   | shortname |
      | Statistics | C1        |
    And the AI server also has the model "other:7b"

  Scenario: Compare a model, try it in a course, switch and go back
    Given I log in as "admin"
    And I am on the "local_privateai > Model tests" page
    And I press "Create the demo course"
    And I run all adhoc tasks
    And I am on the "local_privateai > Model change" page
    And the ".local-privateai-change" "css_element" should meet accessibility standards
    When I set the field "New model" to "other:7b"
    And I press "Choose"
    Then I should see "The new model is chosen. Nothing has changed for learners."
    And I should see "mock-chat answers now."
    And I should see "There is no comparison yet."
    And I press "Test both models"
    And I run all adhoc tasks
    And I am on the "local_privateai > Model change" page
    And I should see "Only 5 test questions"
    And I should see "Answers that differ most"
    And I should not see "There is no comparison yet."
    And the ".local-privateai-change-test" "css_element" should meet accessibility standards
    And I open the autocomplete suggestions list
    And I click on "Statistics" item in the autocomplete list
    And I press the escape key
    And I press "Try it in these courses"
    And I should see "Courses with answers from other:7b at the moment: 1"
    And I press "Use the new model everywhere"
    And I should see "other:7b answers now."
    And I am on the "local_privateai > Model manager" page
    And I should see "Kept until the model change is finished" in the "mock-chat" "table_row"
    And I am on the "local_privateai > Model change" page
    And I press "Go back to the old model"
    And I should see "mock-chat answers now."
    And I should see "1. Choose a new model"
