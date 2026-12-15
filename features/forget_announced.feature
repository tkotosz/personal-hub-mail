Feature: Forget announced messages
  In order to keep no more of the owner's mail than needed
  As the hub
  I want the ids of announced messages forgotten after 30 days

  Rules:
    - mail keeps only the ids of the messages it announced, to announce each once, for 30 days.

  Scenario: Ids older than 30 days are forgotten
    Given the hub watches the mailbox
    And a message "m1" arrives
    And Gmail announced the change
    And the worker read new mail
    When 31 days pass
    And the daily purge runs
    Then 1 message id is forgotten
