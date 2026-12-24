@local @local_privateai @javascript
Feature: Ask the assistant in a course
  In order to understand the course material
  As a learner
  I need answers with links to their sources, unless AI is switched off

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
    And Private AI has read the course "C1"

  Scenario: Insights of a course that hardly anybody has used say so
    Given I am on the "C1" "Course" page logged in as "teacher1"
    When I navigate to "AI insights" in current page administration
    Then I should see "Fewer than 3 learners used the assistant in this period"

  Scenario: An answer names its source, and administrators can follow the request
    Given I am on the "C1" "Course" page logged in as "student1"
    When I click on "Open the AI assistant" "button"
    And I set the field "Ask a question about this course…" to "What is the median?"
    And I click on "Send" "button" in the "[data-region='form']" "css_element"
    Then I should see "Mock answer: What is the median?" in the "[data-region='messages']" "css_element"
    And "Averages" "link" should exist in the ".local-privateai-sources" "css_element"
    And I log out
    And I log in as "admin"
    And I am on the "local_privateai > X-ray" page
    And I should see "Question or chat" in the "James Carter" "table_row"
    And I press "Show the stages" action in the "James Carter" report row
    And I should see "Search the course"
    And I should see "Privacy filter"
    And I should see "AI server"
    And I should not see "What is the median?"

  Scenario: Find out why an answer failed
    Given the following config values are set as admin:
      | endpoint | http://8.8.8.8:11434 | local_privateai |
    And I am on the "C1" "Course" page logged in as "student1"
    And I click on "Open the AI assistant" "button"
    And I set the field "Ask a question about this course…" to "What is the median?"
    And I click on "Send" "button" in the "[data-region='form']" "css_element"
    And I should see "What is the median?" in the "[data-region='messages']" "css_element"
    And I should not see "Mock answer"
    When I log in as "admin"
    And I am on the "local_privateai > X-ray" page
    And I press "Show the stages" action in the "James Carter" report row
    Then I should see "The address points outside this server and the local network, so Private AI refuses it."

  Scenario: A conversation is still there on the full page
    Given I am on the "C1" "Course" page logged in as "student1"
    And I click on "Open the AI assistant" "button"
    And I set the field "Ask a question about this course…" to "What is the median?"
    And I click on "Send" "button" in the "[data-region='form']" "css_element"
    And I should see "Mock answer: What is the median?"
    When I click on "Open in full page" "link" in the "[data-region='panel']" "css_element"
    Then I should see "Mock answer: What is the median?"

  Scenario: A teacher switches AI off in the course and in one activity
    Given I am on the "C1" "local_privateai > AI settings" page logged in as "teacher1"
    And I should see "AI is available here."
    And I click on "Off" "link" in the "Averages" "table_row"
    And I should see "1 customised" in the "Averages" "table_row"
    When I set the field "s_enabled" to "Off"
    And I press "Save changes"
    Then I should see "AI is not available here at the moment."
    And I am on the "C1" "Course" page logged in as "student1"
    And I should not see "Open the AI assistant"
