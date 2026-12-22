Feature: Update a message
  In order to keep the inbox for what still needs the owner (a bill whose PDF is in the hub is done)
  As the owner, or one of the owner's rules
  I want a message of the owner's Gmail archived, marked read or labelled

  Rules:
    - One message changes, not its conversation: archiving takes it out of the inbox, moving it
      back puts it in again; marking it read or unread; adding or taking away labels by name.
    - Labels are named as mail_get shows them; a label that does not exist is refused and nothing
      changes (mail never makes labels). Names are matched without regard to case, as in Gmail.
    - Changing a message into the state it is already in succeeds, so a retried rule step is
      harmless.
    - Something must change, and no label is both added and taken away.
    - Trash, spam, drafts, sent mail and chats are left to Gmail: mail never trashes or deletes.
    - A change is not new mail: it is never announced as received.
    - A message archived, and labels added or taken away, are told to the hub; reading a message and
      moving it back to the inbox are not.

  Background:
    Given the hub watches the mailbox
    And a message "m1" arrives labelled "INBOX, UNREAD, CATEGORY_UPDATES"

  Scenario: Archived and marked read
    When the owner archives "m1" and marks it read
    Then the labels of "m1" are "CATEGORY_UPDATES"
    And the labels given are "CATEGORY_UPDATES"

  Scenario: Moved back to the inbox and marked unread
    Given the owner archived "m1" and marked it read
    When the owner moves "m1" back to the inbox and marks it unread
    Then the labels of "m1" are "CATEGORY_UPDATES, INBOX, UNREAD"

  Scenario: Labels added and taken away by name
    Given the label "Bills" exists
    When the owner changes "m1" with:
      | addLabels    | bills            |
      | removeLabels | CATEGORY_UPDATES |
    Then the labels of "m1" are "INBOX, UNREAD, Bills"

  Scenario: A change into the state it is in already succeeds
    Given the owner archived "m1" and marked it read
    When the owner archives "m1" and marks it read
    Then the labels given are "CATEGORY_UPDATES"

  Scenario: A label that does not exist is refused and nothing changes
    When the owner changes "m1" with:
      | inbox     | false |
      | addLabels | Bills |
    Then the label "Bills" is not found
    And the labels of "m1" are "INBOX, UNREAD, CATEGORY_UPDATES"

  Scenario Outline: A change that cannot be made is refused
    When the owner changes "m1" with:
      | inbox        | <inbox>  |
      | addLabels    | <add>    |
      | removeLabels | <remove> |
    Then the change is refused for "<field>"
    And the labels of "m1" are "INBOX, UNREAD, CATEGORY_UPDATES"

    Examples:
      | inbox | add   | remove | field        |
      |       |       |        | the change   |
      | false | inbox |        | the change   |
      |       | TRASH |        | addLabels    |
      |       |       | spam   | removeLabels |

  Scenario: A change is no new mail
    Given the worker read new mail
    When the owner archives "m1" and marks it read
    And Gmail announces the change
    And the worker reads new mail
    Then the announcements are "m1"

  Scenario Outline: The hub is told what changed
    Given the label "Bills" exists
    When the owner changes "m1" with:
      | inbox        | <inbox>  |
      | read         | <read>   |
      | addLabels    | <add>    |
      | removeLabels | <remove> |
    Then the hub is told "<told>"

    Examples:
      | inbox | read | add   | remove           | told                                         |
      | false | true |       |                  | mail.message.archived                        |
      |       |      |       | inbox            | mail.message.archived                        |
      |       |      | Bills | CATEGORY_UPDATES | mail.message.labeled                         |
      | false |      | Bills |                  | mail.message.archived, mail.message.labeled  |
      |       | true |       |                  |                                              |
      | true  |      |       |                  |                                              |

  Scenario: A change that could not be made is not told
    When the owner changes "m1" with:
      | inbox     | false |
      | addLabels | Bills |
    Then the hub is told ""

  Scenario: A message that is not there is not found
    When the owner archives "nothing" and marks it read
    Then the message is not found

  Scenario: Without a Gmail connection nothing changes
    Given Gmail is not granted to mail
    When the owner archives "m1" and marks it read
    Then mail has no Gmail connection
