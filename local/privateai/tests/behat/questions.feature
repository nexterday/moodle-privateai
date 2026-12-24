@local @local_privateai @javascript
Feature: Send a question to the teacher and use the answer again
  In order to get help when the assistant has none
  As a learner
  I need to reach my teacher from the chat

  Background:
    Given the following "courses" exist:
      | fullname        | shortname |
      | Marine biology  | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | James     | Carter   |
      | student2 | Emma      | Jones    |
      | teacher1 | Lena      | Miller   |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And Private AI is ready to use

  Scenario: One answer reaches the learner who asked and everybody else
    Given I am on the "C1" "Course" page logged in as "student1"
    And I click on "Open the AI assistant" "button"
    And I set the field "Ask a question about this course…" to "When is the field report due?"
    And I click on "Send" "button" in the "[data-region='form']" "css_element"
    When I click on "Ask your teacher" "button"
    Then I should see "Your teachers see your name and this text."
    And the field "Your question to the teacher" matches value "When is the field report due?"
    And I click on "Send to your teacher" "button"
    And I should see "Sent. You get a message when your teacher answers."
    And I am on the "C1" "local_privateai > Questions to the teacher" page logged in as "teacher1"
    And I should see "James Carter"
    And I click on "Answer" "link" in the "[data-region='open-questions']" "css_element"
    And I set the following fields to these values:
      | Your answer    | James, on **Friday**.      |
      | Who can see it | Everybody in this course |
    And I should see "Others will read the question and the answer"
    And I press "Save and send"
    And I should see "This text contains the name of a learner who asked: James."
    And I set the field "Your answer" to "On **Friday**."
    And I press "Save and send"
    And I should see "Saved. The learners who asked get a message."
    And I should see "No open questions."
    And I am on the "C1" "local_privateai > Questions to the teacher" page logged in as "student2"
    And I should see "On Friday."
    And I should not see "James"
    And I am on the "C1" "local_privateai > Questions to the teacher" page logged in as "teacher1"
    And I press "Withdraw: When is the field report due?"
    And I should see "No answers are shared yet."
    And I am on the "C1" "local_privateai > Questions to the teacher" page logged in as "student2"
    And I should not see "On Friday."
    And I am on the "C1" "local_privateai > Questions to the teacher" page logged in as "student1"
    And I should see "On Friday."
