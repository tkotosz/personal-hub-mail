Feature: Take Gmail's push
  In order to hear about new mail within seconds, without asking Gmail again and again
  As the hub
  I want Gmail to announce each change of the owner's mailbox

  Rules:
    - Gmail announces a change through Google Pub/Sub, which signs each push for the hub's push
      subscription. A push signed otherwise, or not at all, is refused, and nothing is kept.
    - A push names the newest point of the mailbox's history. The newest point announced is kept;
      an older one arriving late changes nothing. The worker reads the history up to it.
    - A signed push that names no point is dropped: sending it again would change nothing.

  Background:
    Given the hub watches the mailbox

  Scenario: A signed push is kept, and there is mail to read
    Given a message "m1" arrives
    When Gmail announces the change
    Then the push is taken
    And there is mail to read

  Scenario: A push someone else signed is refused
    Given a message "m1" arrives
    When someone else announces the change
    Then the push is refused
    And there is no mail to read

  Scenario: The newest point announced is kept
    When Gmail announces the point 2005
    And Gmail announces the point 2003
    Then the newest point announced is 2005

  Scenario: A signed push without a point is dropped
    When Gmail sends a push without a point
    Then the push is dropped
    And there is no mail to read
