@local @local_aivideo @mod_bigbluebuttonbn @javascript
Feature: Transcripts of online classes
  In order to help people who missed an online class
  As a teacher
  I need transcripts of its recordings

  Background:
    Given the following "courses" exist:
      | fullname    | shortname |
      | Meteorology | MET1      |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Müller   |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | MET1   | editingteacher |
    And the following "activities" exist:
      | activity        | course | name          |
      | bigbluebuttonbn | MET1   | Live lectures |
    And the following "local_aivideo > class recordings" exist:
      | activity      | name                |
      | Live lectures | Clouds and rain     |
    And Private AI is ready to use
    And a media worker is connected

  Scenario: A teacher starts the transcript of an online class
    Given I am on the "MET1" "local_aivideo > Recordings" page logged in as "teacher1"
    And I should see "Live lectures" in the "Clouds and rain" "table_row"
    When I click on "Choose Clouds and rain" "checkbox"
    And I press "Create transcripts and captions"
    Then I should see "Recordings we are working on now: 1."
    And I should see "Waiting" in the "Clouds and rain" "table_row"

  Scenario: A teacher has new classes transcribed by themselves
    Given I am on the "MET1" "local_aivideo > Recordings" page logged in as "teacher1"
    When I set the field "Transcribe new recordings of online classes" to "1"
    And I press "Save changes"
    Then I should see "New recordings of online classes in this course get a transcript as soon as they are ready."
    And the field "Transcribe new recordings of online classes" matches value "1"
