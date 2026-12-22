@local @local_privateai @javascript
Feature: Manage AI models in the browser
  In order to change models without a command line
  As an administrator
  I need to download models and see how far a download is

  Background:
    Given Private AI is ready to use
    And I log in as "admin"
    And I am on the "local_privateai > Model Manager" page

  Scenario: Download a model by name
    Given I should see "In use, cannot be removed" in the "mock-chat" "table_row"
    When I set the field "Model" to "tiny-model:1b"
    And I click on "Download" "button" in the "[data-region='lpai-byname']" "css_element"
    Then I should see "tiny-model:1b is going to be downloaded."
    And I should see "Waiting for the next background run." in the ".local-privateai-operations" "css_element"
    And I run all adhoc tasks
    And I should see "Downloaded." in the ".local-privateai-operations" "css_element"

  Scenario: A model that does not exist is explained
    Given I set the field "Model" to "unknown-model"
    And I click on "Download" "button" in the "[data-region='lpai-byname']" "css_element"
    And I should see "Waiting for the next background run."
    When I run all adhoc tasks
    Then I should see "Failed." in the ".local-privateai-operations" "css_element"

  Scenario: Stop a download that has not started
    Given I set the field "Model" to "tiny-model:1b"
    And I click on "Download" "button" in the "[data-region='lpai-byname']" "css_element"
    When I click on "Stop the download of tiny-model:1b" "button"
    Then I should see "Stopped." in the ".local-privateai-operations" "css_element"

  Scenario: Change the search model while the assistant keeps working
    Given the following "courses" exist:
      | fullname   | shortname |
      | Statistics | C1        |
    And the following "activities" exist:
      | activity | course | name     | content               |
      | page     | C1     | Averages | The median is robust. |
    And Private AI has read the course "C1"
    And the following config values are set as admin:
      | chatmodel | second-embed | local_privateai |
    And I am on the "local_privateai > Model Manager" page
    When I click on "Use for search" "button" in the "second-embed" "table_row"
    Then I should see "A new search index for second-embed is being prepared."
    And I should see "New search index for second-embed"
    And I should see "Search" in the "mock-embed" "table_row"
    And I run all adhoc tasks
    And I am on the "local_privateai > Model Manager" page
    And I should not see "New search index for second-embed"
    And I should see "Search" in the "second-embed" "table_row"
    And I should not see "Use for search" in the "second-embed" "table_row"
