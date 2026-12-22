@local @local_privateai @javascript
Feature: Change Private AI settings in the Settings Studio
  In order to change settings without missing what they do
  As an administrator
  I need to see my changes, serious ones first, before they are saved

  Background:
    Given I log in as "admin"

  Scenario: The core settings category leads to the Settings Studio
    When I am on the "local_privateai > Settings category" page
    Then I should see "Settings Studio" in the "region-main" "region"
    And I should see "Needs review" in the "Connect" "local_privateai > Section"

  Scenario: Change a low-risk setting
    Given I am on the "local_privateai > Settings Studio" page
    When I set the field "Creativity" to "0.7"
    Then I should see "Unsaved changes: 1"
    And I click on "Review and save" "button"
    And I should see "0.2" in the "Review and save" "dialogue"
    And I should see "0.7" in the "Review and save" "dialogue"
    And I should not see "I understand" in the "Review and save" "dialogue"
    And I click on "Save all" "button" in the "Review and save" "dialogue"
    And I should see "Saved settings: 1."
    And I should see "Changed: 1" in the "Connect" "local_privateai > Section"
    And the field "Creativity" matches value "0.7"
    And I should not see "Unsaved changes"

  Scenario: A serious change needs a confirmation
    Given I am on the "local_privateai > Settings Studio" page
    When I click on "Privacy and safety" "local_privateai > Section"
    And I click on "s_local_privateai_scrubber" "checkbox"
    Then I should see "Unsaved changes: 1 (1 serious)"
    And I should not see "Id formats"
    And I click on "Review and save" "button"
    And I should see "reach the AI model unchanged" in the "Review and save" "dialogue"
    And the "Save all" "button" should be disabled
    And I click on "I understand" "checkbox" in the "Review and save" "dialogue"
    And the "Save all" "button" should be enabled
    And I click on "Save all" "button" in the "Review and save" "dialogue"
    And I should see "Saved settings: 1."

  Scenario: A value that is not valid is marked and nothing is saved
    Given I am on the "local_privateai > Settings Studio" page
    When I set the field "AI server address" to "https://ai.example.com"
    And I click on "Storage" "local_privateai > Section"
    And I click on "Review and save" "button"
    Then "Review and save" "dialogue" should not exist
    And I should see "AI server address"
    And "[data-setting='endpoint'] [data-region='lpai-studio-error']" "css_element" should be visible

  Scenario: Find settings across sections and confirm a section
    Given I am on the "local_privateai > Settings Studio" page
    When I set the field "Search the settings" to "Night-Shift"
    Then I should see "Night-Shift" in the "[data-panel='operations']" "css_element"
    And I should not see "Creativity"
    And I set the field "Search the settings" to "no such setting"
    And I should see "No setting matches"
    And I click on "Storage" "local_privateai > Section"
    And I click on "I have looked through this section" "button" in the "[data-panel='storage']" "css_element"
    And I should see "Marked as reviewed."
    And I should not see "Needs review" in the "Storage" "local_privateai > Section"
