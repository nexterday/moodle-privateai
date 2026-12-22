@editor @editor_tiny @tiny @tiny_privateai @javascript
Feature: Improve selected text in the editor
  In order to write clear course texts
  As a teacher
  I need a suggestion I can review before it replaces my text

  Scenario: Review a suggestion and use it
    Given Private AI is ready to use
    And the following "courses" exist:
      | fullname   | shortname |
      | Statistics | C1        |
    And the following "activities" exist:
      | activity | course | idnumber | name     | introformat | contentformat | content                    |
      | page     | C1     | P1       | Averages | 1           | 1             | <p>Median middle value</p> |
    And I am on the "P1" "page activity editing" page logged in as "admin"
    When I select the "p" element in position "0" of the "Page content" TinyMCE editor
    And I click on the "Private AI" button for the "Page content" TinyMCE editor
    And I click on "Improve writing" "text"
    Then I should see "Mock answer" in the "Suggestion" "dialogue"
    And I click on "Replace selection" "button" in the "Suggestion" "dialogue"
    And I press "Save and return to course"
    And I am on the "P1" "Activity" page
    And I should see "Mock answer"
