@aiprovider @aiprovider_privateai @javascript
Feature: Connect Moodle's own AI tools to Private AI
  In order to use Moodle's AI tools with my own AI server
  As an administrator
  I need to add Private AI as a provider without keys or addresses

  Scenario: Add Private AI as a provider
    Given Private AI is ready to use
    And I log in as "admin"
    And I navigate to "AI > AI providers" in site administration
    When I click on "Create a new provider instance" "link"
    And I select "Private AI (local)" from the "Choose AI provider plugin" singleselect
    Then I should see "Private AI is ready."
    And I set the field "Name for instance" to "Our own server"
    And I click on "Create instance" "button"
    And I should see "Our own server"
