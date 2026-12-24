@local @local_privateai @javascript
Feature: Connect a Private AI Engine
  In order to use features that need the engine
  As an administrator
  I need to connect it, see whether it works, and be warned about an engine outside the network

  Background:
    Given Private AI is ready to use
    And I log in as "admin"

  Scenario: Connect an engine and try it
    Given I am on the "local_privateai > Connections" page
    And I press "Connect an engine"
    And I should see "How to start an engine"
    And I set the following fields to these values:
      | Name           | Engine room           |
      | Engine address | http://127.0.0.1:8090 |
      | Access key     | a-key-for-this-test   |
    When I press "Save changes"
    Then I should see "Saved. The engine is ready (version mock)."
    And I click on "Try with the AI model" "link" in the "Engine room" "table_row"
    And I should see "Engine and AI model work together."
    And I am on the "local_privateai > Mission Control" page
    And I should see "The engine is ready (version mock)."

  Scenario: An engine outside the network has to be confirmed
    Given I am on the "local_privateai > Connections" page
    And I press "Connect an engine"
    And I set the following fields to these values:
      | Name           | Somewhere else      |
      | Engine address | https://8.8.8.8     |
      | Access key     | a-key-for-this-test |
    When I press "Save changes"
    Then I should see "Stop: 8.8.8.8 is outside your network."
    And I set the field "id_allowremote" to "1"
    And I press "Save changes"
    And I should see "Remote" in the "Somewhere else" "table_row"
    And I am on the "local_privateai > Mission Control" page
    And I should see "The engine runs outside your network"
