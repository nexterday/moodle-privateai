@aiplacement @aiplacement_privateai @javascript
Feature: Study an activity with the buttons above it
  In order to understand what I read
  As a learner
  I need a summary, an explanation, cards and questions from the activity itself

  Background:
    Given Private AI is ready to use
    And the following "courses" exist:
      | fullname | shortname |
      | Botany   | BOT       |
    And the following "users" exist:
      | username | firstname | lastname |
      | mia      | Mia       | Lind     |
    And the following "course enrolments" exist:
      | user | course | role    |
      | mia  | BOT    | student |
    And the following "activities" exist:
      | activity | course | name    | content                                      |
      | page     | BOT    | Leaves  | Leaves turn light into sugar with chlorophyll |
      | forum    | BOT    | Meeting |                                              |
    And Private AI has read the course "BOT"
    And the following config values are set as admin:
      | enabled    | 1 | aiplacement_privateai |
      | showdrawer | 0 | local_privateai       |

  @accessibility
  Scenario: Accept the policy once, then read a summary and turn a card over
    Given I am on the "Leaves" "page activity" page logged in as "mia"
    When I click on "Summary" "button" in the "[data-region='aiplacement-privateai']" "css_element"
    Then I should see "AI usage policy" in the "[data-region='aiplacement-privateai']" "css_element"
    And I click on "[data-action='accept']" "css_element" in the "[data-region='aiplacement-privateai']" "css_element"
    And I should see "Mock answer" in the "[data-region='aiplacement-privateai'] [data-region='content']" "css_element"
    And I should see "check it with the sources" in the "[data-region='aiplacement-privateai']" "css_element"
    And the "[data-region='aiplacement-privateai']" "css_element" should meet accessibility standards
    And I click on "Flashcards" "button" in the "[data-region='aiplacement-privateai']" "css_element"
    And I should not see "AI usage policy" in the "[data-region='aiplacement-privateai']" "css_element"
    And I click on ".local-privateai-card" "css_element"
    And ".local-privateai-card[aria-pressed='true']" "css_element" should exist
    And I click on "[data-action='close']" "css_element" in the "[data-region='aiplacement-privateai']" "css_element"
    And ".local-privateai-card" "css_element" should not exist

  Scenario: Test yourself with a practice question
    Given I am on the "Leaves" "page activity" page logged in as "mia"
    And I click on "Practice questions" "button" in the "[data-region='aiplacement-privateai']" "css_element"
    And I click on "[data-action='accept']" "css_element" in the "[data-region='aiplacement-privateai']" "css_element"
    When I click on "//input[@data-correct='1']" "xpath_element" in the "[data-region='practice-question']" "css_element"
    And I click on "Check answer" "button" in the "[data-region='practice-question']" "css_element"
    Then I should see "Correct." in the "[data-region='practice-question']" "css_element"

  Scenario: No buttons without the policy, in other activities or when the placement is off
    Given I am on the "Leaves" "page activity" page logged in as "mia"
    When I click on "Explain" "button" in the "[data-region='aiplacement-privateai']" "css_element"
    And I click on "[data-action='decline']" "css_element" in the "[data-region='aiplacement-privateai']" "css_element"
    Then I should not see "AI usage policy"
    And I am on the "Meeting" "forum activity" page
    And "[data-region='aiplacement-privateai']" "css_element" should not exist
    And the following config values are set as admin:
      | enabled |  | aiplacement_privateai |
    And I am on the "Leaves" "page activity" page
    And "[data-region='aiplacement-privateai']" "css_element" should not exist
