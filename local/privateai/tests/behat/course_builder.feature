@local @local_privateai @javascript
Feature: Build a course from a syllabus
  In order to start a course quickly
  As a teacher
  I need a draft of its sections and activities that I can sort before it reaches the course

  Background:
    Given the following "courses" exist:
      | fullname | shortname | numsections |
      | Weather  | C1        | 0           |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | James     | Carter   |
      | teacher1 | Lena      | Miller   |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And Private AI is ready to use
    And the Private AI Engine answers the task "read_syllabus" with:
      """
      {"text": "Water and wind", "parts": 1, "cut": false}
      """
    And the Private AI Engine answers the task "plan_sections" with:
      """
      {"sections": [{"title": "Mock title", "summary": "Mock summary"}]}
      """
    And the Private AI Engine answers the task "plan_activities" with:
      """
      {"activities": [{"kind": "page", "title": "Mock title", "description": "Mock text", "points": ["Mock point"]}]}
      """
    And the Private AI Engine answers the task "write_page" with:
      """
      {"missing": [], "parts": [{"heading": "Rain", "text": "Rain falls from clouds.", "unsupported": ["777"],
        "evidence": [{"source": 1, "text": "Rain is water that falls."}]}]}
      """

  Scenario: Without the engine teachers read whom to ask
    Given the Private AI Engine is not connected
    When I am on the "C1" "local_privateai > Course builder" page logged in as "teacher1"
    Then I should see "Please ask your administrator to connect the Private AI Engine."
    And "Make a plan" "button" should not exist

  @accessibility
  Scenario: Draft a plan, sort it and add it to the course
    Given I am on the "C1" "local_privateai > Course builder" page logged in as "teacher1"
    When I press "Make a plan"
    Then I should see "Add a file or paste the text of your syllabus."
    And I set the field "Or paste the text" to "Week 1: water. Week 2: wind."
    And I press "Make a plan"
    And I should see "Reading the syllabus and planning the sections."
    And I run all adhoc tasks
    And I reload the page
    And I should see "This is a draft."
    # The first section is chosen.
    And I set the field "Title" to "Water"
    And I press "Add a section"
    And I set the field "Title" to "Wind"
    And I press "Add an activity to Wind"
    And I set the field "Title" to "Storms"
    And I set the field "Kind of activity" to "Forum"
    And I click on "Move Mock title" "button"
    And I click on "Wind: below Storms" "link" in the "Move Mock title" "dialogue"
    And I should see "Saved"
    And I reload the page
    And "Storms" "text" should appear after "Wind" "text"
    And "Mock title" "text" should appear after "Storms" "text"
    And I press "Add to the course"
    And I should see "Added 2 sections with 2 activities."
    And I click on "Write page texts and rubrics" "link"
    And I should see "These activities are still outlines."
    And I click on "Mock title" "link" in the "region-main" "region"
    And the field "Points the page should cover" matches value "Mock point"
    And I press "Write a draft"
    And I should see "Add a file or paste a text."
    And I set the field "Or paste a text" to "Rain is water that falls."
    And I press "Write a draft"
    And I should see "This draft was written by AI."
    And I click on "What each part rests on" "text"
    And I should see "Not in the material: 777"
    # The editor of Moodle 5.0 below it does not pass the check.
    And the "//div[@class='local-privateai'][.//details]" "xpath_element" should meet accessibility standards
    And I press "Save in the page"
    And I should see "The text was saved in the page."
    And I should see "Rain falls from clouds."
    And I should see "This text was drafted with AI"
    And I am on the "C1" "Course" page
    And I should see "Storms" in the "Wind" "section"
    And I should see "Mock title" in the "Wind" "section"
    And I am on the "C1" "Course" page logged in as "student1"
    And I should not see "Storms"

  Scenario: Remove parts of a plan and then the plan
    Given I am on the "C1" "local_privateai > Course builder" page logged in as "teacher1"
    And I set the field "Name of the plan" to "First draft"
    And I set the field "Or paste the text" to "Week 1: water."
    And I press "Make a plan"
    And I run all adhoc tasks
    And I reload the page
    When I press "Remove"
    Then I should see "A plan needs at least one section."
    And I click on "OK" "button" in the "Course builder" "dialogue"
    And I click on "Mock title Page" "button"
    And I press "Remove"
    And I click on "Delete" "button" in the "Remove" "dialogue"
    And I should not see "Page" in the "[data-region='lpai-sections']" "css_element"
    And I should see "Saved"
    And I click on "Back to the syllabus" "link"
    And I should see "Ready to check"
    And I click on "First draft" "link"
    And I press "Delete this plan"
    And I click on "Delete" "button" in the "Delete" "dialogue"
    And I should see "The plan was deleted."
    And I should not see "First draft"
