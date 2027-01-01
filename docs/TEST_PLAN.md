# Test plan

For people who want to try the plugin by hand, take over testing or trace a fault. The boxes stay empty here: tick them in your own copy.

| Tester | Date | Plugin | Moodle, PHP, database | Browsers and devices |
|:--|:--|:--|:--|:--|
| | | | | |

## Test site

Moodle 5.0 to 5.3, PHP 8.2 to 8.4, PostgreSQL or MariaDB. Use a site without real people.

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
