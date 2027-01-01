@mod @mod_assign @assignfeedback @assignfeedback_privateai @javascript
Feature: Grade assignments with drafted feedback
  In order to give every learner helpful feedback in less time
  As a teacher
  I need drafts I can check, change and take over into the grading form

  Background:
    Given the following "courses" exist:
      | fullname  | shortname |
      | Geography | GEO       |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Müller   |
      | student1 | Ben       | Weber    |
      | student2 | Ana       | Costa    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | GEO    | editingteacher |
      | student1 | GEO    | student        |
      | student2 | GEO    | student        |
    And the following "activities" exist:
      | activity | course | name    | intro                              | submissiondrafts | assignsubmission_onlinetext_enabled | assignfeedback_comments_enabled | assignfeedback_privateai_enabled | assignfeedback_privateai_transparency | advancedgradingmethod_submissions |
      | assign   | GEO    | Rivers  | Explain how rivers shape a valley. | 0                | 1                                   | 1                               | 1                                | 1                                     | rubric                            |
      | assign   | GEO    | Glacier | Explain how ice shapes a valley.   | 0                | 1                                   | 1                               | 1                                | 0                                     |                                   |
    And the following "mod_assign > submissions" exist:
      | assign  | user     | onlinetext                 |
      | Rivers  | student1 | Rivers move sand.          |
      | Glacier | student1 | Ice grinds the rock.       |
      | Glacier | student2 | Ice melts and leaves rock. |
    And Private AI is ready to use
    And the Private AI Engine answers the task "draft_feedback" with:
      """
      {"feedback": "Mock feedback", "quote": "", "level": 1, "points": null}
      """
    And the Private AI Engine answers the task "draft_grading_form" with:
      """
      {"missing": 0, "criteria": [{"name": "Mock criterion1", "levels": ["Mock weak", "Mock fair", "Mock strong"]}, {"name": "Mock criterion2", "levels": ["Mock weak", "Mock fair", "Mock strong"]}]}
      """

  @accessibility
  Scenario: Draft a rubric and use drafted feedback for a learner
    Given I am on the "Rivers" "assign activity" page logged in as teacher1
    And I go to "Rivers" advanced grading definition page
    And I should see "You can start with a rubric drafted from the description of the assignment."
    And I click on "Write a draft" "link"
    And the "#region-main" "css_element" should meet accessibility standards
    And I set the field "Number of criteria" to "2"
    And I set the field "Levels for each criterion" to "3"
    And I press "Write a draft"
    And I should see "Here is a draft. Check every line"
    And I should not see "You can start with a rubric drafted"
    And I press "Save rubric and make it ready"
    And I change window size to "large"
    When I go to "Ben Weber" "Rivers" activity advanced grading page
    And I press "Draft feedback"
    And I should see "The feedback and the suggested points can be wrong"
    And I should see "Mock feedback"
    And the "[data-region='apai-panel']" "css_element" should meet accessibility standards
    And I click on "Use this draft" "button" in the "[role='status'] + [data-region='apai-card']" "css_element"
    Then I should see "is in the form. Check it, change what you like, then save."
    And ".gradingform_rubric .level.checked" "css_element" should exist
    And I click on "Use this draft" "button" in the "[role='status'] + [data-region='apai-card'] + [data-region='apai-card']" "css_element"
    And I click on "Use this draft Overall feedback" "button"
    And I set the field "Notify student" to "0"
    And I press "Save changes"
    And I wait until the page is ready
    And I reload the page
    And I should see "Used in the feedback"
    And I log out
    And I am on the "Rivers" "assign activity" page logged in as student1
    And I should see "Mock feedback" in the ".feedback" "css_element"
    And I should not see "Used in the feedback"

  @accessibility
  Scenario: Turn short notes into feedback and change it before saving
    Given the Private AI Engine answers the task "word_notes" with:
      """
      {"sentences": [{"note": "clear start", "text": "Your start is clear.", "check": false}, {"note": "ice <b>?</b>", "text": "Please explain <b>ice</b> & rock.", "check": true}, {"note": "map", "text": "The map is missing.", "check": false}], "missing": ["who?"]}
      """
    And I am on the "Glacier" "assign activity" page logged in as teacher1
    And I change window size to "large"
    And I go to "Ben Weber" "Glacier" activity advanced grading page
    And I press "Write sentences"
    And I should see "Please write a few notes first."
    When I set the field "Your notes" to "clear start, ice <b>?</b>, map, who?"
    And I press "Write sentences"
    Then I should see "The sentences are below. Nothing is saved yet."
    And I should see "Your note: ice <b>?</b>"
    And I should see "Look closely: this may say something else than your note"
    And I should see "who?" in the "[data-region='apai-notes-result']" "css_element"
    And the field "Your notes" matches value "clear start, ice <b>?</b>, map, who?"
    And the "[data-region='apai-panel']" "css_element" should meet accessibility standards
    And I set the field "Your note: clear start" to "Your start is clear and short."
    And I set the field "Your note: map" to ""
    And I press "Put into the form"
    And I should see "Your text for \"Overall feedback\" is in the form."
    And I set the field "Notify student" to "0"
    And I press "Save changes"
    And I wait until the page is ready
    And I am on the "Glacier" "assign activity" page logged in as student1
    And I should see "Your start is clear and short. Please explain <b>ice</b> & rock." in the ".feedback" "css_element"
    And I should not see "The map is missing."

  @accessibility
  Scenario: Draft feedback for the whole class in the background
    Given I am on the "Glacier" "assign activity" page logged in as teacher1
    And I navigate to "Submissions" in current page administration
    And I set the field "selectall" to "1"
    When I click on "Draft feedback" "button" in the "sticky-footer" "region"
    And I click on "[data-action='save']" "css_element" in the "Draft feedback" "dialogue"
    Then I should see "Submissions added to the list: 2."
    And I should see "Submissions waiting: 2"
    And the page should meet accessibility standards
    And I press "Cancel what is waiting"
    And I should see "Submissions waiting: 0"
    And I press "Draft feedback for all ungraded submissions"
    And I should see "Submissions waiting: 2"
    And I run all adhoc tasks
    And I reload the page
    And I should see "Submissions with drafts: 2"
    And I should see "Submissions waiting: 0"
    And I change window size to "large"
    And I go to "Ana Costa" "Glacier" activity advanced grading page
    And I should see "Mock feedback"
    And I press "Use this draft Overall feedback"
    And I should see "is in the form. Check it, change what you like, then save."

  @accessibility
  Scenario: Learners say how they used AI and teachers see it while grading
    Given I am on the "Rivers" "assign activity" page logged in as student1
    And I should see "Your teacher asks how you used AI for this assignment."
    And I click on "Say how you used AI" "link"
    And I should see "You have not added anything yet."
    When I set the following fields to these values:
      | Tool                 | Course assistant          |
      | What it helped with  | Finding ideas             |
      | What you did with it | I asked for three topics. |
    And I press "Add"
    Then I should see "I asked for three topics."
    And the page should meet accessibility standards
    And I set the following fields to these values:
      | Tool                 | Translator       |
      | What you did with it | I checked words. |
    And I press "Add"
    And I press "Remove Translator"
    And I should see "Removed."
    And I should not see "I checked words."
    And I log out
    And I am on the "Rivers" "assign activity" page logged in as teacher1
    And I should not see "Your teacher asks how you used AI"
    And I change window size to "large"
    And I go to "Ben Weber" "Rivers" activity advanced grading page
    And I should see "What the learner says about using AI"
    And I should see "I asked for three topics."

  @accessibility
  Scenario: Learners get hints on a draft and teachers see how often
    Given the following "activities" exist:
      | activity | course | name  | intro                       | submissiondrafts | assignsubmission_onlinetext_enabled | assignfeedback_privateai_enabled | assignfeedback_privateai_hints | assignfeedback_privateai_hintstries | advancedgradingmethod_submissions |
      | assign   | GEO    | Lakes | Explain how a lake is made. | 0                | 1                                   | 1                                | 1                              | 1                                   | guide                             |
    And the following "mod_assign > submissions" exist:
      | assign | user     | onlinetext         |
      | Lakes  | student1 | Ice makes a basin. |
    And the Private AI Engine answers the task "give_hints" with:
      """
      {"gaps": true, "hints": [{"hint": "Mock hint", "quote": "Ice makes a basin."}], "left_out": 0}
      """
    And I am on the "Lakes" "assign activity" page logged in as teacher1
    And I should see "learners do not see them yet"
    And I go to "Lakes" advanced grading definition page
    And I set the following fields to these values:
      | Name | Lake guide |
    And I define the following marking guide:
      | Criterion name | Description for students | Description for markers | Maximum score |
      | Formation      | Explain two ways.        | Secret                  | 10            |
    And I press "Save marking guide and make it ready"
    And I log out
    When I am on the "Lakes" "assign activity" page logged in as student1
    And I click on "Hints on your draft" "link"
    And I should see "Good hints do not mean a good grade"
    And I should see "Your teachers see how often you used hints, but not the hints."
    And I should see "Tries left: 1."
    And the "#region-main" "css_element" should meet accessibility standards
    And I press "Get hints"
    And I should see "Your draft is being read."
    And I run all adhoc tasks
    And I click on "Look again" "link"
    Then I should see "Mock hint" in the "[data-region='apai-hints']" "css_element"
    And I should see "You have used all your tries."
    And "[data-region='apai-list']" "css_element" should not exist
    And I press "I will change this"
    And I should see "Formation: Mock hint" in the "[data-region='apai-list']" "css_element"
    And the "#region-main" "css_element" should meet accessibility standards
    And I press "Done"
    And the "aria-pressed" attribute of "//button[contains(., 'Done')]" "xpath_element" should contain "true"
    And I press "Does not fit"
    And "[data-region='apai-list']" "css_element" should not exist
    And the "aria-pressed" attribute of "//button[contains(., 'Does not fit')]" "xpath_element" should contain "true"
    And I press "I will change this"
    And I log out
    And I am on the "Lakes" "assign activity" page logged in as teacher1
    And I change window size to "large"
    And I go to "Ben Weber" "Lakes" activity advanced grading page
    And I should see "Hints used before handing in: 1"
    And I should not see "Mock hint"
    And I should not see "I will change this"
