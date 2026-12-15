Feature: Save an attachment
  In order to put what arrives by mail where it belongs (a bill into the bills import folder)
  As the owner, or one of the owner's rules
  I want an attachment of a message written to the hub's files

  Rules:
    - The attachment is written to mail's own folder, by the month the message was received and
      the message: mail/attachments/<yyyy-mm>/<message id>/<file name>. A rule moves it on.
    - Saving the same attachment again gives the same file.
    - A message or an attachment that is not there is refused, and nothing is written.

  Background:
    Given the hub watches the mailbox

  Scenario: An attachment is written to mail's folder
    Given a message "m1" arrives on "2026-12-15" with the attachment "bill.pdf"
    When the owner saves the attachment "bill.pdf" of "m1"
    Then the file "mail/attachments/2026-12/m1/bill.pdf" holds the attachment

  Scenario: Saving it again gives the same file
    Given a message "m1" arrives on "2026-12-15" with the attachment "bill.pdf"
    And the owner saved the attachment "bill.pdf" of "m1"
    When the owner saves the attachment "bill.pdf" of "m1"
    Then the same file is given
    And mail's folder holds 1 file

  Scenario: An attachment the message does not have is refused
    Given a message "m1" arrives on "2026-12-15" with the attachment "bill.pdf"
    When the owner saves the attachment "other.pdf" of "m1"
    Then the attachment is not found
    And mail's folder holds 0 files

  Scenario: A message that is not there is refused
    When the owner saves the attachment "bill.pdf" of "nothing"
    Then the message is not found
