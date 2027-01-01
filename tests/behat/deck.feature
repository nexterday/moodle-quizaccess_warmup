@mod @mod_quiz @quizaccess @quizaccess_warmup
Feature: Students go through the cards before an attempt
  In order to begin a quiz with the subject in mind
  As a student
  I need to read a few cards and start from the last one

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher  | Ines      | Keller   |
      | mara     | Mara      | Lindner  |
    And the following "courses" exist:
      | fullname          | shortname |
      | Electronics A & B | EL1       |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | EL1    | editingteacher |
      | mara    | EL1    | student        |
    And the following "activities" exist:
      | activity | name     | course | idnumber | warmup_duty | warmup_confirmtext   |
      | quiz     | Circuits | EL1    | circuits | 2           | I have read the rules |
    And the following "question categories" exist:
      | contextlevel    | reference | name |
      | Activity module | circuits  | Bank |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext         |
      | Bank             | truefalse | TF1  | Is ohm a unit at all |
    And quiz "Circuits" contains the following questions:
      | question | page |
      | TF1      | 1    |
    And the following "quizaccess_warmup > cards" exist:
      | quiz     | type     | title       | config                                                                     |
      | Circuits | text     | Ohm and all |                                                                            |
      | Circuits | question | One number  | {"kind":"number","value":4.6,"tolerance":0.05,"unit":"A","why":"Use U by R"} |

  @javascript
  Scenario: Go through the deck and start the attempt from the last card
    Given I am on the "circuits" "quiz activity" page logged in as "mara"
    And I should see "Warm-up: a few cards"
    When I follow "Read the cards"
    Then I should see "Card 1 of 2"
    And I should not see "One number"
    And I press "Next"
    And I should see "Card 2 of 2"
    And I set the field "Your answer" to "5"
    And I press "Check"
    And I should see "Not quite"
    And I should see "Use U by R"
    And I press "Next"
    And I should see "Last card"
    And I set the field "I have read the rules" to "1"
    And I press "Start the attempt"
    And I should see "Is ohm a unit at all"

  @javascript
  Scenario: The place is kept after loading the page again
    Given I am on the "circuits" "quizaccess_warmup > deck" page logged in as "mara"
    When I press "Next"
    And I should see "Card 2 of 2"
    And I wait "1" seconds
    And I reload the page
    Then I should see "Card 2 of 2"
    And I press "Back"
    And I should see "Card 1 of 2"

  Scenario: Without scripts the cards form a list
    Given I am on the "circuits" "quizaccess_warmup > deck" page logged in as "mara"
    Then I should see "Ohm and all"
    And I should see "One number"
    And I set the field "Your answer" to "4,6"
    And I press "Check"
    And I should see "Right."
    And I press "Start the attempt"
    And I should see "Please confirm the sentence"
    And I set the field "I have read the rules" to "1"
    And I press "Start the attempt"
    And I should see "You have been through these cards"
    And I press "Start the attempt"
    And I should see "Is ohm a unit at all"

  @javascript
  Scenario: Staff look at the deck and go to the editor
    Given I am on the "circuits" "quiz activity" page logged in as "teacher"
    When I follow "Read the cards"
    Then I should see "Nothing is stored"
    And I press "Show as a list"
    And I should see "One number"
    And I should see "Ohm and all"
    And I follow "Edit the warm-up cards"
    And I should see "Add a card"

  @javascript @accessibility
  Scenario: Use a released card during the attempt
    Given the following "quizaccess_warmup > cards" exist:
      | quiz     | type    | title          | inpanel | config                                       |
      | Circuits | formula | Direct current | 1       | {"rows":"Power at hand \| P = U I"}          |
      | Circuits | text    | Second sheet   | 1       |                                              |
    And the following "quizaccess_warmup > passes" exist:
      | quiz     | user |
      | Circuits | mara |
    And I am on the "circuits" "quiz activity" page logged in as "mara"
    When I press "Attempt quiz"
    And I should not see "Second sheet"
    And I press "Cards at hand"
    Then I should see "Second sheet"
    And I click on "Direct current" "text" in the "#warmup-panel" "css_element"
    And I should see "Power at hand"
    And I should not see "Ohm and all"
    And the "#warmup-panel" "css_element" should meet accessibility standards
    And I reload the page
    And I should see "Power at hand"
    And I am on the "circuits" "quizaccess_warmup > deck" page
    And I should see "Direct current"
    And I should not see "Ohm and all"

  @javascript @accessibility
  Scenario: The deck is accessible
    Given I am on the "circuits" "quizaccess_warmup > deck" page logged in as "mara"
    Then the ".warmup" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I press "Next"
    And the ".warmup" "css_element" should meet accessibility standards
