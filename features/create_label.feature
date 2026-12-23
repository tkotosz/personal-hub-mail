Feature: Create a label
  In order to sort mail into a new pile without leaving the hub
  As the owner
  I want to make a label

  Rules:
    - A label has a name of 1 to 225 characters; spaces around it do not count.
    - No two labels have the same name.

  Scenario: A new label
    When the owner makes the label " Later "
    Then the label "Later" is there

  Scenario: The name is taken
    Given the owner made the labels "Later"
    When the owner makes the label "Later"
    Then there is such a label already

  Scenario: No name
    When the owner makes the label " "
    Then the name is refused
