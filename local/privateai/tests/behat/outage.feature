@local @local_privateai @javascript
Feature: Work goes on when the AI server does not
  In order not to lose time or work
  As a person in the middle of something
  I need a clear message, my own words, and a second try that works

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
      | activity | course | name     | content                                             |
      | page     | C1     | Averages | The median is the middle value of an ordered list. |
    And Private AI is ready to use
    And Private AI has read the course "C1"

  Scenario Outline: A learner asks while the server is off, and again when it is back
    Given the following config values are set as admin:
      | streaming       | <streaming> | local_privateai |
      | streamtransport | <transport> | local_privateai |
    And I am on the "C1" "Course" page logged in as "student1"
    And I click on "Open the AI assistant" "button"
    And the AI server is off
    When I set the field "Ask a question about this course…" to "What is the median?"
    And I click on "Send" "button" in the "[data-region='form']" "css_element"
    Then I should see "The AI assistant is not available right now. Please try again later." in the ".local-privateai-msg-assistant:last-child" "css_element"
    And I should not see "127.0.0.1"
    And I should not see "Mock answer"
    And the AI server is on again
    And I set the field "Ask a question about this course…" to "What is the median?"
    And I click on "Send" "button" in the "[data-region='form']" "css_element"
    And I should see "Mock answer: What is the median?" in the "[data-region='messages']" "css_element"

    Examples:
      | streaming | transport |
      | 1         | live      |
      | 1         | poll      |
      | 0         | live      |

  Scenario: Flashcards fail without a server and come at the second click
    Given I am on the "C1" "Course" page logged in as "student1"
    And I click on "Open the AI assistant" "button"
    And the AI server is off
    When I click on "Flashcards" "button"
    Then I should see "The AI assistant is not available right now. Please try again later." in the "[data-region='messages']" "css_element"
    And I should not see "127.0.0.1"
    And the AI server is on again
    And I click on "Flashcards" "button"
    And ".local-privateai-card" "css_element" should exist

  Scenario: The course and the desk open while the server is off
    Given the AI server is off
    And the following "activities" exist:
      | activity | course | name       | duedate      | assignsubmission_onlinetext_enabled |
      | assign   | C1     | Lab report | ##tomorrow## | 1                                   |
    When I log in as "student1"
    And I click on "Open the AI assistant" "button"
    Then "Lab report" "link" should exist in the ".local-privateai-desk-next" "css_element"

  Scenario: A teacher keeps the settings of the question writer when it fails
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "AI question generator" in current page administration
    And the AI server is off
    When I set the field "Topic" to "Median & mean"
    And I set the field "Difficulty" to "Hard"
    And I press "Generate questions"
    Then I should see "The AI assistant is not available right now. Please try again later."
    And I should not see "127.0.0.1"
    And the field "Topic" matches value "Median & mean"
    And the field "Difficulty" matches value "Hard"
    And the AI server is on again
    And I press "Generate questions"
    And I should not see "The AI assistant is not available right now. Please try again later."

  Scenario: The administrator sees that the server is off, and when it is back
    Given the AI server is off
    When I am on the "local_privateai > Connections" page logged in as "admin"
    Then I should not see "Exception"
    And I am on the "local_privateai > Model Manager" page
    And I should not see "Exception"
    And I am on the "local_privateai > Mission Control" page
    And I should not see "Exception"
    And the AI server is on again
    And I am on the "local_privateai > Model Manager" page
    And I should see "mock-chat"
