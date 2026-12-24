@local @local_aivideo @javascript
Feature: Follow audio and video jobs
  In order to know when my recordings are ready
  As a teacher
  I need to see the jobs of my course and stop those I no longer need

  Background:
    Given the following "courses" exist:
      | fullname    | shortname |
      | Meteorology | MET1      |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Müller   |
      | teacher2 | James     | Carter   |
      | student1 | Aisha     | Khan     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | MET1   | editingteacher |
      | teacher2 | MET1   | editingteacher |
      | student1 | MET1   | student        |
    And the following "local_aivideo > jobs" exist:
      | course | user     | title             | status  | jobkind    | errormessage           |
      | MET1   | teacher1 | Clouds and rain   | queued  | transcribe |                        |
      | MET1   | teacher2 | Wind and weather  | failed  | transcribe | The file has no sound. |

  Scenario: A teacher follows the jobs of the course and cancels one
    Given Private AI is ready to use
    When I am on the "MET1" "local_aivideo > Jobs" page logged in as "teacher1"
    Then I should see "No media worker is connected yet"
    And the following should exist in the "reportbuilder-table" table:
      | Title            | Kind                    | Status  | Started by   |
      | Clouds and rain  | Transcript and captions | Waiting | Lena Müller  |
      | Wind and weather | Transcript and captions | Failed  | James Carter |
    And I should see "The file has no sound." in the "Wind and weather" "table_row"
    And I press "Cancel" action in the "Clouds and rain" report row
    And I should see "The job is cancelled."
    And I should see "Cancelled" in the "Clouds and rain" "table_row"

  Scenario: Teachers are told when Private AI is switched off
    When I am on the "MET1" "local_aivideo > Jobs" page logged in as "teacher1"
    Then I should see "Private AI is switched off at the moment."
