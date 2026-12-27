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

  Scenario: The desk shows what is due and explains a course total while the AI server is not needed
    Given the following "activities" exist:
      | activity | course | name       | duedate      | assignsubmission_onlinetext_enabled |
      | assign   | C1     | Lab report | ##tomorrow## | 1                                   |
    And the following "grade items" exist:
      | itemname | course | grademax |
      | Midterm  | C1     | 100      |
    And the following "grade grades" exist:
      | gradeitem | user     | grade |
      | Midterm   | student1 | 78    |
    And the following config values are set as admin:
      | grade_report_user_showweight                   | 1 |
      | grade_report_user_showcontributiontocoursetotal | 1 |
    When I log in as "student1"
    And I click on "Open the AI assistant" "button"
    Then "Lab report" "link" should exist in the ".local-privateai-desk-next" "css_element"
    And I should see "Not handed in" in the ".local-privateai-desk-next" "css_element"
    And I click on "Open in full page" "link" in the "[data-region='panel']" "css_element"
    And I should see "Your desk" in the "page-header" "region"
    And I click on "Statistics" "button" in the ".local-privateai-desk" "css_element"
    And I should see "78.00 / 100. Counts 100 %, adds 78." in the ".local-privateai-calc" "css_element"
    And I click on "Change this view" "text" in the ".local-privateai-desk" "css_element"
    And I click on "Simple view" "checkbox"
    And I should not see "This week" in the ".local-privateai-desk" "css_element"
    And I click on "Ask about this" "button"
    And I should see "Mock answer: What do I need to know for \"Lab report\"?" in the "[data-region='messages']" "css_element"
    And I log out
    And I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Explain a grade" in current page administration
    And I set the field "Learner" to "James Carter"
    And I should see "78.00 / 100. Counts 100 %, adds 78."
    And I should see "The learner can open the same explanation on their desk."

  Scenario: After the end of the session, the question is kept and the message says what to do
    Given I am on the "C1" "Course" page logged in as "student1"
    And I click on "Open the AI assistant" "button"
    And the session of "student1" has ended
    When I set the field with xpath "//*[@data-region='input']" to "What is the median?"
    And I click on "Send" "button" in the "[data-region='form']" "css_element"
    Then I should see "You are signed out." in the "[data-region='messages']" "css_element"
    And the field with xpath "//*[@data-region='input']" matches value "What is the median?"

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
    And I should see "Named in this answer" in the ".local-privateai-sources" "css_element"
    And "Averages" "button" should exist in the ".local-privateai-sources" "css_element"
    And I click on "1: Averages" "button" in the ".local-privateai-msg-assistant:last-child .local-privateai-bubble" "css_element"
    And I should see "word for word" in the "Passage from: Averages" "dialogue"
    And "Open Averages" "link" should exist in the "Passage from: Averages" "dialogue"
    And I click on "Close" "button" in the "Passage from: Averages" "dialogue"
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

  Scenario Outline: Stop an answer that takes long
    Given the AI server needs "9" seconds to answer
    And the following config values are set as admin:
      | streaming       | <streaming> | local_privateai |
      | streamtransport | <transport> | local_privateai |
    And I am on the "C1" "Course" page logged in as "student1"
    When I click on "Open the AI assistant" "button"
    And I set the field "Ask a question about this course…" to "What is the median?"
    And I click on "Send" "button" in the "[data-region='form']" "css_element"
    Then I should see "This takes a little longer than usual." in the "[data-region='messages']" "css_element"
    And I click on "Stop" "button" in the ".local-privateai-slow" "css_element"
    And I should see "Stopped." in the "[data-region='messages']" "css_element"
    And I should not see "This takes a little longer than usual."
    And I wait "5" seconds
    And I should not see "Mock answer"
    And I click on "Open in full page" "link" in the "[data-region='panel']" "css_element"
    And I should not see "Mock answer"

    Examples:
      | streaming | transport |
      | 1         | live      |
      | 1         | poll      |

  Scenario: Stop waiting for an answer that is not streamed
    Given the AI server needs "9" seconds to answer
    And the following config values are set as admin:
      | streaming | 0 | local_privateai |
    And I am on the "C1" "Course" page logged in as "student1"
    And I click on "Open the AI assistant" "button"
    And I will stop the answer as soon as I can
    And I set the field "Ask a question about this course…" to "What is the median?"
    When I click on "Send" "button" in the "[data-region='form']" "css_element"
    Then I should see "You are no longer waiting." in the "[data-region='messages']" "css_element"
    And I should not see "Mock answer"
    And I click on "Open in full page" "link" in the "[data-region='panel']" "css_element"
    And I should see "Mock answer"

  Scenario: A conversation is still there on the full page
    Given I am on the "C1" "Course" page logged in as "student1"
    And I click on "Open the AI assistant" "button"
    And I set the field "Ask a question about this course…" to "What is the median?"
    And I click on "Send" "button" in the "[data-region='form']" "css_element"
    And I should see "Mock answer: What is the median?"
    When I click on "Open in full page" "link" in the "[data-region='panel']" "css_element"
    Then I should see "Mock answer: What is the median?"
    And I click on "Averages" "button" in the ".local-privateai-sources" "css_element"
    And I should see "The median is the middle value of an ordered list." in the "Passage from: Averages" "dialogue"

  Scenario: The points lost by late work are calculated from the rule of the course
    Given the following "activities" exist:
      | activity | course | name  | content                                       |
      | page     | C1     | Rules | Late reports lose 10 points for each day. Reports more than four days late are not marked. |
    And Private AI has read the course "C1"
    And I am on the "C1" "Course" page logged in as "student1"
    And I click on "Open the AI assistant" "button"
    When I set the field "Ask a question about this course…" to "My report is 2 days late. How many points do I lose?"
    And I click on "Send" "button" in the "[data-region='form']" "css_element"
    Then I should see "20 points" in the ".local-privateai-calc" "css_element"
    And I should see "Calculated by Moodle, not written by AI." in the ".local-privateai-calc" "css_element"
    And I should see "Late reports lose 10 points for each day." in the ".local-privateai-calc" "css_element"
    And I should see "Rules" in the ".local-privateai-calc" "css_element"
    And I click on "Open in full page" "link" in the "[data-region='panel']" "css_element"
    And I should see "20 points" in the ".local-privateai-calc" "css_element"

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

  Scenario: Explore the material as a concept map
    Given I am on the "C1" "Course" page logged in as "student1"
    And I click on "Open the AI assistant" "button"
    And I should see "Flashcards"
    And "Concept map" "button" should not exist
    And the Private AI Engine answers the task "draw_map" with:
      """
      {"links": [{"from": "Mock from", "label": "Mock label", "to": "Mock to"}]}
      """
    And I am on the "C1" "Course" page logged in as "student1"
    And I click on "Open the AI assistant" "button"
    When I click on "Concept map" "button"
    Then I should see "Mock from"
    And I should see "Mock to"
