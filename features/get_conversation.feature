Feature: Get a conversation
  In order to read a conversation before deciding what to do with it
  As the owner
  I want every message of it in full

  Rules:
    - A conversation is read from Gmail when asked for; mail keeps no copy. Reading it here does not
      mark it read.
    - A conversation that is not there is not found.

  Background:
    Given these conversations, oldest first:
      | id | subject    | labels        |
      | c1 | Water bill | INBOX, UNREAD |

  Scenario: A conversation is read with its messages
    When the owner reads the conversation "c1"
    Then it is about "Water bill" and has 1 message

  Scenario: A conversation that is not there is not found
    When the owner reads the conversation "nothing"
    Then the conversation is not found
