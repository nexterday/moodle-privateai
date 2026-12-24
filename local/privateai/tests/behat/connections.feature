@local @local_privateai @javascript
Feature: Connect a media worker
  In order to let plugins work with recordings
  As an administrator
  I need to add a media worker and see at once whether it is ready

  Background:
    Given Private AI is ready to use
    And I log in as "admin"
    And I am on the "local_privateai > Connections" page
    And I press "Add media worker"

  Scenario: Add a media worker and correct its model
    Given I set the following fields to these values:
      | Name                  | Lecture hall server      |
      | Worker address        | http://127.0.0.1:8000/v1 |
      | Model for transcripts | large                    |
    When I press "Save changes"
    Then I should see "It knows: mock-whisper, mock-voice."
    And I click on "Edit" "link" in the "Lecture hall server" "table_row"
    And I set the field "Model for transcripts" to "mock-whisper"
    And I press "Save changes"
    And I should see "Saved. The worker is ready, with the model mock-whisper."
    And I click on "Check now" "link" in the "Lecture hall server" "table_row"
    And I should see "The worker is ready, with the model mock-whisper." in the "Lecture hall server" "table_row"
    And I am on the "local_privateai > Mission Control" page
    And I should see "The worker is ready, with the model mock-whisper."

  Scenario: A worker outside the network needs permission
    Given I set the following fields to these values:
      | Name                  | Cloud             |
      | Worker address        | http://8.8.8.8/v1 |
      | Model for transcripts | large             |
    When I press "Save changes"
    Then I should see "is not on this server or the local network"

  Scenario: Add a worker that reads aloud
    Given I set the following fields to these values:
      | Name                    | Voice                    |
      | Worker address          | http://127.0.0.1:8880/v1 |
      | Model for reading aloud | mock-voice               |
    When I press "Save changes"
    Then I should see "Please enter the name of the usual voice"
    And I set the field "Voices" to "heart"
    And I press "Save changes"
    And I should see "Saved. The worker is ready, with the model mock-voice."
