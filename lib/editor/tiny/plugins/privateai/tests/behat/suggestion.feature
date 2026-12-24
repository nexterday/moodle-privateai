@editor @editor_tiny @tiny @tiny_privateai @javascript
Feature: Improve selected text in the editor
  In order to write clear course texts
  As a teacher
  I need a suggestion I can review before it replaces my text

  Background:
    Given Private AI is ready to use
    And the following "courses" exist:
      | fullname   | shortname |
      | Statistics | C1        |
    And the following "activities" exist:
      | activity | course | idnumber | name     | introformat | contentformat | content                    |
      | page     | C1     | P1       | Averages | 1           | 1             | <p>Median middle value</p> |

  Scenario: Review a suggestion and use it
    Given I am on the "P1" "page activity editing" page logged in as "admin"
    When I select the "p" element in position "0" of the "Page content" TinyMCE editor
    And I click on the "Private AI" button for the "Page content" TinyMCE editor
    And I click on "Improve writing" "text"
    Then I should see "Mock answer" in the "Suggestion" "dialogue"
    And I click on "Replace selection" "button" in the "Suggestion" "dialogue"
    And I press "Save and return to course"
    And I am on the "P1" "Activity" page
    And I should see "Mock answer"

  Scenario: Add a checklist below the text it was made from
    Given I am on the "P1" "page activity editing" page logged in as "admin"
    When I select the "p" element in position "0" of the "Page content" TinyMCE editor
    And I click on the "Private AI" button for the "Page content" TinyMCE editor
    And I click on "Adapt for learners" "text"
    And I click on "Step-by-step checklist" "text"
    Then the field "Keep the original text and add this version below it" matches value "1"
    And I click on "Insert" "button" in the "Suggestion" "dialogue"
    And I press "Save and return to course"
    And I am on the "P1" "Activity" page
    And "Median middle value" "text" should appear before "Mock answer" "text"

  Scenario: Replace a text with its plain language version
    Given I am on the "P1" "page activity editing" page logged in as "admin"
    When I select the "p" element in position "0" of the "Page content" TinyMCE editor
    And I click on the "Private AI" button for the "Page content" TinyMCE editor
    And I click on "Adapt for learners" "text"
    And I click on "Plain language" "text"
    And I set the field "Keep the original text and add this version below it" to "0"
    And I click on "Insert" "button" in the "Suggestion" "dialogue"
    And I press "Save and return to course"
    And I am on the "P1" "Activity" page
    Then I should see "Mock answer"
    And I should see "Text: Median middle value"
    And "//p[normalize-space(.)='Median middle value']" "xpath_element" should not exist

  Scenario: Insert a concept map that learners can explore
    Given the "privateai" filter is "on"
    And the Private AI Engine answers the task "draw_map" with:
      """
      {"links": [{"from": "Mock from", "label": "Mock label", "to": "Mock to"}]}
      """
    And I am on the "P1" "page activity editing" page logged in as "admin"
    When I select the "p" element in position "0" of the "Page content" TinyMCE editor
    And I click on the "Private AI" button for the "Page content" TinyMCE editor
    And I click on "Draw a concept map" "text"
    And I click on "Insert" "button" in the "Suggestion" "dialogue"
    And I press "Save and return to course"
    And I am on the "P1" "Activity" page
    Then I should see "Median middle value"
    And I should see "Mock from"
    And I should not see "[privateai"
