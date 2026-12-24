@mod @mod_quiz @quiz @quiz_privateai
Feature: Mark the same answers of a quiz together
  In order to mark a class once instead of thirty times
  As a teacher
  I need to see the same answers together

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Miller   |
      | student1 | James     | Carter   |
      | student2 | Aisha     | Khan     |
      | student3 | Tom       | Baker    |
      | student4 | Mia       | Rossi    |
    And the following "courses" exist:
      | fullname | shortname | groupmode |
      | Biology  | C1        | 1         |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | teacher1 | C1     | teacher |
      | student1 | C1     | student |
      | student2 | C1     | student |
      | student3 | C1     | student |
      | student4 | C1     | student |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Tuesday | C1     | G1       |
      | Friday  | C1     | G2       |
    And the following "group members" exist:
      | user     | group |
      | teacher1 | G1    |
      | student1 | G1    |
      | student2 | G1    |
      | student3 | G1    |
      | student4 | G2    |
    And the following "activities" exist:
      | activity | name       | course | idnumber | grade | groupmode |
      | quiz     | Cell quiz  | C1     | quiz1    | 10    | 1         |
    And the following "question categories" exist:
      | contextlevel    | reference | name |
      | Activity module | quiz1     | Quiz |
    And the following "questions" exist:
      | questioncategory | qtype | name      | questiontext                              | template |
      | Quiz             | essay | Organelle | Which part of the cell provides the energy? | editor   |
    And quiz "Cell quiz" contains the following questions:
      | question  | page | maxmark |
      | Organelle | 1    | 2       |
    And user "student1" has attempted "Cell quiz" with responses:
      | slot | response      |
      | 1    | Mitochondrion |
    And user "student2" has attempted "Cell quiz" with responses:
      | slot | response       |
      | 1    | mitochondrion. |
    And user "student3" has attempted "Cell quiz" with responses:
      | slot | response |
      | 1    | Nucleus  |
    And user "student4" has attempted "Cell quiz" with responses:
      | slot | response         |
      | 1    | Secret of Friday |

  @javascript @accessibility
  Scenario: Points for the same answers arrive in the quiz
    When I am on the "Cell quiz" "quiz_privateai > Report" page logged in as "teacher1"
    And I follow "Organelle"
    Then I should see "2 answers"
    And I should see "mitochondrion."
    And I should not see "James"
    And I should not see "Secret of Friday"
    And the ".quiz-privateai" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I set the field "Points for all chosen answers (up to 2)" in the "Mitochondrion" "quiz_privateai > Answer" to "3"
    And I click on "Save points for this answer" "button" in the "Mitochondrion" "quiz_privateai > Answer"
    And I should see "Please enter points from 0 to 2. Nothing was saved."
    And I set the field "Points for all chosen answers (up to 2)" in the "Mitochondrion" "quiz_privateai > Answer" to "2"
    And I set the field "Comment for the learners (optional)" in the "Mitochondrion" "quiz_privateai > Answer" to "Well done"
    And I click on "Save points for this answer" "button" in the "Mitochondrion" "quiz_privateai > Answer"
    And I should see "2 answers got 2 points."
    And I should not see "Mitochondrion"
    And I should see "Nucleus"
    And I follow "Show all answers"
    And I should see "2 with 2 points by hand"
    And I log out
    And I am on the "Cell quiz" "quiz activity" page logged in as "student2"
    And I follow "Review"
    And I should see "Well done"
