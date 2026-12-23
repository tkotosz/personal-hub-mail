Feature: List labels
  In order to sort mail by the labels the owner made
  As the owner
  I want to see them

  Rules:
    - Only the labels the owner made are listed, not Gmail's own.

  Scenario: The owner's labels
    Given the owner made the labels "Bills, Later"
    When the owner lists the labels
    Then the labels listed are "Bills, Later"

  Scenario: Without a Gmail connection there are none to give
    Given Gmail is not granted to mail
    When the owner lists the labels
    Then mail has no Gmail connection
