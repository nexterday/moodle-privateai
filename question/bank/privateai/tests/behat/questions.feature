@qbank @qbank_privateai @javascript
Feature: Write questions for the question bank and check the questions of a quiz
  In order to make good exams in less time
  As a teacher
  I need written questions I can check before they reach the question bank

  Background:
    Given the following "courses" exist:
      | fullname  | shortname |
      | Geography | GEO       |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Müller   |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | GEO    | editingteacher |
    And the following "activities" exist:
      | activity | course | name   | content                                  |
      | page     | GEO    | Rivers | Rivers carry sand and stones to the sea. |
      | quiz     | GEO    | Exam   |                                          |
    And Private AI is ready to use

  Scenario: Without the engine teachers read whom to ask
    When I am on the "Exam" "mod_quiz > question bank" page logged in as teacher1
    And I select "Write questions with AI" from the "Question bank tertiary navigation" singleselect
    Then I should see "Please ask your administrator to connect the Private AI Engine."
    And "Write questions" "button" should not exist

  @accessibility
  Scenario: Have questions written and save them
    Given the Private AI Engine answers the task "write_questions" with:
      """
      {"portion": 1, "portions": 1, "missing": 0, "questions": [
        {"kind": "multichoice", "level": "remember", "source": 1, "question": "Mock question", "explanation": "Mock reason",
          "answer": "Mock answer", "wrong": [{"text": "Mock wrong1", "why": "Mock mistake"}, {"text": "Mock wrong2", "why": "Mock mistake"}]},
        {"kind": "essay", "level": "apply", "source": 1, "question": "Mock task", "explanation": "Mock reason", "points": ["Mock point"]}
      ]}
      """
    And I am on the "Exam" "mod_quiz > question bank" page logged in as teacher1
    And I select "Write questions with AI" from the "Question bank tertiary navigation" singleselect
    And I should see "Choose material from your course"
    And the "#id_countshdr" "css_element" should meet accessibility standards
    And the "#id_levelshdr" "css_element" should meet accessibility standards
    And I press "Write questions"
    And I should see "Choose at least one activity above, or enter a topic"
    And I set the field "Material" to "General: Rivers"
    And I set the field "Multiple choice" to "1"
    And I set the field "Essay" to "1"
    When I press "Write questions"
    Then I should see "Your questions are being written in the background."
    And I run all adhoc tasks
    And I reload the page
    And I should see "Mock wrong1"
    And I should see "From: Rivers"
    And the "#region-main" "css_element" should meet accessibility standards
    And I set the field "Save question 2" to "0"
    And I set the field "Level of question 1" to "Evaluate"
    And I press "Save in the question bank"
    And I should see "Questions saved: 1."
    And I should see "Saved" in the "[data-region='qpai-question']" "css_element"
    And I click on "Open the question bank" "link"
    And I should see "Mock question"
    And I should see "Draft"

  @accessibility
  Scenario: Check the questions of a quiz
    Given the following "question categories" exist:
      | contextlevel    | reference | name  |
      | Activity module | Exam      | Water |
    And the following "questions" exist:
      | questioncategory | qtype     | name  | questiontext            |
      | Water            | truefalse | Sand  | Rivers carry sand.      |
      | Water            | essay     | Delta | Explain how deltas grow. |
    And quiz "Exam" contains the following questions:
      | question | page |
      | Sand     | 1    |
      | Delta    | 1    |
    And the Private AI Engine answers the task "check_questions" with:
      """
      {"part": 1, "parts": 1, "complete": true, "levels": [{"question": 1, "level": "remember"}], "findings": [
        {"question": 1, "kind": "wording", "other": 0, "quote": "carry", "why": "Mock reason", "suggestion": "Mock suggestion"}
      ]}
      """
    And I am on the "Exam" "quiz activity" page logged in as teacher1
    And I navigate to "Check questions with AI" in current page administration
    And I should see "Not known yet"
    When I press "Check the questions"
    Then I should see "The questions are being checked in the background."
    And I run all adhoc tasks
    And I reload the page
    And I should see "Unclear wording"
    And I should see "Mock suggestion"
    And I should see "Last check:"
    And the "#region-main" "css_element" should meet accessibility standards
    And I click on "Edit" "link" in the "[data-region='qpai-question']" "css_element"
    And I should see "Editing a True/False question"
