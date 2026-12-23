Feature: Estimate conversations
  In order to know about how much a search holds
  As the owner
  I want Gmail's estimate

  Rules:
    - The number is Gmail's own estimate, asked for without reading the conversations.

  Scenario: A search
    Given these conversations, oldest first:
      | id | subject    | labels |
      | c1 | Water bill | INBOX  |
      | c2 | Concert    | INBOX  |
      | c3 | Gas bill   |        |
    When the owner estimates "bill"
    Then the estimate is 2
