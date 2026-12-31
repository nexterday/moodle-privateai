@local @local_aitranslate
Feature: Offer course material in other languages
  In order to help learners who read another language more easily
  As a teacher
  I need translations that I check before anybody sees them

  Background:
    Given the following "courses" exist:
      | fullname  | shortname |
      | Geography | GEO       |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Müller   |
      | student1 | Ben       | Weber    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | GEO    | editingteacher |
      | student1 | GEO    | student        |
    And the following "activities" exist:
      | activity | course | name   | content                             |
      | page     | GEO    | Rivers | <p>Rivers move <b>sand</b>.</p>     |
      | page     | GEO    | Many   | <p>{mlang en}Hello{mlang}</p>       |
    And Private AI is ready to use
    And the Private AI Engine answers the task "translate_texts" with:
      """
      {"translations": [{"text": "Flüsse", "problems": []}, {"text": "Flüsse bewegen <1>Sand</1>.", "problems": ["figures"]}]}
      """

  @javascript @accessibility
  Scenario: Translate a page, check it and show it to learners
    Given I am on the "GEO" "local_aitranslate > translations" page logged in as teacher1
    And I set the field "Translate into" to "German"
    And I press "List the texts"
    And I should see "Already holds several languages"
    And I should see "Nobody who speaks German has checked"
    And the "#region-main" "css_element" should meet accessibility standards
    And I set the field "Rivers" to "1"
    And I press "Translate the chosen texts"
    And I should see "Waiting for its translation."
    And I run all adhoc tasks
    And I am on the "GEO" "local_aitranslate > translations" page
    And I set the field "Translate into" to "German"
    And I press "List the texts"
    And I should see "Ready for you to check."
    When I click on "Check Rivers" "link"
    And I should see "A number is different or missing."
    And the "#region-main" "css_element" should meet accessibility standards
    And I set the field "Translation of passage 1" to "Die Flüsse"
    And I press "Show to learners"
    And I should see "confirm that you have compared it"
    And the field "Translation of passage 1" matches value "Die Flüsse"
    And I set the field "I have compared the translation with the original." to "1"
    And I press "Show to learners"
    And I should see "Learners can read this translation now."
    And I log out
    And I am on the "Rivers" "page activity" page logged in as student1
    And I should see "translated with AI and checked by a teacher"
    And I click on "German" "link"
    Then I should see "Die Flüsse"
    And I should see "Sand" in the "article b" "css_element"
    And I should see "If anything is unclear, the original counts."
    And the "#region-main" "css_element" should meet accessibility standards
    And I click on "Show the original" "link"
    And I should see "Rivers move sand."

  @javascript
  Scenario: A learner does not get to the pages of the teacher by their address
    When I am on the "GEO" "Course" page logged in as "student1"
    Then these pages of the course "GEO" are closed:
      | /local/aitranslate/index.php |
    And I am on the "GEO" "Course" page logged in as "teacher1"
    And these pages of the course "GEO" are open:
      | /local/aitranslate/index.php |
