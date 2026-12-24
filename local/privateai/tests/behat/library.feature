@local @local_privateai @javascript
Feature: Connect a research library
  In order to answer questions with research papers
  As an administrator and a teacher
  I need to import papers from a library and approve them for a course

  Background:
    Given the following "courses" exist:
      | fullname  | shortname |
      | Hydrology | HYD       |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Müller   |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | HYD    | editingteacher |
    And Private AI is ready to use

  @accessibility
  Scenario: Import papers from EPFL and approve one for a course
    Given I log in as "admin"
    And I am on the "local_privateai > Connections" page
    And I press "Add research library"
    And I set the field "Library" to "EPFL Infoscience (Lausanne)"
    When I press "Connect"
    Then I should see "is not on this server or the local network"
    And I set the field "Remote server" to "1"
    And I press "Connect"
    And I should see "Connected to Infoscience, which has 4 collections."
    And I press "Preview"
    And I should see "Papers in this selection, before topic, year, language and licence are checked: 4"
    And I should see "Of the first 2 papers, 1 would be imported. Nothing has been imported yet."
    And I should see "Left out because the description is missing: 1"
    And I should see "Evaporation from a small water reservoir"
    And I set the field "Switched on" to "1"
    And I press "Save and import"
    And I should see "The import starts with the next cron run"
    And I run all adhoc tasks
    And I am on the "local_privateai > Connections" page
    And I should see "Imported: 4 read, 3 kept, 0 removed." in the "Infoscience" "table_row"
    And I log out

    And I am on the "HYD" "local_privateai > Research papers" page logged in as "teacher1"
    And I should see "0 of at most 200 papers are approved for this course."
    And I should see "Papers found: 3"
    And I set the field "Words in title, authors, subjects or description" to "reservoir"
    And I press "Search"
    And I should see "Papers found: 1"
    And the page should meet accessibility standards
    And I press "Approve for this course: Evaporation from a small water reservoir: Direct measurements and estimates"
    And I should see "Approved. The paper answers questions as soon as Private AI has read it"
    And I should see "1 of at most 200 papers are approved for this course."
    And I press "Withdraw from this course: Evaporation from a small water reservoir: Direct measurements and estimates"
    And I should see "Withdrawn."
    And I should see "0 of at most 200 papers are approved for this course."

  @accessibility
  Scenario: Only licensed descriptions are imported from ETH Zurich
    Given I log in as "admin"
    And I am on the "local_privateai > Connections" page
    And I press "Add research library"
    And I set the field "Library" to "ETH Zurich Research Collection"
    And I set the field "Remote server" to "1"
    And I press "Connect"
    When I press "Preview"
    Then I should see "Left out because of the licence: 1"
    And I should see "CC BY"
    And the "[aria-labelledby='local-privateai-preview']" "css_element" should meet accessibility standards
    And I press "Save and import"
    And I should see "Saved. The library is switched off, so nothing is imported."
