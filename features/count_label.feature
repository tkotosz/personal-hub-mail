Feature: Count a label
  In order to know how much is left to sort
  As the owner
  I want the exact number of conversations with a label

  Rules:
    - The number is exact, with those that have an unread message counted apart.
    - The inbox counts as a label. A label that does not exist is not found.

  Background:
    Given these conversations, oldest first:
      | id | subject    | labels        |
      | c1 | Water bill | INBOX         |
      | c2 | Concert    | INBOX, UNREAD |
      | c3 | Gas bill   | UNREAD        |

  Scenario: The inbox
    When the owner counts "INBOX"
    Then there are 2 conversations, 1 of them unread

  Scenario: A label that does not exist
    When the owner counts "Label_9"
    Then there is no such label
