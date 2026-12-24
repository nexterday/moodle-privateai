@local @local_aivideo @javascript
Feature: Listen to pages and books
  In order to learn on the way or when reading is hard
  As a learner
  I need to hear the texts of my course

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
    And the following "activities" exist:
      | activity | course | name            | idnumber | content                           |
      | page     | MET1   | The water cycle | page1    | Water evaporates. Then it rains.  |
      | book     | MET1   | Weather         | book1    |                                   |
    And the following "mod_book > chapters" exist:
      | book    | title  | content                 | pagenum |
      | Weather | Clouds | Clouds are made of drops. | 1     |
      | Weather | Storms | Storms bring heavy rain.  | 2     |
    And Private AI is ready to use

  Scenario: A teacher creates the audio version of a page, a learner plays it, and the teacher deletes it
    Given a media worker that reads aloud is connected
    And I am on the "The water cycle" "page activity" page logged in as "teacher1"
    When I press "Create audio version"
    Then I should see "We are reading the text aloud now."
    And I should see "Waiting" in the "[data-region='lav-listen']" "css_element"
    And the recordings have been transcribed
    And I am on the "The water cycle" "page activity" page logged in as "student1"
    And I should be able to listen to the text
    And I should see "Read by a computer voice."
    And I should not see "Delete audio version"
    And I am on the "The water cycle" "page activity" page logged in as "teacher1"
    And I press "Delete audio version"
    And I click on "Delete" "button" in the "Delete audio version" "dialogue"
    And I should see "The audio version is deleted."
    And "Create audio version" "button" should exist

  Scenario: All chapters of a book get an audio version
    Given a media worker that reads aloud is connected
    And I am on the "Weather" "book activity" page logged in as "teacher1"
    When I press "Create for all chapters"
    Then I should see "Chapters we are working on now: 2."
    And the recordings have been transcribed
    And I am on the "Weather" "book activity" page logged in as "student1"
    And I should be able to listen to the text
    And I click on "Storms" "link" in the "Table of contents" "block"
    And I should see "Storms bring heavy rain."
    And I should be able to listen to the text

  Scenario: Without a voice nothing is offered
    When I am on the "The water cycle" "page activity" page logged in as "teacher1"
    Then I should see "Then it rains."
    And I should not see "Create audio version"

  Scenario: When the text changes, the old audio version is not played any more
    Given a media worker that reads aloud is connected
    And I am on the "The water cycle" "page activity" page logged in as "teacher1"
    And I press "Create audio version"
    And the recordings have been transcribed
    And I am on the "The water cycle" "page activity editing" page
    And I set the field "Page content" to "Water freezes. Then it snows."
    When I press "Save and display"
    Then I should see "The text has changed, so learners cannot play the old audio version any more."
    And "Create audio version" "button" should exist
    And I am on the "The water cycle" "page activity" page logged in as "student1"
    And I should see "Then it snows."
    And I should not see "Listen to this text"

  @accessibility
  Scenario: The player above a text is accessible
    Given a media worker that reads aloud is connected
    And I am on the "The water cycle" "page activity" page logged in as "teacher1"
    And the "[data-region='lav-listen']" "css_element" should meet accessibility standards
    When I press "Create audio version"
    And the recordings have been transcribed
    And I am on the "The water cycle" "page activity" page
    Then I should be able to listen to the text
    And the "[data-region='lav-listen']" "css_element" should meet accessibility standards
