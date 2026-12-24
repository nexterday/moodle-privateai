@local @local_aivideo @javascript
Feature: Chapters and questions in recordings
  In order to stay with a long recording
  As a learner
  I need chapters, and questions that make me think

  Background:
    Given the following "courses" exist:
      | fullname    | shortname |
      | Meteorology | MET1      |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Müller   |
      | student1 | Aisha     | Khan     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | MET1   | editingteacher |
      | student1 | MET1   | student        |
    And I log in as "admin"
    And the following "activities" exist:
      | activity | course | name      | defaultfilename                                     | uploaded | display |
      | resource | MET1   | Lecture 3 | lib/editor/tiny/tests/behat/fixtures/moodle-logo.mp4 | 1        | 1       |
    And I log out
    And Private AI is ready to use
    And the Private AI Engine answers the task "find_chapters" with:
      """
      {"next": 4, "chapters": [{"sentence": 0, "title": "Mock title", "question": "Mock question"}]}
      """
    And the recording of "Lecture 3" has this transcript:
      | second | sentence                      |
      | 0      | Water evaporates over the sea. |
      | 2      | The vapour rises and cools.   |
      | 4      | Now to thunderstorms.         |
      | 8      | See you next week.            |

  Scenario: A teacher has chapters suggested, checks them and shows the question
    Given I am on the "Lecture 3" "resource activity" page logged in as "teacher1"
    And I click on "Transcript" "link"
    And I click on "Chapters and questions" "link"
    When I press "Suggest chapters and questions"
    Then I should see "We are reading the transcript now."
    And I should see "Waiting"
    And the recordings have been transcribed
    And I am on the "Lecture 3" "resource activity" page
    And I click on "Transcript" "link"
    And I should see "Mock title"
    And I should see "Questions that learners do not see yet: 1."
    And I should not see "Mock question"
    And I click on "Check chapters and questions" "link"
    And I set the field "Title of the chapter" to "The water cycle"
    And I set the field "Question at the end of the chapter" to "Why does it rain?"
    And I press "Save and show all questions"
    And I should see "Changes saved"
    And I should see "The water cycle"
    And I should see "Why does it rain?"
    And I should not see "Questions that learners do not see yet"

  Scenario: The recording stops for a question and the learner gets feedback
    Given the recording of "Lecture 3" has these chapters:
      | second | title           | question          |
      | 0      | The water cycle | Why does it rain? |
      | 4      | Thunderstorms   |                   |
    And I am on the "Lecture 3" "resource activity" page logged in as "student1"
    And I click on "Transcript" "link"
    And I should not see "Chapters and questions"
    When I click on "The water cycle" "link"
    Then the player should stop at second "4" for a question
    And I set the field "Your answer" to "Vapour cools and forms drops."
    And I press "Check my answer"
    And I should see "Mock" in the ".filter-privateai-result" "css_element"
    And I click on "Thunderstorms" "link"
    And "//*[@aria-current='true'][contains(., 'Now to thunderstorms')]" "xpath_element" should exist

  @accessibility
  Scenario: The pages for recordings are accessible
    Given a media worker is connected
    And the recording of "Lecture 3" has these chapters:
      | second | title           | question          |
      | 0      | The water cycle | Why does it rain? |
      | 4      | Thunderstorms   |                   |
    When I am on the "MET1" "local_aivideo > Recordings" page logged in as "teacher1"
    Then the "region-main" "region" should meet accessibility standards
    And I click on "Transcript" "link" in the "moodle-logo.mp4" "table_row"
    And the "region-main" "region" should meet accessibility standards
    And I click on "Chapters and questions" "link"
    And the "region-main" "region" should meet accessibility standards
