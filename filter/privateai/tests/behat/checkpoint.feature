@filter @filter_privateai @javascript
Feature: Answer a checkpoint inside a page
  In order to check my understanding while I read
  As a learner
  I need feedback on a short answer right where the question is

  Scenario: A learner gets feedback on an answer
    Given the "privateai" filter is "on"
    And the following "courses" exist:
      | fullname   | shortname |
      | Statistics | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | James     | Carter   |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "activities" exist:
      | activity | course | idnumber | name     | content                                                                                       |
      | page     | C1     | P1       | Averages | The median is the middle value. [privateai prompt="Explain why the median is robust."] |
    And Private AI is ready to use
    And Private AI has read the course "C1"
    When I am on the "P1" "Activity" page logged in as "student1"
    Then I should see "Explain why the median is robust."
    And I should not see "[privateai"
    And I set the field "Your answer" to "Outliers do not move the middle value."
    And I press "Check my answer"
    And I should see "Mock"
