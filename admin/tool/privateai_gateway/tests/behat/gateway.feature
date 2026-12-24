@tool @tool_privateai @tool_privateai_gateway @javascript
Feature: Let other programs use the AI server
  In order to share one AI server on the campus
  As an administrator
  I give each program a key with limits

  Background:
    Given Private AI is ready to use
    And I log in as "admin"
    And I navigate to "Plugins > Admin tools > Campus gateway" in site administration

  @accessibility
  Scenario: An administrator makes, changes and deletes a key
    Given I should see "The gateway is off"
    When I press "Switch on the gateway"
    Then I should see "The gateway is on."
    And I follow "Add a key"
    And I set the field "Program" to "Library search"
    And I set the field "Allowed addresses" to "library"
    And I press "Save changes"
    And I should see "This is not an address or a range: library"
    And I set the field "Allowed addresses" to "10.1.0.0/16"
    And I press "Save changes"
    And I should see "Copy the new key now"
    And the ".tool-privateai-gateway" "css_element" should meet accessibility standards
    And I reload the page
    And I should not see "Copy the new key now"
    And I click on "Edit" "link" in the "Library search" "table_row"
    And I set the field "Program" to "Library catalogue"
    And I press "Save changes"
    And I press "Delete Library catalogue"
    And I should see "This cannot be undone."
    And I press "Delete"
    And I should see "There are no keys yet."
