Feature: Read new mail
  In order to let the owner's rules react to new mail
  As the hub
  I want each new message of the owner's Gmail announced once, as soon as Gmail tells

  Rules:
    - The worker reads the mailbox's history only after Gmail announced a newer point, or after a
      renewal of the watch asked for one read. It never asks Gmail on its own.
    - Every message added since the last read that is new mail is announced once
      (mail.message.received), with its sender, recipients, subject, labels and the names of its
      attachments; never its body.
    - New mail is anything added that is no draft, nothing the owner sent (mail to the owner's own
      address too), no spam, nothing in the trash and no chat. Mail a Gmail filter archives still
      counts.
    - A message is announced once, however often the history is read.
    - When Gmail no longer has the history since the last read, the mail received since then (an
      hour's margin) is listed and announced instead, and the gap is counted.
    - A message Gmail answers for in a way that cannot be read is skipped (its id logged), so the
      mail after it is still announced.
    - Without a Gmail connection, or when Gmail does not answer, nothing is read: the problem is
      kept, and the next try waits a minute.

  Background:
    Given the hub watches the mailbox

  Scenario: New mail is announced with its headers, never its body
    Given this message arrives:
      | id         | m1                    |
      | from       | Ada <ada@example.org> |
      | subject    | Your bill             |
      | labels     | INBOX, Bills          |
      | attachment | bill.pdf              |
      | text       | Pay by Friday         |
    When Gmail announces the change
    And the worker reads new mail
    Then the announcements are "m1"
    And the announcement of "m1" says:
      | from        | ada@example.org |
      | sender name | Ada             |
      | subject     | Your bill       |
      | labels      | INBOX, Bills    |
      | attachments | bill.pdf        |
    And no announcement carries a body

  Scenario: Nothing is read without an announcement
    Given a message "m1" arrives
    When the worker reads new mail
    Then nothing is announced

  Scenario Outline: What is no new mail is not announced
    Given a message "m1" arrives labelled "<labels>"
    When Gmail announces the change
    And the worker reads new mail
    Then nothing is announced

    Examples:
      | labels     |
      | DRAFT      |
      | SENT, INBOX |
      | SPAM       |
      | TRASH      |
      | CHAT       |

  Scenario: Mail a filter archives is announced
    Given a message "m1" arrives labelled "Receipts"
    When Gmail announces the change
    And the worker reads new mail
    Then the announcements are "m1"

  Scenario: A message is announced once
    Given a message "m1" arrives
    And Gmail announced the change
    And the worker read new mail
    When a label changes
    And Gmail announces the change
    And the worker reads new mail
    Then the announcements are "m1"

  Scenario: Several messages are announced in the order they arrived
    Given a message "m1" arrives
    And a message "m2" arrives
    When Gmail announces the change
    And the worker reads new mail
    Then the announcements are "m1, m2"

  Scenario: A message deleted before it is read is not announced
    Given a message "m1" arrives
    And the message "m1" is deleted for good
    When Gmail announces the change
    And the worker reads new mail
    Then nothing is announced

  Scenario: A message whose answer cannot be read is skipped, not the mail after it
    Given a message "m1" arrives
    And Gmail's answer for "m1" cannot be read
    And a message "m2" arrives
    When Gmail announces the change
    And the worker reads new mail
    Then the announcements are "m2"
    And "m1" was skipped

  Scenario: When the history is gone, the mail since the last read is announced
    Given Gmail no longer has the history since the last read
    And a message "m1" arrives
    When Gmail announces the change
    And the worker reads new mail
    Then the announcements are "m1"
    And the gaps counted are 1

  Scenario: Without a connection nothing is read, and the next try waits a minute
    Given a message "m1" arrives
    And Gmail announced the change
    And Gmail is not granted to mail
    When the worker reads new mail
    Then nothing is announced
    And the problem is "not_granted"
    When the owner grants Gmail to mail
    And the worker reads new mail
    Then nothing is announced
    When a minute passes
    And the worker reads new mail
    Then the announcements are "m1"
    And there is no problem

  Scenario: Gmail not answering is kept as the problem, and tried again a minute later
    Given a message "m1" arrives
    And Gmail announced the change
    And Gmail does not answer
    When the worker reads new mail
    Then reading failed
    And the problem is "unavailable"
    When Gmail answers again
    And a minute passes
    And the worker reads new mail
    Then the announcements are "m1"
