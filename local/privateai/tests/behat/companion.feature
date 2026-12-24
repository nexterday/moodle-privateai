@local @local_privateai @javascript
Feature: Give the assistant the script of a SCORM package
  In order to have questions about a SCORM package answered
  As a teacher
  I need to add its script, which learners do not see

  @_file_upload
  Scenario: Add a script in the settings of the activity
    Given the following "courses" exist:
      | fullname | shortname |
      | Weather  | C1        |
    And the following "activities" exist:
      | activity | course | idnumber | name      |
      | scorm    | C1     | S1       | Volcanoes |
      | page     | C1     | P1       | Notes     |
    And Private AI is ready to use
    When I am on the "S1" "scorm activity editing" page logged in as "admin"
    And I expand all fieldsets
    And I upload "lib/tests/fixtures/empty.txt" file to "Script or transcript of this activity" filemanager
    And I press "Save and return to course"
    And I am on the "S1" "scorm activity editing" page
    And I expand all fieldsets
    Then I should see "empty.txt"
    And I am on the "P1" "page activity editing" page
    And I expand all fieldsets
    And I should not see "Script or transcript of this activity"
