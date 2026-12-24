@local @local_aivideo @javascript
Feature: Transcripts and captions for recordings
  In order to follow recordings without sound
  As a learner
  I need captions in the player and a transcript to read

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

  Scenario: A teacher has a recording captioned and a learner uses the result
    Given a media worker is connected
    And I am on the "MET1" "local_aivideo > Recordings" page logged in as "teacher1"
    And I should see "No transcript yet" in the "moodle-logo.mp4" "table_row"
    When I click on "Choose moodle-logo.mp4" "checkbox"
    And I press "Create transcripts and captions"
    Then I should see "Recordings we are working on now: 1."
    And I should see "Waiting" in the "moodle-logo.mp4" "table_row"
    And the recordings have been transcribed
    And I am on the "MET1" "local_aivideo > Recordings" page
    And I should see "Captions ready" in the "moodle-logo.mp4" "table_row"
    And I am on the "Lecture 3" "resource activity" page logged in as "student1"
    And I should see "Captions ready"
    And the player should offer "English (automatic)" captions
    And I click on "Transcript" "link"
    And I should see "Transcript: moodle-logo.mp4"
    And I should see "Water evaporates."
    And I should not see "Delete transcript and captions"

  Scenario: A teacher deletes a transcript
    Given a media worker is connected
    And I am on the "MET1" "local_aivideo > Recordings" page logged in as "teacher1"
    And I click on "Choose moodle-logo.mp4" "checkbox"
    And I press "Create transcripts and captions"
    And the recordings have been transcribed
    And I am on the "MET1" "local_aivideo > Recordings" page
    When I click on "Transcript" "link" in the "moodle-logo.mp4" "table_row"
    And I press "Delete transcript and captions"
    And I click on "Delete" "button" in the "Delete transcript and captions" "dialogue"
    Then I should see "The transcript and its captions are deleted."
    And I am on the "MET1" "local_aivideo > Recordings" page
    And I should see "No transcript yet" in the "moodle-logo.mp4" "table_row"

  Scenario: Without a media worker the page says what is missing
    When I am on the "MET1" "local_aivideo > Recordings" page logged in as "teacher1"
    Then I should see "No media worker is connected yet"
    And "Create transcripts and captions" "button" should not exist

  Scenario: An answer leads to the moment in the recording
    Given the recording of "Lecture 3" has this transcript:
      | second | sentence |
      | 0      | Good morning everybody and welcome to the third lecture of this course. Last week we looked at how the sun warms the sea, how water rises into the air as vapour, and how it cools down there until small drops form around dust. We also measured the temperature on the roof of the institute, and compared the numbers with those of the weather service. Before we go on, please take out the table you filled in at home, because we need the last column of it in a moment. Then we turn to the sky. |
      | 4      | Cumulonimbus clouds bring thunderstorms and heavy rain. |
      | 8      | See you next week. |
    And Private AI has read the course "MET1"
    And I am on the "MET1" "Course" page logged in as "student1"
    And I click on "Open the AI assistant" "button"
    And I set the field "Ask a question about this course…" to "Which clouds bring thunderstorms?"
    And I click on "Send" "button" in the "[data-region='form']" "css_element"
    And I click on "Lecture 3, 0:04" "button" in the ".local-privateai-sources" "css_element"
    When I click on "Open Lecture 3, 0:04" "link" in the "Passage from: Lecture 3, 0:04" "dialogue"
    Then I should see "The recording is ready at 0:04."
    And the player should be at second "4"
    And "//*[@aria-current='true'][contains(., 'Cumulonimbus')]" "xpath_element" should exist
    And I click on "0:08" "link"
    And "//*[@aria-current='true'][contains(., 'See you next week')]" "xpath_element" should exist
