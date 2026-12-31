@local @local_aivideo @javascript
Feature: Practise speaking a language
  In order to talk without being shy
  As a learner
  I need a partner who answers at my level and tells me what to say better

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | French 1 | FR1       |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Müller   |
      | student1 | Aisha     | Khan     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | FR1    | editingteacher |
      | student1 | FR1    | student        |
    And Private AI is ready to use
    And the Private AI Engine answers the task "language_partner" with:
      """
      {"text": "Mock reply"}
      """
    And the Private AI Engine answers the task "language_feedback" with:
      """
      {"praise": "Mock praise", "corrections": [], "next": "Mock step"}
      """

  Scenario: A teacher writes, changes and deletes an exercise
    Given I am on the "FR1" "course" page logged in as "teacher1"
    When I navigate to "Speaking practice" in current page administration
    Then I should see "Write the first one"
    And I click on "New speaking exercise" "link"
    And I set the following fields to these values:
      | Name                 | At the bakery    |
      | Language             | French           |
      | Level                | A1               |
      | Who learners talk to | A friendly baker |
    And I press "Save changes"
    And I should see "The exercise is saved."
    And I should see "At the bakery"
    And I should see "Learners who practised: 0"
    And I click on "Edit: At the bakery" "link"
    And I set the field "id_visible" to "0"
    And I press "Save changes"
    And I should see "Hidden from learners"
    And I click on "Delete: At the bakery" "link"
    And I press "Delete"
    And I should see "The exercise is deleted."
    And I should not see "At the bakery"

  Scenario: A learner types, gets feedback and deletes the conversation
    Given the following "local_aivideo > practices" exist:
      | course | title         |
      | FR1    | At the bakery |
    And I am on the "FR1" "course" page logged in as "student1"
    When I navigate to "Speaking practice" in current page administration
    And I press "Start talking: At the bakery"
    Then I should see "Mock reply"
    And I should see "You can still speak 4 times."
    And "Finish and get feedback" "button" should not be visible
    And I set the field "Or type what you want to say" to "Je veux un pain"
    And I press "Send"
    And I should see "Je veux un pain"
    And I should see "You can still speak 3 times."
    And the field "Or type what you want to say" matches value ""
    And I press "Finish and get feedback"
    And I should see "What went well"
    And I should see "Mock praise"
    And I press "Delete this conversation"
    And I click on "Delete" "button" in the "Delete" "dialogue"
    And I should see "The conversation is deleted."
    And I should see "Start talking"

  Scenario: The partner is gone in the middle of a conversation, and nothing is lost
    Given the following "local_aivideo > practices" exist:
      | course | title         |
      | FR1    | At the bakery |
    And I am on the "FR1" "local_aivideo > Practice" page logged in as "student1"
    And I press "Start talking: At the bakery"
    And I should see "You can still speak 4 times."
    And the AI server is off
    When I set the field "Or type what you want to say" to "Je veux un pain"
    And I press "Send"
    Then I should see "not available right now"
    And I should not see "127.0.0.1"
    And I should see "You can still speak 4 times."
    And the field "Or type what you want to say" matches value "Je veux un pain"
    And the AI server is on again
    And I press "Send"
    And I should see "You can still speak 3 times."
    And the field "Or type what you want to say" matches value ""

  Scenario: A learner speaks and listens
    Given a media worker is connected
    And a media worker that reads aloud is connected
    And the following "local_aivideo > practices" exist:
      | course | title         |
      | FR1    | At the bakery |
    And I am on the "FR1" "local_aivideo > Practice" page logged in as "student1"
    When I press "Start talking: At the bakery"
    And I should see "Mock reply"
    And the browser has a microphone
    And I click on "Speak" "button"
    Then I should see "We are listening."
    And I wait "1" seconds
    And I click on "Discard" "button"
    And I should see "You can still speak 4 times."
    And I click on "Speak" "button"
    And I wait "1" seconds
    And I click on "Stop and send" "button"
    And I should see "Water evaporates. Then it rains."
    And I should see "You can still speak 3 times."
    And I click on "Listen" "button"
    And I should not see "went wrong"

  Scenario: Without the engine learners read whom to ask
    Given the following "local_aivideo > practices" exist:
      | course | title         |
      | FR1    | At the bakery |
    And the Private AI Engine is not connected
    When I am on the "FR1" "local_aivideo > Practice" page logged in as "student1"
    Then I should see "Please ask your administrator to connect the Private AI Engine."
    And "Start talking: At the bakery" "button" should not exist

  Scenario: A learner does not get to the pages of the teacher by their address
    When I am on the "FR1" "Course" page logged in as "student1"
    Then these pages of the course "FR1" are open:
      | /local/aivideo/practice.php |
    And these pages of the course "FR1" are closed:
      | /local/aivideo/index.php         |
      | /local/aivideo/create.php        |
      | /local/aivideo/practice_edit.php |
    And I am on the "FR1" "Course" page logged in as "teacher1"
    And these pages of the course "FR1" are open:
      | /local/aivideo/index.php         |
      | /local/aivideo/create.php        |
      | /local/aivideo/practice_edit.php |
