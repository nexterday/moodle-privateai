@local @local_paperexams @javascript @_file_upload
Feature: Mark an exam that was written on paper
  In order to mark handwritten exams together with everything else
  As a teacher
  I need scans in the right order next to the points

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tom       | Teacher  |
      | teacher2 | Tina      | Teacher  |
      | student1 | Anna      | One      |
    And the following "courses" exist:
      | fullname | shortname |
      | Physics  | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | teacher2 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | name | course | idnumber | grade |
      | assign   | Exam | C1     | exam1    | 10    |

  @accessibility
  Scenario: From the scan to the answer after a second look
    Given I am on the "exam1" "assign activity" page logged in as "teacher1"
    When I navigate to "Exams on paper" in current page administration
    And I set the following fields to these values:
      | Pages of each booklet | 1 |
      | reviewuntil[enabled]  | 1 |
      | reviewuntil[year]     | ##tomorrow##%Y## |
      | reviewuntil[month]    | ##tomorrow##%B## |
      | reviewuntil[day]      | ##tomorrow##%d## |
    And I press "Save changes"
    Then I should see "There are no numbers yet."
    When I set the field "Spare booklets" to "0"
    And I press "Give numbers"
    Then I should see "New numbers: 1"
    And the page should meet accessibility standards
    When I follow "Upload scans"
    Then I should see "Leave out cover sheets and pages with names"
    And I should see "without AI"
    When I upload "local/paperexams/tests/fixtures/page.jpg" file to "Scans" filemanager
    And I press "Upload scans"
    And I run all adhoc tasks
    And I reload the page
    Then I should see "Pages that need you (1)"
    And the page should meet accessibility standards
    When I set the field "Page" to "1"
    And I set the field with xpath "//input[starts-with(@name, 'booklet[')]" to "1"
    And I press "Save places"
    Then I should see "Pages with a place: 1."
    And I should not see "Pages that need you"
    When I follow "Mark booklet 1"
    Then I should see "Booklet 1: Anna One"
    And I should see "Points count at once"
    And the page should meet accessibility standards
    When I set the field "Points, at most 10" to "11"
    And I press "Save"
    Then I should see "These points are not possible."
    When I set the field "Points, at most 10" to "6"
    And I press "Save and next"
    Then I should see "Points for booklet 1 were saved."
    And I should see "Marked."

    When I am on the "exam1" "assign activity" page logged in as "student1"
    And I follow "See the scans of your exam"
    Then I should see "Your result: 6"
    And the page should meet accessibility standards
    When I set the following fields to these values:
      | Which part | Task 2               |
      | Why        | The unit is written. |
    And I press "Ask for a second look"
    Then I should see "Your request was sent."
    And I should see "No answer yet."

    When I am on the "exam1" "assign activity" page logged in as "teacher2"
    And I navigate to "Exams on paper" in current page administration
    And I follow "Task 2, booklet 1"
    Then I should see "The unit is written."
    And I should not see "Points of the whole exam now"
    And I should not see "You gave the first points"
    When I set the following fields to these values:
      | Your points for this part | 2 |
      | Most points for this part | 3 |
    And I press "Save second look"
    Then I should see "2 of 3"
    And I should see "Points of the whole exam now"
    And the page should meet accessibility standards
    When I set the field "Answer to the learner" to "You are right, one point more."
    And I press "Send answer"
    Then I should see "The learner has the answer."
    When I am on the "exam1" "assign activity" page logged in as "student1"
    And I follow "See the scans of your exam"
    Then I should see "You are right, one point more."

  @accessibility
  Scenario: Points suggested by a model count only after a teacher has decided
    Given Private AI is ready to use
    And the Private AI Engine answers the task "suggest_points" with:
      """
      {"criteria": [
        {"points": 2, "level": 0, "quote": "I = 0.3 A", "reason": "The current is right.", "doubtful": false},
        {"points": 1, "level": 0, "quote": "", "reason": "The unit is there.", "doubtful": true}
      ]}
      """
    And the following config values are set as admin:
      | suggestions | 1 | local_paperexams |
    And the following "activities" exist:
      | activity | name    | course | idnumber | grade | advancedgradingmethod_submissions |
      | assign   | Circuit | C1     | exam2    | 3     | guide                             |
    And I am on the "exam2" "assign activity" page logged in as "teacher1"
    And I go to "Circuit" advanced grading definition page
    And I set the following fields to these values:
      | Name | Guide |
    And I define the following marking guide:
      | Criterion name | Description for students | Description for markers | Maximum score |
      | Current        | 0.3 A                    | With the way            | 2             |
      | Unit           | Ampere                   | A                       | 1             |
    And I press "Save marking guide and make it ready"
    When I am on the "exam2" "assign activity" page
    And I navigate to "Exams on paper" in current page administration
    And I set the field "Pages of each booklet" to "1"
    And I set the field "Have points suggested for this exam" to "Show them while I mark"
    And I press "Save changes"
    Then I should see "Enter the questions of the exam"
    When I set the field "Questions and expected answers" to "Calculate the current."
    And I press "Save changes"
    And I set the field "Spare booklets" to "0"
    And I press "Give numbers"
    And I follow "Upload scans"
    And I upload "local/paperexams/tests/fixtures/page.jpg" file to "Scans" filemanager
    And I press "Upload scans"
    And I run all adhoc tasks
    And I reload the page
    And I set the field "Page" to "1"
    And I set the field with xpath "//input[starts-with(@name, 'booklet[')]" to "1"
    And I press "Save places"
    And I follow "Check the text of booklet 1"
    Then I should see "Take out everything that is crossed out"
    And I should see "have not been tried with the model"
    And the page should meet accessibility standards
    When I set the field "What the learner wrote" to "I = 0.3 A"
    And I press "Suggest points"
    Then I should see "Confirm this first."
    When I click on "I have compared the text with the scan and taken out what is crossed out." "checkbox"
    And I press "Suggest points"
    Then I should see "Points for booklet 1 will be suggested in the background."
    When I run all adhoc tasks
    And I reload the page
    Then I should see "2 of 2"
    And I should see "The model named no passage for these points."
    # The marking guide of Moodle below it does not pass the check before 5.2.
    And the "[data-region='local-paperexams-suggestions']" "css_element" should meet accessibility standards
    When I click on "Use this: Current" "button"
    Then I should see "Filled in: Current."
    And the field with xpath "//input[contains(@name, '[score]')][1]" matches value "2"
    When I press "Save"
    # The other criterion still needs a decision.
    Then I should not see "Points for booklet 1 were saved."
    When I click on "Use this: Unit" "button"
    And I should see "Filled in: Unit."
    And I press "Save"
    Then I should see "Points for booklet 1 were saved."
    When I am on the "exam2" "assign activity" page
    And I navigate to "Exams on paper" in current page administration
    And I follow "Compare suggested points with yours"
    Then I should see "The suggestions could be seen before the points were given: 1"
    And I should see "There is nothing to compare yet."
    When I am on the "exam2" "assign activity" page logged in as "student1"
    And I follow "See the scans of your exam"
    Then I should see "An AI model suggested points for your exam."

  @accessibility
  Scenario: Hidden suggestions are compared with the points of the teacher
    Given Private AI is ready to use
    And the Private AI Engine answers the task "suggest_points" with:
      """
      {"criteria": [{"points": 2, "level": 0, "quote": "I = 0.3 A", "reason": "The current is right.", "doubtful": false}]}
      """
    And the following config values are set as admin:
      | suggestions | 1 | local_paperexams |
    And the following "activities" exist:
      | activity | name    | course | idnumber | grade | advancedgradingmethod_submissions |
      | assign   | Circuit | C1     | exam3    | 2     | guide                             |
    And I am on the "exam3" "assign activity" page logged in as "teacher1"
    And I go to "Circuit" advanced grading definition page
    And I set the following fields to these values:
      | Name | Guide |
    And I define the following marking guide:
      | Criterion name | Description for students | Description for markers | Maximum score |
      | Current        | 0.3 A                    | With the way            | 2             |
    And I press "Save marking guide and make it ready"
    When I am on the "exam3" "assign activity" page
    And I navigate to "Exams on paper" in current page administration
    And I set the field "Pages of each booklet" to "1"
    And I set the field "Have points suggested for this exam" to "Only compare: hidden until I have given my points"
    And I set the field "Questions and expected answers" to "Calculate the current."
    And I press "Save changes"
    And I set the field "Spare booklets" to "0"
    And I press "Give numbers"
    And I follow "Upload scans"
    And I upload "local/paperexams/tests/fixtures/page.jpg" file to "Scans" filemanager
    And I press "Upload scans"
    And I run all adhoc tasks
    And I reload the page
    And I set the field "Page" to "1"
    And I set the field with xpath "//input[starts-with(@name, 'booklet[')]" to "1"
    And I press "Save places"
    And I follow "Check the text of booklet 1"
    And I set the field "What the learner wrote" to "I = 0.3 A"
    And I click on "I have compared the text with the scan and taken out what is crossed out." "checkbox"
    And I press "Suggest points"
    And I run all adhoc tasks
    And I reload the page
    Then I should see "Points were suggested, but they stay hidden while you mark."
    And I should not see "The current is right."
    When I set the field with xpath "//input[contains(@name, '[score]')][1]" to "1"
    And I press "Save"
    Then I should see "Points for booklet 1 were saved."
    When I follow "Compare suggested points with yours"
    Then I should see "0 of 1 points for a criterion were the same (0 %)."
    And I should see "The current is right."
    And I should see "With fewer than 20, chance can decide the result."
    And the "[data-region='local-paperexams-compare']" "css_element" should meet accessibility standards
