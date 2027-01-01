@mod @mod_quiz @quizaccess @quizaccess_warmup
Feature: Teachers prepare the cards of a warm-up
  In order to bring everybody into the subject before the clock starts
  As a teacher
  I need to write cards, order them and see how they look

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
      | activity | name     | course | idnumber | warmup_duty |
      | quiz     | Circuits | EL1    | circuits | 3           |
      | quiz     | Fields   | EL1    | fields   | 2           |
    And the following "quizaccess_warmup > cards" exist:
      | quiz   | type | title         |
      | Fields | text | Charges |
      | Fields | text | Units         |

  @javascript
  Scenario: Write a question and see it while typing
    Given I am on the "circuits" "quizaccess_warmup > editor" page logged in as "teacher"
    And I should see "There are no cards yet"
    When I click on "Choice, number, or true and false" "link"
    And I set the following fields to these values:
      | Title    | p<0.05 & co                         |
      | Question | Which of these is measured in ohm? |
      | Answer 1 | Current                             |
      | Answer 2 | Resistance                          |
    And I press "Save the card"
    Then I should see "The card was saved."
    And I should see "p<0.05 & co"
    And I should see "From the second attempt on, nothing is shown"
    And I should see "Shown after the answer" in the "[data-region=preview]" "css_element"

  @javascript
  Scenario: The preview follows the form
    Given I am on the "circuits" "quizaccess_warmup > editor" page logged in as "teacher"
    When I click on "A question in front" "link"
    And I set the field "Back" to "It gets smaller"
    Then I should see "Flashcard" in the "[data-region=preview]" "css_element"
    And I press "Turn over"
    And I should see "It gets smaller" in the "[data-region=preview]" "css_element"
    And I press "Save the card"
    And I should see "Required"

  @javascript
  Scenario: Order, duplicate and delete cards
    Given I am on the "fields" "quizaccess_warmup > editor" page logged in as "teacher"
    When I click on "Move Units" "button"
    And I click on "To the top of the list" "link" in the "Move Units" "dialogue"
    And I reload the page
    Then "Units" "link" should appear before "Charges" "link"
    And I press "Move down: Units"
    And "Charges" "link" should appear before "Units" "link"
    And I press "Duplicate: Units"
    And I should see "The card was duplicated."
    And I press "Delete: Charges"
    And I should see "Delete the card"
    And I press "Delete"
    And I should see "The card was deleted."
    And I should not see "Charges"

  Scenario: Take cards over from another quiz
    Given I am on the "circuits" "quizaccess_warmup > editor" page logged in as "teacher"
    When I follow "Copy from another quiz"
    And I follow "Fields"
    And I set the field "Units Text" to "0"
    And I press "Copy these cards"
    Then I should see "Cards copied: 1"
    And I should see "Charges"
    And I should not see "Units"

  @javascript
  Scenario: A preset fills in the settings of the quiz
    Given I am on the "fields" "quiz activity editing" page logged in as "teacher"
    When I expand all fieldsets
    And I set the field "Preset" to "Before the lab: needed each time, with a sentence to confirm"
    Then the field "Warm-up" matches value "Before each attempt"
    And the field "Sentence to confirm" matches value "I have read the safety rules and will follow them."
    And I press "Save and display"
    And I should see "Warm-up: a few cards"

  @javascript @accessibility
  Scenario: The editor is accessible
    Given I am on the "fields" "quizaccess_warmup > editor" page logged in as "teacher"
    Then the ".warmup" "css_element" should meet accessibility standards with "best-practice" extra tests
    And I follow "Units"
    And I should see "Units" in the "[data-region=preview]" "css_element"
    And the "[data-region=preview]" "css_element" should meet accessibility standards
