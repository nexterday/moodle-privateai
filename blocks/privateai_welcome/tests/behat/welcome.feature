@block @block_privateai_welcome
Feature: Know what to do next with Private AI
  In order to start without a manual
  As a learner, a teacher or an administrator
  I need a block that shows my next steps

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Miller   |
      | student1 | James     | Carter   |
    And the following "courses" exist:
      | fullname   | shortname |
      | Statistics | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "blocks" exist:
      | blockname         | contextlevel | reference            | pagetypepattern | defaultregion |
      | privateai_welcome | Course       | Acceptance test site | site-index      | side-pre      |
    And the following config values are set as admin:
      | enablemyhome | 1 |
    And Private AI is ready to use

  @javascript @accessibility
  Scenario: A learner hides the first steps, and a teacher finds the tools
    When I log in as "student1"
    And I am on site homepage
    Then I should see "Hello James" in the "Private AI" "block"
    And I should see "Ask a question about your course" in the "Private AI" "block"
    And I should not see "Your courses as a teacher"
    And the ".block-privateai-welcome" "css_element" should meet accessibility standards
    When I press "Hide these steps"
    Then I should not see "Ask a question about your course"
    When I press "Show the first steps again"
    Then I should see "Ask a question about your course" in the "Private AI" "block"
    When I log in as "teacher1"
    And I am on site homepage
    And I change window size to "1366x1600"
    And I click on "Statistics" "text" in the "//details[contains(., 'Draft quiz questions')]" "xpath_element"
    And I click on "Draft quiz questions" "link" in the "Private AI" "block"
    Then I should see "Statistics"

  Scenario: A learner goes from the block to the desk
    When I log in as "student1"
    And I am on site homepage
    And I click on "Your desk: deadlines and news of all your courses" "link" in the "Private AI" "block"
    Then I should see "Your desk"
    And I should see "Moodle has no open deadline for you."

  Scenario: An administrator sees the state of the site
    When I log in as "admin"
    And I am on site homepage
    And I click on "Open Mission Control for the full check" "link" in the "Private AI" "block"
    Then I should see "Mission Control"
