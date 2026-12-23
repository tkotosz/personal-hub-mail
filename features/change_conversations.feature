Feature: Change conversations
  In order to sort the mail with a swipe, and take it back when it was the wrong one
  As the owner
  I want conversations labelled, archived, marked read or moved to the trash

  Rules:
    - A change is for the whole conversation, every message of it.
    - Archiving takes the label INBOX away, marking read takes UNREAD away.
    - The trash is not the end: a conversation can be taken out of it again. Nothing is deleted.
    - Changing a conversation into the state it is in already succeeds.
    - Several change at once, 50 at most. One that cannot be changed does not stop the others.
    - A change that makes no sense is refused, and then nothing changes at all.
    - The hub is not told: it is the owner sorting mail, as in Gmail itself.

  Background:
    Given these conversations, oldest first:
      | id | subject    | labels        |
      | c1 | Water bill | INBOX, UNREAD |
      | c2 | Concert    | INBOX         |

  Scenario: Marked read and archived, then taken back
    When the owner takes "INBOX, UNREAD" from "c1"
    Then "c1" is labelled ""
    When the owner adds "INBOX, UNREAD" to "c1"
    Then "c1" is labelled "INBOX, UNREAD"
    And the hub is told ""

  Scenario: To the trash and out of it
    When the owner moves "c1" to the trash
    Then the trash holds "c1"
    When the owner takes "c1" out of the trash
    Then the trash holds ""

  Scenario: One that cannot be changed does not stop the others
    Given Gmail refuses to change "c1"
    When the owner takes "INBOX" from "c1, c2, gone"
    Then "c1, gone" could not be changed
    And "c1" is labelled "INBOX, UNREAD"
    And "c2" is labelled ""

  Scenario Outline: A change that makes no sense is refused
    When the owner adds "<added>" to and takes "<taken>" from "<ids>"
    Then the change of conversations is refused
    And "c2" is labelled "INBOX"

    Examples:
      | ids    | added   | taken   |
      | c2     |         |         |
      | c2     | STARRED | STARRED |
      | c2     | TRASH   |         |
      | c2     |         | SPAM    |
      | c2, c2 |         | INBOX   |
      |        |         | INBOX   |

  Scenario: More than 50 at once are refused
    Given 60 newer conversations
    When the owner takes "INBOX" from every conversation
    Then the change of conversations is refused

  Scenario: Without a Gmail connection nothing changes
    Given Gmail is not granted to mail
    When the owner takes "INBOX" from "c1"
    Then mail has no Gmail connection
