@mod @mod_aisimulator @javascript
Feature: Practise a conversation in a simulation
  In order to be prepared for difficult conversations
  As a learner
  I need a partner who plays a role and feedback on what I said

  Background:
    Given the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Nursing  | NUR1      | 1                |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Müller   |
      | student1 | Aisha     | Khan     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | NUR1   | editingteacher |
      | student1 | NUR1   | student        |
    And Private AI is ready to use
    And the Private AI Engine answers the task "play_role" with:
      """
      {"text": "Mock reply"}
      """
    And the Private AI Engine answers the task "coach_entry" with:
      """
      {"text": "Mock advice", "sources": []}
      """
    And the Private AI Engine answers the task "assess_practice" with:
      """
      {"remark": "Mock remark", "points": 5, "quote": "", "summary": "Mock summary", "next": "Mock step", "complete": true}
      """

  Scenario: A teacher sets a simulation up from a template
    Given I log in as "teacher1"
    When I add a aisimulator activity to course "Nursing" section "1"
    Then the field "Role of the AI" matches value "A friendly and thorough oral examiner. You ask one question at a time. You begin with an easy one and go deeper with each answer: ask for reasons, examples, limits and counter-arguments. You never give the answer away. When an answer is wrong, ask a question that lets the learner notice it."
    And I set the field "Name" to "Late parcel"
    And I set the field "Goals" to "My own goals"
    And I set the field "Template" to "Upset customer"
    And I should see "A customer complains."
    And the field "id_critname_0" matches value "Listening"
    And the field "Goals" matches value "My own goals"
    And I press "Save and display"
    And I should see "Alex Morgan calls"
    And I should see "My own goals"
    And I should see "Finding the need (up to 10 points)"
    And I should see "No attempts wait for you."
    And "Try it out" "button" should exist

  Scenario: A learner talks and hands in, and the teacher releases the result
    Given the following "activities" exist:
      | activity    | course | name           | template | maxturns |
      | aisimulator | NUR1   | First aid talk | patient  | 4        |
    And I am on the "First aid talk" "aisimulator activity" page logged in as "student1"
    When I press "Start"
    Then I should see "Mock reply"
    And I should see "Turns left: 4."
    And "Hand in" "button" should not be visible
    And I set the field "Type what you want to say" to "When did it begin?"
    And I press "Send"
    And I should see "When did it begin?"
    And I should see "Turns left: 3."
    And the field "Type what you want to say" matches value ""
    And I press "Hand in"
    And I click on "Hand in" "button" in the "Hand in" "dialogue"
    And I should see "Your attempt is handed in."
    And I run all adhoc tasks
    And I am on the "First aid talk" "aisimulator activity" page logged in as "teacher1"
    And I should see "Attempts that wait for you: 1."
    And I click on "Show all attempts" "link"
    And I should see "Waits for you" in the "Aisha Khan" "table_row"
    And I click on "1" "link" in the "Aisha Khan" "table_row"
    And I should see "When did it begin?"
    And I set the field "id_given0" to "11"
    And I press "Release result"
    And I should see "Enter a number from 0 to 10."
    And I set the field "id_given0" to "10"
    And I set the field "id_remark0" to "Well asked!"
    And I press "Release result"
    And I should see "The learner can see the result now."
    And I should see "62.5%" in the "Aisha Khan" "table_row"
    And I am on the "First aid talk" "aisimulator activity" page logged in as "student1"
    And I click on "Attempt 1" "link"
    And I should see "Result: 62.5%"
    And I should see "Well asked!"

  Scenario: The partner is gone in the middle of a talk, and nothing is lost
    Given the following "activities" exist:
      | activity    | course | name           | template | maxturns |
      | aisimulator | NUR1   | First aid talk | patient  | 4        |
    And I am on the "First aid talk" "aisimulator activity" page logged in as "student1"
    And I press "Start"
    And I should see "Turns left: 4."
    And the AI server is off
    When I set the field "Type what you want to say" to "Is it <2 hours & getting worse?"
    And I press "Send"
    Then I should see "not available right now" in the "[data-region='asim-error']" "css_element"
    And I should not see "127.0.0.1"
    And I should see "Turns left: 4."
    And the field "Type what you want to say" matches value "Is it <2 hours & getting worse?"
    And the AI server is on again
    And I press "Send"
    And I should see "Is it <2 hours & getting worse?"
    And I should see "Turns left: 3."
    And I reload the page
    And I should see "Is it <2 hours & getting worse?"
    And I should see "Turns left: 3."

  Scenario: The session ends while a learner types, and the words are still there
    Given the following "activities" exist:
      | activity    | course | name           | template | maxturns |
      | aisimulator | NUR1   | First aid talk | patient  | 4        |
    And I am on the "First aid talk" "aisimulator activity" page logged in as "student1"
    And I press "Start"
    And the session of "student1" has ended
    When I set the field "Type what you want to say" to "When did it begin?"
    And I press "Send"
    Then "[data-region='asim-error']" "css_element" should be visible
    And the field "Type what you want to say" matches value "When did it begin?"

  Scenario: A learner keeps a logbook and a teacher deletes it
    Given the following "activities" exist:
      | activity    | course | name       | template |
      | aisimulator | NUR1   | My logbook | logbook  |
    And I am on the "My logbook" "aisimulator activity" page logged in as "student1"
    And I should see "Do not write the names of patients"
    When I press "Start"
    Then I should see "Entries left: 20."
    And I set the field "New entry" to "Today I dressed a wound."
    And I press "Save entry"
    And I should see "Mock advice"
    And I should see "Entries left: 19."
    And I am on the "My logbook" "aisimulator activity" page logged in as "teacher1"
    And I navigate to "Attempts" in current page administration
    And I click on "1" "link" in the "Aisha Khan" "table_row"
    And I should see "The learner still works on this attempt."
    And I press "Delete attempt"
    And I click on "Delete" "button" in the "Delete attempt" "dialogue"
    And I should see "The attempt is deleted."
    And I should see "There are no attempts yet."
