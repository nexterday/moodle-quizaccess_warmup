@mod @mod_quiz @quizaccess @quizaccess_warmup
Feature: See who is ready and let somebody through
  In order to begin an exam on time
  As a teacher
  I need to see who has not finished the warm-up and let single people start without it

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | mara     | Mara      | Coulomb  |
      | jonas    | Jonas     | Watt     |
      | lin      | Lin       | Ampere   |
    And the following "courses" exist:
      | fullname          | shortname |
      | Electronics A & B | EL1       |
    And the following "course enrolments" exist:
      | user  | course | role    |
      | mara  | EL1    | student |
      | jonas | EL1    | student |
      | lin   | EL1    | teacher |
    And the following "activities" exist:
      | activity | name     | course | idnumber | warmup_duty |
      | quiz     | Circuits | EL1    | circuits | 2           |
    And the following "question categories" exist:
      | contextlevel | reference | name |
      | Course       | EL1       | Test |
    And the following "questions" exist:
      | questioncategory | qtype     | name  | questiontext             |
      | Test             | truefalse | First | Current flows in a loop. |
    And quiz "Circuits" contains the following questions:
      | question | page |
      | First    | 1    |
    And the following "quizaccess_warmup > cards" exist:
      | quiz     | title       |
      | Circuits | Ohm and all |
    And the following "quizaccess_warmup > passes" exist:
      | quiz     | user |
      | Circuits | mara |

  @javascript @accessibility
  Scenario: Let one student through
    Given I am on the "circuits" "quiz activity" page logged in as "lin"
    When I follow "Who is ready"
    Then the following should exist in the "reportbuilder-table" table:
      | First name   | State     |
      | Mara Coulomb | Ready     |
      | Jonas Watt   | Not begun |
    And the "region-main" "region" should meet accessibility standards
    And I press "Let through without the warm-up" action in the "Jonas Watt" report row
    And I set the field "Reason" to "Bus & train were late"
    And I press "Let through without the warm-up"
    And I should see "Saved. The quiz can be started without the warm-up."
    And I should see "Jonas Watt: Bus & train were late"
    And I am on the "circuits" "quiz activity" page logged in as "jonas"
    And I press "Attempt quiz"
    And I should see "Current flows in a loop."

  Scenario: Take it back
    Given the following "quizaccess_warmup > exemptions" exist:
      | quiz     | user  | reason       |
      | Circuits | jonas | Bus was late |
    And I am on the "circuits" "quizaccess_warmup > report" page logged in as "lin"
    When I press "Take back: Jonas Watt"
    Then I should see "Taken back."
    And I should not see "Bus was late"

  Scenario: Students are not led to the page
    Given I am on the "circuits" "quiz activity" page logged in as "mara"
    Then I should see "Read the cards"
    And I should not see "Who is ready"
