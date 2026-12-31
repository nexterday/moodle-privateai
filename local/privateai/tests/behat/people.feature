@local @local_privateai @javascript
Feature: Everybody finds what belongs to their role and nothing else
  In order to trust the assistant with a course
  As a person with a role in it
  I need my own tools, and must not reach those of others by their address

  Background:
    Given the following "courses" exist:
      | fullname         | shortname | groupmode |
      | Statistics A & B | C1        | 1         |
      | Biology          | C2        | 0         |
    And the following "users" exist:
      | username   | firstname | lastname |
      | student1   | James     | Carter   |
      | student2   | Aisha     | O'Neill  |
      | assistant1 | Tom       | Frei     |
      | teacher1   | Lena      | Miller   |
      | manager1   | Ines      | Okafor   |
      | outsider1  | Paul      | Novak    |
    And the following "course enrolments" exist:
      | user       | course | role           |
      | student1   | C1     | student        |
      | student2   | C1     | student        |
      | assistant1 | C1     | teacher        |
      | teacher1   | C1     | editingteacher |
      | outsider1  | C2     | editingteacher |
    And the following "system role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And the following "groups" exist:
      | name    | course | idnumber | participation |
      | Monday  | C1     | MON      | 1             |
      | Tuesday | C1     | TUE      | 1             |
      | Chat    | C1     | CHAT     | 0             |
    And the following "group members" exist:
      | user       | group |
      | student1   | MON   |
      | assistant1 | MON   |
      | student2   | TUE   |
      | student1   | CHAT  |
      | student2   | CHAT  |
      | assistant1 | CHAT  |
    And the following "activities" exist:
      | activity | course | name          | content                                             |
      | page     | C1     | Mean & median | The median is the middle value of an ordered list. |
    And Private AI is ready to use
    And Private AI has read the course "C1"

  Scenario: A learner reaches the assistant and no page of the staff
    When I am on the "C1" "Course" page logged in as "student1"
    Then these pages of the course "C1" are open:
      | /local/privateai/index.php     |
      | /local/privateai/questions.php |
    And these pages of the course "C1" are closed:
      | /local/privateai/insights.php         |
      | /local/privateai/grades.php           |
      | /local/privateai/quizgen.php          |
      | /local/privateai/golden_questions.php |
      | /local/privateai/course_settings.php  |
      | /local/privateai/coursebuilder.php    |
      | /local/privateai/improve.php          |
      | /local/privateai/library.php          |
      | /local/privateai/fill.php             |
      | /local/privateai/xray.php             |
      | /local/privateai/connections.php      |
      | /local/privateai/settings_studio.php  |

  Scenario: An assistant who marks work sees figures and grades, and changes nothing
    When I am on the "C1" "Course" page logged in as "assistant1"
    Then these pages of the course "C1" are open:
      | /local/privateai/index.php     |
      | /local/privateai/questions.php |
      | /local/privateai/insights.php  |
      | /local/privateai/grades.php    |
    And these pages of the course "C1" are closed:
      | /local/privateai/quizgen.php          |
      | /local/privateai/golden_questions.php |
      | /local/privateai/course_settings.php  |
      | /local/privateai/coursebuilder.php    |
      | /local/privateai/improve.php          |
      | /local/privateai/library.php          |
      | /local/privateai/xray.php             |
      | /local/privateai/connections.php      |

  Scenario: A teacher shapes the own course and no other one
    When I am on the "C1" "Course" page logged in as "teacher1"
    Then these pages of the course "C1" are open:
      | /local/privateai/insights.php         |
      | /local/privateai/grades.php           |
      | /local/privateai/quizgen.php          |
      | /local/privateai/golden_questions.php |
      | /local/privateai/course_settings.php  |
      | /local/privateai/improve.php          |
      | /local/privateai/library.php          |
    And these pages of the course "C1" are closed:
      | /local/privateai/xray.php            |
      | /local/privateai/connections.php     |
      | /local/privateai/settings_studio.php |
    And these pages of the course "C2" are closed:
      | /local/privateai/index.php           |
      | /local/privateai/questions.php       |
      | /local/privateai/insights.php        |
      | /local/privateai/grades.php          |
      | /local/privateai/quizgen.php         |
      | /local/privateai/course_settings.php |

  Scenario: The manager looks after the service, and the servers stay with the administrator
    When I am on the "C1" "Course" page logged in as "manager1"
    Then these pages of the course "C1" are open:
      | /local/privateai/insights.php       |
      | /local/privateai/course_settings.php |
      | /local/privateai/xray.php           |
      | /local/privateai/missioncontrol.php |
    And these pages of the course "C1" are closed:
      | /local/privateai/settings_studio.php |
      | /local/privateai/setup.php           |

  Scenario: In separate groups an assistant explains grades of the own group only
    Given the following "grade items" exist:
      | itemname | course | grademax |
      | Midterm  | C1     | 100      |
    And the following "grade grades" exist:
      | gradeitem | user     | grade |
      | Midterm   | student1 | 78    |
      | Midterm   | student2 | 91    |
    When I am on the "C1" "Course" page logged in as "assistant1"
    And I navigate to "Explain a grade" in current page administration
    Then the "Learner" select box should contain "James Carter"
    And the "Learner" select box should not contain "Aisha O'Neill"
    And I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Explain a grade" in current page administration
    And the "Learner" select box should contain "James Carter"
    And the "Learner" select box should contain "Aisha O'Neill"

  Scenario: A question reaches the teachers of the own group and nobody else
    Given I am on the "C1" "Course" page logged in as "student2"
    And I click on "Open the AI assistant" "button"
    And I set the field "Ask a question about this course…" to "Is the test on <Monday> or Tuesday?"
    And I click on "Send" "button" in the "[data-region='form']" "css_element"
    And I click on "Ask your teacher" "button"
    And I click on "Send to your teacher" "button"
    And I should see "Sent. You get a message when your teacher answers."
    When I am on the "C1" "local_privateai > Questions to the teacher" page logged in as "assistant1"
    Then I should see "No open questions."
    And I should not see "Is the test on"
    And I am on the "C1" "local_privateai > Questions to the teacher" page logged in as "teacher1"
    And I should see "Is the test on <Monday> or Tuesday?"

  Scenario: In a hurry, a learner presses Enter twice, reloads the page and finds one question
    Given I am on the "C1" "Course" page logged in as "student1"
    And I click on "Open the AI assistant" "button"
    When I set the field "Ask a question about this course…" to "What is the median?"
    And I press Enter twice in the question field
    Then I should see "Mock answer: What is the median?" in the "[data-region='messages']" "css_element"
    And I click on "Open in full page" "link" in the "[data-region='panel']" "css_element"
    And I reload the page
    And I should see "Mock answer: What is the median?" in the "[data-region='messages']" "css_element"
    And "(//*[contains(@class, 'local-privateai-msg-user')])[1]" "xpath_element" should exist
    And "(//*[contains(@class, 'local-privateai-msg-user')])[2]" "xpath_element" should not exist

  Scenario: Names with special characters look the way they were written
    When I am on the "C1" "local_privateai > AI settings" page logged in as "teacher1"
    Then I should see "Mean & median"
    And I should not see "&amp;"
    And I am on the "C1" "Course" page
    And I click on "Open the AI assistant" "button"
    And I click on "Open in full page" "link" in the "[data-region='panel']" "css_element"
    And I should see "Statistics A & B"
    And I should not see "&amp;"
