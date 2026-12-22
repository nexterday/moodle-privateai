@local @local_privateai @javascript
Feature: Look after Private AI from Mission Control
  In order to keep the assistant useful without reading logs
  As an administrator
  I need one page that shows gaps, fixes them and leads to every other page

  Background:
    Given the following "courses" exist:
      | fullname   | shortname |
      | Statistics | C1        |
    And the following "activities" exist:
      | activity | course | name     | content               |
      | page     | C1     | Averages | The median is robust. |
    And Private AI is ready to use
    And I log in as "admin"
    And I am on the "local_privateai > Mission Control" page

  Scenario: Fix a gap with one click
    Given I should see "Courses not in the index yet: 1"
    When I click on "Index them now" "button"
    Then I should see "Courses queued for indexing: 1."
    And I run all adhoc tasks
    And I am on the "local_privateai > Mission Control" page
    And I should not see "Courses not in the index yet"

  Scenario Outline: Every page is one click away and leads back
    When I click on "<page>" "link" in the "region-main" "region"
    Then I should see "<text>" in the "region-main" "region"
    And I click on "Mission Control" "link" in the "region-main" "region"
    And I should see "Gap radar"

    Examples:
      | page              | text                                 |
      | Setup assistant   | Your site                            |
      | Safety controls   | Pause all AI                         |
      | X-ray             | Requests                             |
      | Model Manager     | On this server                       |
      | Model tests       | Demo course                          |
      | Connections       | Connections                          |
      | Connected plugins | Connected plugins                    |
      | Background jobs   | Background jobs                      |
      | Settings Studio   | Privacy and safety                   |

  Scenario: Give examples of id formats and switch Night-Shift on
    Given I am on the "local_privateai > Settings Studio" page
    And I click on "Privacy and safety" "local_privateai > Section"
    And I set the field "Id formats" to "S-123456"
    And I click on "Operations" "local_privateai > Section"
    And I click on "s_local_privateai_nightshift" "checkbox"
    When I click on "Review and save" "button"
    And I should see "S-123456" in the "Review and save" "dialogue"
    And I click on "Save all" "button" in the "Review and save" "dialogue"
    Then I should see "Saved settings: 2."
    And I am on the "local_privateai > Settings Studio" page
    And I click on "Privacy and safety" "local_privateai > Section"
    And the field "Id formats" matches value "S-123456"
