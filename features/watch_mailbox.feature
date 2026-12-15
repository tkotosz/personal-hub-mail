Feature: Watch the mailbox
  In order to keep Gmail announcing new mail to the hub
  As the hub
  I want the watch on the owner's mailbox started and renewed

  Rules:
    - The watch makes Gmail announce every change of the mailbox. Gmail ends it after 7 days, so
      the worker renews it once a day.
    - The first watch starts the reading at the mailbox's point then: mail received before it is
      not announced.
    - After every start or renewal the history is read once, which closes a gap a dropped
      announcement left.
    - A watch starts at once when Gmail is granted to mail, or when the owner asks for it. A watch
      that failed is tried again by the worker after an hour.
    - Without a Gmail connection no watch starts, and the problem is kept.

  Scenario: The first watch starts at the mailbox's point
    Given a message "old" arrives
    When the hub starts watching the mailbox
    Then the watch ends in 7 days
    When the worker reads new mail
    Then nothing is announced

  Scenario: A renewal reads the history once, closing a gap
    Given the hub watches the mailbox
    And a message "m1" arrives
    When a day passes
    And the worker renews the watch when it is due
    And the worker reads new mail
    Then the announcements are "m1"

  Scenario: The watch is renewed once a day
    Given the hub watches the mailbox
    When 23 hours pass
    And the worker renews the watch when it is due
    Then Gmail was asked for 1 watch
    When an hour passes
    And the worker renews the watch when it is due
    Then Gmail was asked for 2 watches

  Scenario: A watch that failed is tried again after an hour
    Given Gmail is not granted to mail
    When the worker renews the watch when it is due
    Then the problem is "not_granted"
    And Gmail was asked for 0 watches
    When the owner grants Gmail to mail
    And 10 minutes pass
    And the worker renews the watch when it is due
    Then Gmail was asked for 0 watches
    When an hour passes
    And the worker renews the watch when it is due
    Then Gmail was asked for 1 watch
    And there is no problem

  Scenario: Gmail granted to mail starts the watch at once
    Given Gmail is not granted to mail
    And the worker renewed the watch when it was due
    When the owner grants Gmail to mail
    And the hub starts watching the mailbox
    Then Gmail was asked for 1 watch
