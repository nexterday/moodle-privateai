@tool @tool_privateai_tune
Feature: Tuning studio
  In order to have a model with the tone of my institution
  As a teacher and as an administrator
  I need to release examples and to train a model with them

  Background:
    Given the following "courses" exist:
      | fullname            | shortname |
      | Harbour Ecology 101 | HE101     |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Lena      | Miller   |
      | student1 | James     | Carter   |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | HE101  | editingteacher |
      | student1 | HE101  | student        |
    And Private AI is ready to use
    And the following config values are set as admin:
      | behattuning | {"available":true,"bases":["small-3b"],"least":2,"most":100} | local_privateai |
    And a Private AI Engine is connected

  @javascript @accessibility
  Scenario: Release examples and train a model
    Given I am on the "HE101" "Course" page logged in as "teacher1"
    When I navigate to "Examples for a model" in current page administration
    Then I should see "repeated to everybody on this site"
    And the "region-main" "region" should meet accessibility standards
    And I follow "Add an example"
    And I set the following fields to these values:
      | Question                                                                                                                       | When is the lab open?       |
      | Answer the model should give                                                                                                   | Ask James Carter.           |
      | I have read both texts. They hold no name and no other detail of a person, and everybody on this site may read them.           | 1                           |
    And I press "Save changes"
    And I should see "a trained model cannot forget it"
    And I set the field "Answer the model should give" to "Every weekday from 8 to 18."
    And I press "Save changes"
    And I should see "The example was released."
    And I follow "Add an example"
    And I set the following fields to these values:
      | Question                                                                                                                       | Which book do I need?       |
      | Answer the model should give                                                                                                   | The third edition or later. |
      | I have read both texts. They hold no name and no other detail of a person, and everybody on this site may read them.           | 1                           |
    And I press "Save changes"
    And I should see "This course has 2 examples."

    And I am on the "HE101" "Course" page logged in as "admin"
    And I navigate to "Plugins > Admin tools > Tuning studio" in site administration
    And I should see "Harbour Ecology 101"
    And I follow "Train a model"
    And I set the following fields to these values:
      | Name of the new model       | harbour-tutor |
      | Harbour Ecology 101 (2)     | 1             |
    And I set the field "I understand that the model can repeat the examples to everybody who uses it, and that it cannot forget single examples." to "1"
    And I set the field "The licence of the model to start from allows changed versions, and I keep to its terms." to "1"
    And I press "Train a model"
    And I should see "The training was ordered."
    And I should see "harbour-tutor"
    And the "region-main" "region" should meet accessibility standards
    And I press "Delete harbour-tutor"
    And I should see "This cannot be undone."
    And I press "Delete"
    And I should see "The training \"harbour-tutor\" was deleted."

  Scenario: Learners do not see the examples
    When I am on the "HE101" "Course" page logged in as "student1"
    Then I should not see "Examples for a model"
