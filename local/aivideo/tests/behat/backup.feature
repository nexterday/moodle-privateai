@local @local_aivideo @javascript
Feature: Transcripts and audio versions in copies of activities
  In order to reuse my material
  As a teacher
  I need copies that keep their captions and audio versions

  Background:
    Given the following "courses" exist:
      | fullname    | shortname |
      | Meteorology | MET1      |
      | Climate     | CLI1      |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Müller   |
      | student1 | Aisha     | Khan     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | MET1   | editingteacher |
      | student1 | MET1   | student        |
      | student1 | CLI1   | student        |
    And I log in as "admin"
    And the following "activities" exist:
      | activity | course | name      | defaultfilename                                     | uploaded | display |
      | resource | MET1   | Lecture 3 | lib/editor/tiny/tests/behat/fixtures/moodle-logo.mp4 | 1        | 1       |
    And I log out
    And Private AI is ready to use

  Scenario: The copy of a recording has its transcript and chapters
    Given the recording of "Lecture 3" has this transcript:
      | second | sentence                       |
      | 0      | Water evaporates over the sea. |
      | 4      | Now to thunderstorms.          |
    And the recording of "Lecture 3" has these chapters:
      | second | title           | question          |
      | 0      | The water cycle | Why does it rain? |
      | 4      | Thunderstorms   |                   |
    And I log in as "teacher1"
    And I am on "Meteorology" course homepage with editing mode on
    When I duplicate "Lecture 3" activity
    Then I should see "Lecture 3 (copy)"
    And I am on the "Lecture 3 (copy)" "resource activity" page logged in as "student1"
    And I click on "Transcript" "link"
    And I should see "Now to thunderstorms."
    And "The water cycle" "link" should exist
    And I should see "Why does it rain?"

  Scenario: An imported book can be listened to in the other course
    Given the following "activities" exist:
      | activity | course | name    | idnumber |
      | book     | MET1   | Weather | book1    |
    And the following "mod_book > chapters" exist:
      | book    | title  | content                   | pagenum |
      | Weather | Clouds | Clouds are made of drops. | 1       |
    And a media worker that reads aloud is connected
    And I am on the "Weather" "book activity" page logged in as "teacher1"
    And I press "Create audio version"
    And the recordings have been transcribed
    And I log out
    And I log in as "admin"
    When I import "Meteorology" course into "Climate" course using this options:
      | Initial | Include permission overrides | 0 |
    And I log out
    And I am on the "CLI1" "Course" page logged in as "student1"
    And I click on "Weather" "link" in the "region-main" "region"
    Then I should see "Clouds are made of drops."
    And I should be able to listen to the text
