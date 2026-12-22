@local @local_privateai @javascript
Feature: Stop AI at once with the safety controls
  In order to react when something looks wrong or an exam starts
  As an administrator
  I need controls that work from the next request and can be undone

  Background:
    Given the following "courses" exist:
      | fullname   | shortname |
      | Statistics | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | James     | Carter   |
      | teacher1 | Lena      | Miller   |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | course | name     | content                                                                           |
      | page     | C1     | Averages | The median is the middle value of an ordered list. It is robust against outliers. |
    And Private AI is ready to use
    And I log in as "admin"
    And I am on the "local_privateai > Safety controls" page

  Scenario: Pause all AI and undo it
    Given I click on "Switch on…" "text" in the "Pause all AI" "local_privateai > Safety control"
    And I set the field "Reason" in the "Pause all AI" "local_privateai > Safety control" to "Maintenance until noon"
    When I click on "Switch on" "button" in the "Pause all AI" "local_privateai > Safety control"
    Then I should see "Saved. The change applies from the next request."
    And I should see "Reason: Maintenance until noon" in the "Pause all AI" "local_privateai > Safety control"
    And I am on the "C1" "Course" page logged in as "student1"
    And I click on "Open the AI assistant" "button"
    And I should not see "Send" in the "[data-region='panel']" "css_element"
    And "[data-region='form']" "css_element" should not be visible
    And I log in as "admin"
    And I am on the "local_privateai > Safety controls" page
    And I click on "Undo the last change" "button" in the "Pause all AI" "local_privateai > Safety control"
    And I should see "The last change was undone."
    And "Switch off now" "button" should not exist in the "Pause all AI" "local_privateai > Safety control"

  Scenario: Teachers see that the exam lockdown is on
    Given I click on "Switch on…" "text" in the "Exam lockdown" "local_privateai > Safety control"
    And I click on "Switch on" "button" in the "Exam lockdown" "local_privateai > Safety control"
    When I am on the "C1" "Course" page logged in as "teacher1"
    Then I should see "Exam lockdown" in the ".local-privateai-breaker-notice" "css_element"
