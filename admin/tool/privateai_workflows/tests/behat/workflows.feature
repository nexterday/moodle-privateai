@tool @tool_privateai_workflows
Feature: Workflow recipes prepare drafts for teachers
  In order to help learners in time without giving up control
  As a teacher
  I need to see beforehand what a recipe will do, and to check everything it prepares

  Background:
    Given Private AI is ready to use
    And the Private AI Engine answers the task "draft_reply" with:
      """
      {"answered": true, "exercise": false, "reply": "Hand it in as a PDF.", "unsupported": ["14"],
       "evidence": [{"source": 1, "text": "Hand in the report as a PDF."}]}
      """
    And the following "courses" exist:
      | fullname       | shortname |
      | Marine biology | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Miller   |
      | student1 | James     | Carter   |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name         | idnumber | content                                      |
      | forum    | C1     | Questions    | forum1   |                                              |
      | page     | C1     | Field report | page1    | <p>Hand in the report as a PDF by Friday.</p> |
    And the following "mod_forum > discussions" exist:
      | user     | forum  | name         | message                       | timemodified      |
      | student1 | forum1 | PDF or Word? | Which format does it need?    | ##2 days ago##    |
    And Private AI has read the course "C1"

  Scenario: A teacher sees the preview, switches a recipe on and posts a checked reply
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Workflow recipes" in current page administration
    And I click on "[aria-label='Set up: Reply to unanswered questions']" "css_element"
    Then I should see "In the last seven days: 1"
    And I should see "PDF or Word?"
    And I set the field "Hours without a reply" to "72"
    And I press "Preview"
    And I should see "In the last seven days: 0"
    And I should see "72 hours"
    And I set the field "Hours without a reply" to "500"
    And I press "Preview"
    And I should see "Please enter a number from 1 to 336."
    And I set the field "Hours without a reply" to "24"
    And I press "Save and switch on"
    And I should see "The recipe is on."
    And I should see "Switched on by Lena Miller."
    And the workflow recipes of "C1" have been on for a week
    And I run the scheduled task "tool_privateai_workflows\task\watch"
    And I run all adhoc tasks
    And I am on the "C1" "tool_privateai_workflows > Recipes" page
    And I click on "[aria-label='Check: PDF or Word?']" "css_element"
    And I should see "Which format does it need?"
    And I should see "These figures are not in the material: 14."
    And I should see "Hand in the report as a PDF."
    And I set the field "Reply" to "<p>A PDF, please.</p>"
    And I press "Post the reply"
    And I should see "The reply was posted."
    And I should see "No drafts wait for you."
    And I am on the "forum1" "Activity" page
    And I follow "PDF or Word?"
    And I should see "A PDF, please."
    And I should see "Drafted with AI and checked by a teacher."

  Scenario: Learners do not see the recipes
    Given I am on the "C1" "Course" page logged in as "student1"
    Then I should not see "Workflow recipes"

  @javascript
  Scenario: A learner does not get to the pages of the teacher by their address
    When I am on the "C1" "Course" page logged in as "student1"
    Then these pages of the course "C1" are closed:
      | /admin/tool/privateai_workflows/index.php |
    And I am on the "C1" "Course" page logged in as "teacher1"
    And these pages of the course "C1" are open:
      | /admin/tool/privateai_workflows/index.php |
