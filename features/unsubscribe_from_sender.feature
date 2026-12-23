Feature: Unsubscribe from a sender
  In order to get less mail to sort
  As the owner
  I want the sender of a conversation asked to stop

  Rules:
    - Only a sender whose mail offers it with one request is asked; a web page to fill in or an email
      to send is the owner's to do.
    - The address asked is the one in the mail, never one given from outside.
    - What the sender said is told: accepted, refused, or not reachable.

  Scenario Outline: The sender is asked, and its answer told
    Given a conversation "c1" that offers "ONE_CLICK" at "https://news.example/leave"
    And the sender will say "<answer>"
    When the owner unsubscribes from "c1"
    Then the sender was asked at "https://news.example/leave"
    And the sender said "<answer>"

    Examples:
      | answer      |
      | ACCEPTED    |
      | REFUSED     |
      | UNREACHABLE |

  Scenario Outline: No way out with one request
    Given a conversation "c1" that offers "<way>" at "<address>"
    When the owner unsubscribes from "c1"
    Then it cannot be done with one request
    And no sender was asked

    Examples:
      | way  | address                    |
      | WEB  | https://news.example/leave |
      | MAIL | mailto:leave@news.example  |

  Scenario: A conversation that offers nothing
    Given these conversations, oldest first:
      | id | subject | labels |
      | c1 | Hello   | INBOX  |
    When the owner unsubscribes from "c1"
    Then it cannot be done with one request

  Scenario: A conversation that is not there
    When the owner unsubscribes from "nothing"
    Then the conversation is not found
