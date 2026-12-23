Feature: List conversations
  In order to sort the mail a few conversations at a time
  As the owner
  I want the newest conversations that match, without the ones already seen

  Rules:
    - A batch holds the newest matching conversations, 50 at most, and says whether there are more.
    - Conversations already seen are left out when the owner names them.
    - Every batch starts from the newest again, because sorting changes what matches.
    - Nothing in the mailbox changes, and mail keeps no copy.

  Background:
    Given these conversations, oldest first:
      | id | subject       | labels        |
      | c1 | Water bill    | INBOX         |
      | c2 | Concert       | INBOX, UNREAD |
      | c3 | Gas bill      | INBOX, UNREAD |
      | c4 | Archived bill | UNREAD        |

  Scenario: The newest come first, and there are more
    When the owner asks for 2 conversations
    Then the conversations are "c4, c3"
    And there are more conversations

  Scenario: The ones already seen are left out
    When the owner asks for 2 conversations without "c4, c3"
    Then the conversations are "c2, c1"
    And there are no more conversations

  Scenario: A search and the labels a conversation must have both count
    When the owner searches "bill" among those labelled "INBOX, UNREAD"
    Then the conversations are "c3"

  Scenario: One batch holds 50 at most
    Given 60 newer conversations
    When the owner asks for 1000 conversations
    Then 50 conversations are given
    And there are more conversations

  Scenario: Without a Gmail connection there is nothing to give
    Given Gmail is not granted to mail
    When the owner asks for 2 conversations
    Then mail has no Gmail connection
