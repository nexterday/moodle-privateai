@local @local_privateai @javascript
Feature: Improve weak answers of the assistant
  In order to help learners with better answers
  As a teacher
  I need to see why an answer was weak, try a change and undo it

  Background:
    Given Private AI is ready to use
    And the following "courses" exist:
      | fullname   | shortname |
      | Statistics | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Miller   |
      | student1 | Sam       | Jones    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name     | content               |
      | page     | C1     | Averages | The median is robust. |
    And Private AI has read the course "C1"
    And the Private AI Engine answers the task "explain_answer" with:
      """
      {"cause": "overlooked", "evidence": [{"source": 1, "text": "The median is robust."}]}
      """

  @accessibility
  Scenario: A teacher finds the reason, tries an answer, uses it and takes it back
    Given I am on the "C1" "local_privateai > Improve answers" page logged in as "teacher1"
    And I should see "No weak answers were found in the last 90 days."
    When I set the field "Question" to "Why is the median robust?"
    And I press "Ask the assistant"
    Then I should see "Your material seems to hold the answer"
    And I should see "Mock answer: Why is the median robust?" in the "[data-region='now']" "css_element"
    And I set the field "Write the answer yourself" to "1"
    And the field "Your answer" matches value "The median is robust."
    And I should not see "Use this change"
    And I press "Try it"
    And I should see "Compare both answers. Nothing is saved yet."
    And I should see "Answered by your teacher: Why is the median robust?" in the "[data-region='then']" "css_element"
    And I press "Use this change"
    And I should see "Saved. The assistant uses your answer after the next background run"
    And the page should meet accessibility standards
    And I click on "Undo: Why is the median robust?" "button"
    And I should see "The change was undone."
    And I should see "Nothing was changed here yet."

  Scenario: A teacher checks other questions before changing the instructions
    Given I am on the "C1" "local_privateai > Test questions" page logged in as "teacher1"
    And I set the field "Question" to "What is the median?"
    And I press "Save question"
    And I am on the "C1" "local_privateai > Improve answers" page
    When I set the field "Question" to "Why is the median robust?"
    And I press "Ask the assistant"
    And I set the field "Change the instructions for the assistant" to "1"
    And I set the field "Instructions for the assistant in this course" to "Give an example."
    And I press "Try it on the test questions (1)"
    Then I should see "No test question got clearly worse."
    And I should see "Answer with the change" in the "[data-region='comparison']" "css_element"
    And I press "Try it"
    And I press "Use this change"
    And I should see "The assistant follows the new instructions from now on."

  Scenario: A learner reports a wrong answer
    Given I am on the "C1" "Course" page logged in as "student1"
    And I click on "Open the AI assistant" "button"
    When I set the field "Ask a question about this course…" to "Why is the median robust?"
    And I click on "Send" "button" in the "[data-region='form']" "css_element"
    And I click on "This is wrong" "button"
    And I should see "without your name"
    And I click on "Report it" "button" in the "Report a wrong answer?" "dialogue"
    Then I should see "Thank you. It was reported without your name."
