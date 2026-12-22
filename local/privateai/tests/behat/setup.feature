@local @local_privateai @javascript
Feature: Set up Private AI step by step
  In order to use my own AI server without editing Moodle settings by hand
  As an administrator
  I need a setup assistant that finds problems and offers to fix them

  Background:
    Given a stand-in AI server is running
    And the following config values are set as admin:
      | curlsecurityblockedhosts | 127.0.0.0/8 |
      | curlsecurityallowedport  | 443         |
    And I log in as "admin"

  Scenario: Allow a blocked AI server and finish the setup
    Given I am on the "local_privateai > Setup" page
    When I press "Save and continue"
    Then I should see "Allow this AI server in Moodle"
    And I should see "11434" in the "[data-region='lpai-httpfix']" "css_element"
    And I click on "Allow this AI server" "button"
    And I should see "Moodle may now reach this AI server. Everything else stays blocked."
    And I should see "Undo this change"
    And I press "Save and continue"
    And I press "Test chat model"
    And ".alert-success" "css_element" should exist in the "[data-region='lpai-form']" "css_element"
    And I press "Save and continue"
    And I should see "Knowledge" in the "[data-region='lpai-heading']" "css_element"
    And I press "Save and continue"
    And I should see "Courses and teachers" in the "[data-region='lpai-heading']" "css_element"
    And I press "Save and continue"
    And I should see "How answers arrive"
    And I press "Switch on Private AI"
    And I should see "Private AI is on. The course index is being built in the background."

  Scenario: Undo the change to the HTTP security settings
    Given I am on the "local_privateai > Setup" page
    And I press "Save and continue"
    And I click on "Allow this AI server" "button"
    And I should see "Moodle may now reach this AI server."
    When I press "Undo this change"
    Then I should see "The HTTP security settings are as they were before."

  Scenario: Go back without losing the way
    Given I am on the "local_privateai > Setup" page
    And I press "Save and continue"
    When I press "Previous"
    Then I should see "Your site" in the "[data-region='lpai-heading']" "css_element"
