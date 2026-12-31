@block @block_privateai
Feature: Learn from mistakes and prepare the next lesson
  In order to help a class where it needs help
  As a teacher
  I need to see what was difficult, and learners need a second look at it

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Miller   |
      | student1 | James     | Carter   |
      | student2 | Aisha     | Khan     |
      | student3 | Tom       | Baker    |
      | student4 | Mia       | Rossi    |
      | student5 | Leo       | Novak    |
    And the following "courses" exist:
      | fullname   | shortname |
      | Statistics | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | student3 | C1     | student        |
      | student4 | C1     | student        |
      | student5 | C1     | student        |
    And the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | privateai | Course       | C1        | course-view-*   | side-pre      |

  @javascript @accessibility
  Scenario: A quiz becomes a warm-up for learners and ideas for the teacher
    Given a stand-in AI server is running
    And Private AI is ready to use
    And a Private AI Engine is connected
    And the Private AI Engine answers the task "brief_class" with:
      """
      {"entries": [{"question": 1, "reason": "Perhaps they mix up mean and median.", "idea": "Compare both for 20, 21, 22 and 900."}]}
      """
    And the following "activities" exist:
      | activity | name        | course | idnumber | grade |
      | quiz     | Median quiz | C1     | quiz1    | 10    |
    And the following "question categories" exist:
      | contextlevel    | reference | name |
      | Activity module | quiz1     | Quiz |
    And the following "questions" exist:
      | questioncategory | qtype     | name   | questiontext                   |
      | Quiz             | truefalse | Median | The median is the middle value |
    And quiz "Median quiz" contains the following questions:
      | question | page |
      | Median   | 1    |
    And user "student1" has attempted "Median quiz" with responses:
      | slot | response |
      | 1    | False    |
    And user "student2" has attempted "Median quiz" with responses:
      | slot | response |
      | 1    | False    |
    And user "student3" has attempted "Median quiz" with responses:
      | slot | response |
      | 1    | False    |
    And user "student4" has attempted "Median quiz" with responses:
      | slot | response |
      | 1    | False    |
    And user "student5" has attempted "Median quiz" with responses:
      | slot | response |
      | 1    | True     |
    When I am on the "C1" "Course" page logged in as "teacher1"
    And I click on "Prepare the next lesson" "link"
    Then I should see "Most difficult for 5 learners"
    And I should see "Wrong: 4 of 5 (80 %)"
    And I should see "Most frequent wrong answer (4 times): False"
    When I click on "Suggest ideas" "button"
    Then I should see "Compare both for 20, 21, 22 and 900."
    And I should see "the reasons are guesses"
    And the "region-main" "region" should meet accessibility standards
    When I am on the "C1" "Course" page logged in as "student1"
    And I should see "Questions for a short warm-up: 1"
    And I click on "Start the warm-up" "link"
    Then I should see "The median is the middle value"
    And I should not see "What you answered in the quiz"
    When I click on "Show the answer" "text"
    Then I should see "What you answered in the quiz"
    And the "region-main" "region" should meet accessibility standards
    When I press "I knew it"
    Then I should see "Done for today"
    And I am on the "C1" "block_privateai > Warmup" page logged in as "student5"
    And I should see "No question waits for you today."

  @javascript @accessibility
  Scenario: An exit ticket shows numbers and no names
    Given I am on the "C1" "block_privateai > Tickets" page logged in as "teacher1"
    When I click on "New exit ticket" "link"
    And I set the following fields to these values:
      | Title         | After the median |
      | id_text_0     | Which is even?   |
      | id_option_0_0 | Four             |
      | id_option_0_1 | Five             |
    And I press "Open for learners"
    Then I should see "Answers: 0."
    And I am on the "C1" "Course" page logged in as "student1"
    And I click on "Answer: After the median" "link"
    And I click on "Five" "radio"
    And I press "Send"
    And I should see "Your answer counts."
    And I should not see "Right answer"
    And I am on the "C1" "Course" page logged in as "student2"
    And I click on "Answer: After the median" "link"
    And I click on "Four" "radio"
    And I press "Send"
    When I am on the "C1" "block_privateai > Tickets" page logged in as "teacher1"
    And I click on "After the median" "link"
    Then I should see "You see the results once 3 learners have answered"
    And I am on the "C1" "Course" page logged in as "student3"
    And I click on "Answer: After the median" "link"
    And I click on "Four" "radio"
    And I press "Send"
    When I am on the "C1" "block_privateai > Tickets" page logged in as "teacher1"
    And I click on "After the median" "link"
    Then I should see "2 (67 %)"
    And I should not see "James"
    And the "region-main" "region" should meet accessibility standards
    When I press "Close now"
    Then I should see "Closed on"
    And I am on the "C1" "Course" page logged in as "student1"
    And I should not see "Answer: After the median"

  @javascript
  Scenario: A discussion is summarised with links to the posts
    Given a stand-in AI server is running
    And Private AI is ready to use
    And a Private AI Engine is connected
    And the Private AI Engine answers the task "summarize_discussion" with:
      """
      {"points": [{"text": "The median suits salaries.", "posts": [2, 3]}], "disagreements": [], "open": [], "unsupported": []}
      """
    And the following "activities" exist:
      | activity | name      | course | idnumber |
      | forum    | Questions | C1     | forum1   |
    And the following "mod_forum > discussions" exist:
      | user     | forum  | name            | message                   |
      | student1 | forum1 | Median or mean? | Which one is better here? |
    And the following "mod_forum > posts" exist:
      | user     | parentsubject   | subject | message       |
      | student2 | Median or mean? | One     | The median    |
      | student3 | Median or mean? | Two     | I agree       |
      | student4 | Median or mean? | Three   | Sometimes not |
      | student5 | Median or mean? | Four    | Thank you     |
    When I am on the "C1" "Course" page logged in as "teacher1"
    And I click on "Summarise a discussion" "link"
    And I click on "Summarise Median or mean?" "button"
    Then I should see "The median suits salaries."
    And "3" "link" should exist
    And I should see "it does not notice when a post is wrong"

  @javascript @accessibility
  Scenario: Themes in the answers of a feedback activity come with the answers
    Given a stand-in AI server is running
    And Private AI is ready to use
    And a Private AI Engine is connected
    And the Private AI Engine answers the task "find_themes" with:
      """
      {"good": [{"topic": "Exercises", "text": "They helped.", "answers": [1, 2], "unsupported": []}], "improve": [], "rest": [3, 4, 5]}
      """
    And the following "activities" exist:
      | activity | name          | course | idnumber | anonymous |
      | feedback | End of course | C1     | feed1    | 1         |
    And the following "mod_feedback > questions" exist:
      | activity | questiontype | label | name           |
      | feed1    | textarea     | q1    | What was good? |
    And the following "mod_feedback > responses" exist:
      | activity | user     | What was good? |
      | feed1    | student1 | The exercises  |
      | feed1    | student2 | The exercises  |
      | feed1    | student3 | The exercises  |
      | feed1    | student4 | The exercises  |
      | feed1    | student5 | The exercises  |
    When I am on the "C1" "Course" page logged in as "teacher1"
    And I click on "What people say in feedback" "link"
    And I click on "Find themes in the answers to: What was good?" "button"
    Then I should see "They helped."
    And I should see "Answers: 2"
    And I should see "so the numbers are rough"
    And I click on "Read the answers" "text"
    And I should see "The exercises"
    And the "region-main" "region" should meet accessibility standards

  @javascript
  Scenario: A learner does not get to the pages of the teacher by their address
    When I am on the "C1" "Course" page logged in as "student1"
    Then these pages of the course "C1" are open:
      | /blocks/privateai/warmup.php |
    And these pages of the course "C1" are closed:
      | /blocks/privateai/lesson.php      |
      | /blocks/privateai/tickets.php     |
      | /blocks/privateai/ticket_edit.php |
      | /blocks/privateai/discussions.php |
      | /blocks/privateai/opinions.php    |
    And I am on the "C1" "Course" page logged in as "teacher1"
    And these pages of the course "C1" are open:
      | /blocks/privateai/lesson.php      |
      | /blocks/privateai/tickets.php     |
      | /blocks/privateai/ticket_edit.php |
      | /blocks/privateai/discussions.php |
      | /blocks/privateai/opinions.php    |
