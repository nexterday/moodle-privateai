@local @local_aivideo @javascript
Feature: Plan a video from course material
  In order to explain something with a video
  As a teacher
  I need a storyboard made from my material that I can change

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
      | activity | course | name            | content               |
      | page     | MET1   | The water cycle | Water evaporates here |
    And Private AI is ready to use
    And the Private AI Engine answers the task "plan_video" with:
      """
      {"title": "Mock title", "scenes": [{"title": "Sea", "goal": "Mock goal", "type": "slide", "image": ""}]}
      """
    And the Private AI Engine answers the task "write_scenes" with:
      """
      {"scenes": [{"title": "Sea", "type": "slide", "image": "", "narration": "Mock narration", "points": [], "visual": ""}]}
      """
    And the Private AI Engine answers the task "plan_drawing" with:
      """
      {"drawing": {"kind": "flow", "items": [{"label": "Sea", "text": "", "value": 0}, {"label": "Cloud", "text": "", "value": 0}],
      "points": [], "xlabel": "", "ylabel": ""}}
      """

  Scenario: A teacher goes through the wizard and gets a storyboard
    Given I am on the "MET1" "course" page logged in as "teacher1"
    When I navigate to "Make a video" in current page administration
    Then I should see "What should the video explain?"
    And I should not see "Activities of this course"
    And "Plan my video" "button" should not be visible
    # The request is missing, so the wizard comes back to the first step.
    And I click on "3. Style" "button"
    And I press "Plan my video"
    And I should see "Please write in a sentence or two what the video should explain."
    And I set the field "What should the video explain?" to "Why does it rain?"
    And I set the field "Title of the video" to "Rain"
    And I click on "Next" "button" in the "section[data-step='topic']" "css_element"
    And I set the field "Activities of this course" to "General: The water cycle"
    And I set the field "Web pages, one address per line" to "https://example.org/rain"
    And I click on "Next" "button" in the "section[data-step='material']" "css_element"
    And I set the field "Length" to "About 1 minute"
    And I press "Plan my video"
    And I should see "We are planning your video now."
    And I should see "Waiting"
    And the video has been planned
    And I am on the "Rain" "local_aivideo > Storyboard" page
    And I should see "This is the plan for your video."
    And I should see "Mock narration"
    And I should not see "This material could not be used"
    And I click on "Start a new plan from this request" "link"
    And the field "What should the video explain?" matches value "Why does it rain?"
    And the field "Title of the video" matches value "Rain"

  Scenario: A teacher changes, sorts, adds and removes scenes
    Given the following "local_aivideo > storyboards" exist:
      | course | user     | title |
      | MET1   | teacher1 | Rain  |
    And I am on the "Rain" "local_aivideo > Storyboard" page logged in as "teacher1"
    And the storyboard should show the scenes "Evaporation, Condensation"
    When I set the field "Title of the scene" to "The sun"
    And I set the field "Points on the slide, one per line" to "Warm sea"
    Then I should see "Warm sea" in the "[data-region='lav-preview-points']" "css_element"
    And I should see "All changes are saved."
    And I click on "[data-scene='2'] [data-action='lav-select']" "css_element"
    And the field "What is drawn" matches value "Arrows from the sea to a cloud"
    And I press "Add a scene"
    And I set the field "Title of the scene" to "Rain falls"
    And the storyboard should show the scenes "The sun, Condensation, Rain falls"
    And I click on "Move Rain falls" "button"
    And I click on "To the top of the list" "link" in the "Move Rain falls" "dialogue"
    And the storyboard should show the scenes "Rain falls, The sun, Condensation"
    And I click on "[data-scene='2'] [data-action='lav-select']" "css_element"
    And I press "Remove this scene"
    And I click on "Delete" "button" in the "Remove this scene" "dialogue"
    And I should see "Scenes: 2."
    And I should see "All changes are saved."
    And I reload the page
    And the storyboard should show the scenes "Rain falls, The sun"

  Scenario: A teacher sorts scenes with the mouse
    Given the following "local_aivideo > storyboards" exist:
      | course | user     | title |
      | MET1   | teacher1 | Rain  |
    And I am on the "Rain" "local_aivideo > Storyboard" page logged in as "teacher1"
    And I change window size to "1366x1600"
    When I drag "[data-scene='2'] [data-drag-type='move']" "css_element" and I drop it in "[data-scene='1']" "css_element"
    Then the storyboard should show the scenes "Condensation, Evaporation"
    And I should see "All changes are saved."
    And I reload the page
    And the storyboard should show the scenes "Condensation, Evaporation"

  Scenario: A teacher shows a picture in a scene
    Given the following "local_aivideo > storyboards" exist:
      | course | user     | title |
      | MET1   | teacher1 | Rain  |
    And the video "Rain" has the picture "lib/tests/fixtures/gd-logo.png"
    And I am on the "Rain" "local_aivideo > Storyboard" page logged in as "teacher1"
    When I set the field "What is seen" to "Your picture"
    Then I should see the picture of the scene
    And I should see "All changes are saved."
    And I reload the page
    And the field "What is seen" matches value "Your picture"
    And I should see the picture of the scene

  Scenario: A teacher deletes a video, and learners see none of it
    Given the following "local_aivideo > storyboards" exist:
      | course | user     | title |
      | MET1   | teacher1 | Rain  |
    And I am on the "MET1" "course" page logged in as "student1"
    And I should not see "Make a video"
    And I log out
    And I am on the "MET1" "local_aivideo > Jobs" page logged in as "teacher1"
    And I should see "Rain"
    When I press "Check the storyboard" action in the "Rain" report row
    And I press "Delete this video"
    And I click on "Delete" "button" in the "Delete this video" "dialogue"
    Then I should see "The video and its storyboard are deleted."
    And I should not see "Rain"

  Scenario: A teacher has the video made, watches it and goes back to the storyboard
    Given a media worker that reads aloud is connected
    And a video worker is connected
    And the following "local_aivideo > storyboards" exist:
      | course | user     | title | language |
      | MET1   | teacher1 | Rain  | de       |
    And I am on the "Rain" "local_aivideo > Storyboard" page logged in as "teacher1"
    When I set the field "Title of the scene" to "The sun"
    And I press "Make the video"
    Then I should see "We are making your video now."
    And I should not see "Make the video"
    And the video "Rain" has been made
    And I am on the "Rain" "local_aivideo > Storyboard" page
    And I should see "Your video is ready."
    And the player should offer "German" captions
    And I press "Back to the storyboard"
    And I should see "You can change the storyboard now and make the video again."
    And the storyboard should show the scenes "The sun, Condensation"

  @accessibility
  Scenario: The page of a finished video is accessible
    # The check of Moodle 5.0 gives up before the browser has looked at the video.
    Given the site is running Moodle version 5.1 or higher
    And a media worker that reads aloud is connected
    And a video worker is connected
    And the following "local_aivideo > storyboards" exist:
      | course | user     | title | language |
      | MET1   | teacher1 | Rain  | de       |
    And the video "Rain" has been made
    When I am on the "Rain" "local_aivideo > Storyboard" page logged in as "teacher1"
    Then I should see "Your video is ready."
    And the "region-main" "region" should meet accessibility standards

  Scenario: Without a video worker the storyboard says what is missing
    Given the following "local_aivideo > storyboards" exist:
      | course | user     | title |
      | MET1   | teacher1 | Rain  |
    When I am on the "Rain" "local_aivideo > Storyboard" page logged in as "teacher1"
    Then I should see "No video worker is connected yet"
    And "Make the video" "button" should not exist

  @accessibility
  Scenario: Wizard and storyboard are accessible
    Given the following "local_aivideo > storyboards" exist:
      | course | user     | title |
      | MET1   | teacher1 | Rain  |
    When I am on the "MET1" "local_aivideo > Wizard" page logged in as "teacher1"
    Then the "region-main" "region" should meet accessibility standards
    And I click on "2. Material" "button"
    # The field for activities is the autocomplete of Moodle, whose own markup does not pass while nothing is chosen.
    And the "#fitem_id_files" "css_element" should meet accessibility standards
    And the "#fitem_id_urls" "css_element" should meet accessibility standards
    And I click on "3. Style" "button"
    And the "region-main" "region" should meet accessibility standards
    And I am on the "Rain" "local_aivideo > Storyboard" page
    And the "region-main" "region" should meet accessibility standards

  Scenario: A teacher shows a film clip in a scene
    Given a media worker that reads aloud is connected
    And a video worker is connected
    And ComfyUI is connected
    And the following "local_aivideo > storyboards" exist:
      | course | user     | title |
      | MET1   | teacher1 | Rain  |
    And I am on the "MET1" "local_aivideo > Wizard" page logged in as "teacher1"
    And I click on "3. Style" "button"
    And the "What is seen" select box should contain "Film clips and slides"
    When I am on the "Rain" "local_aivideo > Storyboard" page
    And I set the field "What is seen" to "Film clip"
    Then I should see "Words, numbers and faces do not come out well."
    And I should not see "Points on the slide"
    And I set the field "What the camera shows" to "Waves at sunrise"
    And I should see "Waves at sunrise" in the "[data-region='lav-preview']" "css_element"
