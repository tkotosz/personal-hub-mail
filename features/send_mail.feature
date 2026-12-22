Feature: Send mail
  In order to write to other people from the hub
  As the owner, or one of the owner's rules the owner allowed to send
  I want mail sent from the owner's Gmail

  Rules:
    - Mail goes to 1 to 20 addresses, has a subject of 1 to 250 characters on one line and a plain
      text of at most 100,000 characters.
    - Files from the hub may be attached: at most 10, 18 MB in all, from mail's own folder.
    - Mail sent is told to the hub, without whom it went to or what it said.
    - Mail that breaks a rule is refused, saying which part and why; nothing is sent.
    - Sent mail carries the SENT label in the owner's mailbox, so it is never announced as new
      mail, even when it goes to the owner's own address.

  Scenario: Mail is sent
    When the owner sends "Hello there" to "bea@example.org" with the subject "Hello"
    Then mail was sent to "bea@example.org" with the subject "Hello"
    And the hub is told "mail.message.sent"

  Scenario: A file from mail's folder is attached
    Given mail's folder holds "mail/out/statement.pdf"
    When the owner sends "See attached" to "bea@example.org" with the subject "Statement" and the file "mail/out/statement.pdf"
    Then mail was sent with the attachment "statement.pdf"

  Scenario Outline: Mail that breaks a rule is refused
    When the owner sends "<text>" to "<to>" with the subject "<subject>"
    Then the mail is refused because of the <part>
    And no mail was sent
    And the hub is told ""

    Examples:
      | to              | subject | text  | part    |
      | not an address  | Hello   | Hi    | to      |
      |                 | Hello   | Hi    | to      |
      | bea@example.org |         | Hi    | subject |

  Scenario: A subject of 251 characters is refused
    When the owner sends mail with a subject of 251 characters
    Then the mail is refused because of the subject

  Scenario: A file outside mail's folder is not found
    Given the hub holds "bills/statement.pdf"
    When the owner sends "See attached" to "bea@example.org" with the subject "Statement" and the file "bills/statement.pdf"
    Then the file to attach is not found
    And no mail was sent

  Scenario: Without a connection nothing is sent
    Given Gmail is not granted to mail
    When the owner sends "Hello there" to "bea@example.org" with the subject "Hello"
    Then mail has no Gmail connection
