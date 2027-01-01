# Test plan

For people who want to try the plugin by hand, take over testing or trace a fault. The boxes stay empty here: tick them in your own copy.

| Tester | Date | Plugin | Moodle, PHP, database | Browsers and devices |
|:--|:--|:--|:--|:--|
| | | | | |

## Test site

Moodle 5.0 to 5.3, PHP 8.2 to 8.4, PostgreSQL or MariaDB. Use a site without real people: the script below deletes and creates the course
with the short name you give it.

From the root of Moodle (in 5.1 and later from the folder `public`):

```
php mod/quiz/accessrule/warmup/tests/trial/seed.php --password=<choose one> --students=20 --duty=2
```

| Option | Meaning | Standard |
|:--|:--|--:|
| `--students` | People `s001`, `s002` and so on, in two groups | 20 |
| `--duty` | 1 optional, 2 once, 3 before each attempt | 2 |
| `--attempts` | Attempts allowed in the quiz | 3 |
| `--mintime` | Least time per card in seconds | 0 |
| `--layout` | 0 one card at a time, 1 list | 0 |
| `--course` | Short name of the course | `EL1` |

You get the course "Electronics A & B", the staff `teacher` and `assistant` (only in the group "Monday lab"), and the quiz "Circuits: resistors &
power" with nine cards, one of each kind and one more question. Some names are long, written from right to left or look like code: that is
intended.

## Automatic tests

From the root of Moodle, after setting up PHPUnit:

```
vendor/bin/phpunit --testsuite quizaccess_warmup_testsuite
vendor/bin/phpunit --filter test_prepared_attempt --testsuite quizaccess_warmup_testsuite
```

A pass ends with `OK` and names no skipped test.

## Start of an attempt

A quiz "Circuits" with two questions, a warm-up of two cards that is needed once, and the student Mara.

- [ ] TP-20 Mara opens the quiz. The page says that a warm-up comes first and that the time does not run. *Attempt quiz* shows the card with
  the button to the warm-up, and the start is refused with a sentence, not with an error page. (automatic)
- [ ] TP-21 Add a password and a time limit. The start form shows all three, and a wrong password and the open warm-up are named at once.
  After the warm-up, only password and time limit are left. (automatic)
- [ ] TP-22 Let Moodle prepare the attempts before the opening time (*Quiz > Pre-create attempts*), run cron, then open the quiz. Mara still
  has to do the warm-up. (automatic)
- [ ] TP-23 Mara is in the middle of an attempt. Switch the warm-up to *Before each attempt*. Mara goes on without noticing. (automatic)
- [ ] TP-24 *Before each attempt*, three attempts: needed, then can be skipped, and the third time asked again. (automatic)
- [ ] TP-25 *Before each attempt*, but no card is marked for each time. The second attempt starts at once. (automatic)
- [ ] TP-26 Start the quiz in the Moodle app before the warm-up. The app shows a sentence with the address for the browser. Go through the
  warm-up in the browser, then start in the app.
- [ ] TP-27 Switch the warm-up on and add no card. Nobody is held up. (automatic)

## Settings

- [ ] TP-10 A teacher without the right to change the warm-up edits the quiz. The fields are missing, and the stored choice stays. (automatic)
- [ ] TP-11 Delete the quiz. None of the tables of the plugin has a row of it. (automatic)
- [ ] TP-12 Choose the preset *Before the lab* in a quiz. Duty, sentence and side panel change at once and can still be changed. Cancel the form:
  nothing was stored. (automatic)
- [ ] TP-13 As administrator, lock the least time at 15 seconds. Teachers see it and cannot change it. A quiz that is saved by a web service has it too.
  (automatic)
- [ ] TP-14 As administrator, add the preset "Machines & <b>tools</b>". Teachers find it in the quiz with exactly this name. Delete it: quizzes keep
  their settings. (automatic)

## Cards

- [ ] TP-30 Add one card of each kind. The preview beside the form follows while you type, and formulas appear in it.
- [ ] TP-31 Type the title `<b>p<0.05</b> & "x"`. It looks the same in the list, in the preview, on the card and when deleting it. (automatic)
- [ ] TP-32 Paste `<script>alert(1)</script>` and a picture with `onerror` into text and explanation. Nothing runs, neither for you nor for
  students. (automatic)
- [ ] TP-33 Save a question without a right answer, a slip whose number is higher than the number of steps, a film without file and address. Each
  form says what is missing. (automatic)
- [ ] TP-34 Move a card with the handle, with the arrows, and with *Move* and the keyboard. The preview has the same order. (automatic)
- [ ] TP-35 Open the same card in two browsers as two teachers. Save in the first, then in the second: it says that somebody else has saved, and saves
  after a second click.
- [ ] TP-36 Cut the network while you write. The preview says that it waits, the text stays, and the preview comes back with the connection.
- [ ] TP-37 End your session while the form is open, then save and log in. You come back to the same card.
- [ ] TP-38 *Copy from another quiz*: you see quizzes you can edit and those that share their cards with this course or its category, no others.
  A copy has its own pictures: delete the original, and they are still there. (automatic)
- [ ] TP-39 With 29 cards, copy two: nothing is copied, and the message names the limit of 30. (automatic)
- [ ] TP-40 Film from another site: the browser asks that site for nothing before the click (look at the network in the developer tools). (automatic)
- [ ] TP-41 Give a student extra time. The card *Rules of this quiz* shows this student the own time. (automatic)
- [ ] TP-42 Open `edit.php` and `copy.php` with the number of the quiz as a student and as a teacher without editing rights. Both say that you have no
  permission. (automatic)
