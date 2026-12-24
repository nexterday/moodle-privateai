@editor @editor_tiny @tiny @tiny_aivideo @javascript
Feature: Insert a finished video into a text
  In order to show learners a video I made
  As a teacher
  I need to put it into a page from the editor

  Background:
    Given Private AI is ready to use
    And the following "courses" exist:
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
    And the following "activities" exist:
      | activity | course | idnumber | name    | contentformat | content            |
      | page     | MET1   | P1       | Weather | 1             | <p>About rain.</p> |

  Scenario: A teacher inserts a video and a learner watches it with captions
    Given a media worker that reads aloud is connected
    And a video worker is connected
    And the Private AI Engine answers the task "plan_drawing" with:
      """
      {"drawing": {"kind": "flow", "items": [], "points": []}}
      """
    And the following "local_aivideo > storyboards" exist:
      | course | user     | title | language |
      | MET1   | teacher1 | Rain  | de       |
    And the video "Rain" has been made
    And I am on the "P1" "page activity editing" page logged in as "teacher1"
    When I click on the "Insert a video made with Private AI" button for the "Page content" TinyMCE editor
    And the "Insert video" "button" should be disabled
    And I click on "Rain" "radio" in the "Insert a video made with Private AI" "dialogue"
    And I click on "Insert video" "button" in the "Insert a video made with Private AI" "dialogue"
    And "Insert a video made with Private AI" "dialogue" should not exist
    And I press "Save and display"
    Then the player should offer "German" captions
    And I am on the "P1" "Activity" page logged in as "student1"
    And the player should offer "German" captions

  Scenario: Without a finished video the dialogue leads to the wizard
    Given I am on the "P1" "page activity editing" page logged in as "teacher1"
    When I click on the "Insert a video made with Private AI" button for the "Page content" TinyMCE editor
    Then I should see "This course has no finished video yet." in the "Insert a video made with Private AI" "dialogue"
    And "Make a video" "link" should exist in the "Insert a video made with Private AI" "dialogue"
    And the "Insert video" "button" should be disabled
