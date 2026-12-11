@vrroomruntime @vrroomruntime_companion
Feature: Companion service settings and connection test
  In order to set up live rooms through the companion service
  As an administrator
  I need to save the companion settings and test the connection

  # Without JavaScript: the secret field is a plain input (with JavaScript, core's unmask widget hides it until clicked).
  Scenario: The administrator saves the address and the secret, then runs the test
    Given I log in as "admin"
    And I navigate to "Plugins > Activity modules > VR room > Companion service" in site administration
    When I set the following fields to these values:
      | Companion address | https://companion.example.invalid           |
      | Shared secret     | behatsecret0123456789abcdefghijklmnopqrstuv |
    And I press "Save changes"
    Then I should see "Changes saved"
    And I should not see "behatsecret0123456789abcdefghijklmnopqrstuv"
    And I navigate to "Plugins > Activity modules > VR room > Test the companion connection" in site administration
    And I should see "https://companion.example.invalid"
    And I should not see "behatsecret0123456789abcdefghijklmnopqrstuv"
    And I press "Run the test"
    And I should see "Passed" in the "The settings are complete" "table_row"
    And I should see "Check from this browser"

  Scenario: Long addresses and a voice server do not overload the page's JavaScript call
    # js_call_amd() arguments over 1024 characters raise a developer debugging message, which fails the scenario.
    Given the following config values are set as admin:
      | url           | https://companion.example.invalid/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa | vrroomruntime_companion |
      | secret        | behatsecret0123456789abcdefghijklmnopqrstuv | vrroomruntime_companion |
      | livekiturl    | wss://voice.example.invalid                 | vrroomruntime_companion |
      | livekitkey    | behatkey                                    | vrroomruntime_companion |
      | livekitsecret | behatlivekit0123456789abcdefghijklmnopqrstu | vrroomruntime_companion |
    When I log in as "admin"
    And I navigate to "Plugins > Activity modules > VR room > Test the companion connection" in site administration
    Then I should see "Check from this browser"
    And I should see "Check voice from this browser"
    And I should not see "behatlivekit0123456789abcdefghijklmnopqrstu"
