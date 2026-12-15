Feature: Get a message
  In order to read a message a rule or the owner asks about
  As the owner, or one of the owner's rules
  I want a message of the owner's Gmail read, with its plain-text body

  Rules:
    - A message is read from Gmail when asked for; mail keeps no copy.
    - A message that is not there is not found.

  Scenario: A message is read with its body
    Given the hub watches the mailbox
    And a message "m1" arrives with the text "Pay by Friday"
    When the owner reads the message "m1"
    Then its text is "Pay by Friday"

  Scenario: A message that is not there is not found
    When the owner reads the message "nothing"
    Then the message is not found
