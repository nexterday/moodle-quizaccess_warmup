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
| `--secure` | 1 opens the quiz in a window with JavaScript security | 0 |
| `--course` | Short name of the course | `EL1` |

You get the course "Electronics A & B", the staff `teacher` and `assistant` (only in the group "Monday lab"), and the quiz "Circuits: resistors &
power" with nine cards, one of each kind and one more question. Some names are long, written from right to left or look like code: that is
intended.

## Smoke test

About 15 minutes, with the course of the script and a browser window for each role.

- [ ] Teacher: open the settings of the quiz. *Warm-up* stands at *Needed once*.
- [ ] Teacher: *Edit the warm-up cards* shows nine cards. Change the title of one and save. The preview has the new title.
- [ ] Teacher: *Preview*, go to the last card. Nothing of it appears under *Who is ready*.
- [ ] Mara (`s001`): *Attempt quiz*. The warm-up comes first, the start is refused.
- [ ] Mara: answer *Warm up* wrong. The explanation appears, *Next* works.
- [ ] Mara: reload the page at card 5. It opens at card 5.
- [ ] Mara: last card, tick the sentence, start. Question 1 is there and the clock runs from 45 minutes.
- [ ] Mara: open *Cards at hand*. Only three cards are in it.
- [ ] Teacher: *Who is ready* shows one person as *Ready*.
- [ ] Teacher: let Jonas (`s004`) through with a reason. Jonas starts at once.
- [ ] Assistant: sees only the group "Monday lab".
- [ ] Mara: open the address of *Who is ready*. Moodle refuses.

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
- [ ] TP-43 Type in a card and press *Save the card* at once, ten times. Each time the next page says "The card was saved". (automatic)

## The deck

- [ ] TP-50 As `s001`, open the quiz, follow *Read the cards* and go through all nine cards with *Next*. On the last one tick the sentence and press
  *Start the attempt*. The quiz begins, or asks for its own confirmation first if it has a time limit. (automatic)
- [ ] TP-51 The same with the arrow keys, and on a phone by swiping. In a field for an answer the arrow keys move the cursor, not the card.
- [ ] TP-52 Stop at card 4, close the browser, and open the quiz on a phone. You are at card 4. (automatic)
- [ ] TP-53 Open the deck in two windows and go on in both. No card that was seen in one of them is lost, and finishing in both makes one entry in
  the log. (automatic)
- [ ] TP-54 Answer a question wrongly, then rightly. Both times you read why, nothing blocks, and only the first answer is stored. (automatic)
- [ ] TP-55 Look at the source of the page before answering. The right answer and the explanation are not in it. (automatic)
- [ ] TP-56 Set 20 seconds per card. *Next* counts down. Change the clock of the computer or send the end of the warm-up by hand: the server refuses
  until the time of all cards is over. (automatic)
- [ ] TP-57 While a student is at the last card, add a card as teacher. The student is led to the new one before the start. Delete a card instead:
  the student goes on without noticing. (automatic)
- [ ] TP-58 Switch the warm-up off, or delete its last card, while a student is in it. The last button leads to the quiz. (automatic)
- [ ] TP-59 Turn the network off at card 3 and go on. All cards can be read, a question says that it could not be checked, and the start says that no
  time is running. Turn the network on: the start works.
- [ ] TP-60 The same with a server that accepts and never answers, and one that answers 503. After 12 seconds at the latest there is a sentence.
- [ ] TP-61 Log out in a second window and go on in the first. You read that you are logged out, and are not thrown out of the page.
- [ ] TP-62 Turn scripts off. All cards are a list, questions can be checked, and the start needs one more click. (automatic)
- [ ] TP-63 Let the quiz open tomorrow. The cards can be read today, and the last one says when the quiz opens instead of a start. (automatic)
- [ ] TP-64 Set *Full screen pop-up with some JavaScript security*. The last card leads to the page of the quiz, where the window opens. (automatic)
- [ ] TP-65 After the first attempt with *Before each attempt*, only the cards marked *Show before each attempt* come. *Show all cards* opens the rest.
  (automatic)
- [ ] TP-66 Choose *Show as a list*. The choice holds in the next quiz and on other devices.
- [ ] TP-67 As `teacher`, open the deck. It says that nothing is stored, and that is so. (automatic)
- [ ] TP-68 Ask the system for less motion. Cards and flashcards change without sliding or turning.

## During the attempt

- [ ] TP-70 Start the attempt as `s001` and press *Cards at hand*. The formula sheet and the two other released cards open at the side; the others
  are not there. Type an answer with the panel open. (automatic)
- [ ] TP-71 Open a card, go to the next question: the panel and the card are still open. On a phone the panel starts closed on each page.
- [ ] TP-72 Close the panel with Escape. The focus is on the button again. (by keyboard only)
- [ ] TP-73 Scroll a long question. The button stays below the time and covers neither the time nor the navigation.
- [ ] TP-74 The same with *Full screen pop-up with some JavaScript security* (`--secure=1`) and in Safe Exam Browser.
- [ ] TP-75 Turn scripts off. The released cards stand below the questions.
- [ ] TP-76 While the attempt runs, open `deck.php` of this quiz in a second tab, also with `&all=1`. Only the released cards can be read.
  (automatic)
- [ ] TP-77 Finish the attempt and open the review. There is no panel. (automatic)
- [ ] TP-78 Release a card, or take the release back, while somebody is in the attempt. It holds from the next page on.

## Who is ready

- [ ] TP-80 As `teacher`, follow *Who is ready* on the page of the quiz. The figures add up to the number of students, and the table agrees with
  them. Filter by *Not begun* and download the list: it has the same people. (figures and states automatic)
- [ ] TP-81 Set the quiz to separate groups. `assistant` sees only the people of *Monday lab*: in the figures, the questions, the table, the download
  and the list of those let through. Change `groupid` in the request of the table to another group: it is empty. (automatic)
- [ ] TP-82 Separate groups, and a teacher in no group: a sentence says why there is nobody. (automatic)
- [ ] TP-83 Let a student through with the reason *Bus & train were late*. The student starts without the cards. Take it back: the next
  attempt needs them again, a running one goes on. (first part automatic)
- [ ] TP-84 Let a group through. Put somebody into the group afterwards: that person is let through as well.
- [ ] TP-85 Five students answer a question, one of them wrongly: 20% is shown. With four answers there is no figure. (automatic)
- [ ] TP-86 As `s001`, open `report.php` and `exempt.php` of the quiz directly: no permission. (automatic)
- [ ] TP-87 Remove the right *Let somebody start without the warm-up* from `assistant`. Buttons and reasons are gone, the table stays. (automatic)
- [ ] TP-88 Restrict the quiz to one group. The others are not counted as missing. (automatic)
- [ ] TP-89 Site administration > Reports > Custom reports: make a report with the source *Quiz warm-up*. (automatic)

## Copies, backups and personal data

Use the course of the seed script after a few students have finished the warm-up.

- [ ] TP-90 Duplicate the quiz in the course. The copy has all nine cards with pictures, the same settings, and nobody has begun. (automatic)
- [ ] TP-91 Back up the course with users and restore it as a new one. Mara is *Ready* there too, somebody who stopped at card 4 goes on at
  card 4 of the copy, and a link in a card to the quiz leads to the new quiz. (automatic)
- [ ] TP-92 Back up without users. Cards, settings and exemptions of groups come back, no names and no reasons. (automatic)
- [ ] TP-93 Back up with *Anonymise information*. The file holds no reason of an exemption. (automatic)
- [ ] TP-94 Lock *Least time per card* at 0 for the site, then restore a quiz that had 20 seconds. The restored quiz has 0. (automatic)
- [ ] TP-95 Restore the backup on another site that lacks a plugin with an own kind of card. The editor says *Unknown type of card*, students
  see the other cards and can start.
- [ ] TP-96 *Reset course* with *Delete all quiz attempts*. The next student has to do the warm-up again. Without this tick, everything stays.
  (automatic)
- [ ] TP-97 *Before each attempt*: delete the only attempt of a student. The warm-up is needed again. With *Needed once* it is not. (automatic)
- [ ] TP-98 Let the group "Monday lab" through, then delete the group. The exemption is gone. (automatic)
- [ ] TP-99 Export the data of a student (*Privacy and policies > Data requests*). The file holds their progress, answers and the reason of their
  exemption, and nobody else. (automatic)
- [ ] TP-100 Delete the data of a teacher. The cards stay, the name is gone. (automatic)

## More cases from the trial

- [ ] TP-101 Switch Moodle to a language written from right to left. Text runs from the right, formulas still read *U = R · I*.
- [ ] TP-102 Take each preset once from the first attempt to the second. *Refresh*: needed, then can be skipped. *Before the lab*: asks for the
  sentence each time. *Exam start*: needed once. (automatic)
- [ ] TP-104 Before the attempt, copy the address of a picture on a card that is not *At hand during the attempt*. Open it during the attempt: not
  found. The picture of a card at hand opens. (automatic)
- [ ] TP-105 Switch the warm-up off and keep the cards. A student gets no card, no picture and no answer, also not through a web service. (automatic)
- [ ] TP-106 Open the course for guests and suspend the enrolment of a teacher. The teacher is refused on the editor, on *Who is ready* and when
  copying cards. (automatic)
- [ ] TP-107 *Before each attempt*: finish two attempts and the warm-up for the third, then delete the second attempt. The warm-up is needed again.
  (automatic)
- [ ] TP-103 Remove the plugin. Its tables, files, settings and the chosen look of each person are gone, and the quiz starts as before.

## A room at the same time

Ten students are enough to find faults. With the data of the script:

```
php mod/quiz/accessrule/warmup/tests/trial/seed.php --password=<choose one> --students=10
php mod/quiz/accessrule/warmup/tests/trial/room.php --password=<the same> --cmid=<as printed> --students=10
```

The second script logs in all students, opens the quiz and the cards, saves the place after each card, answers both questions, finishes and starts
the attempt. It prints the times of each step and every request that failed.

**Passed if** no request fails and 95 of 100 requests need less than five seconds. Afterwards, *Who is ready* shows all ten as *Ready*. Then back up
the course with users and restore it: the copy has the same numbers. For a measurement with more people, raise `--students` in both and add `--parallel=50`.

While the room is busy, also cause these faults in a browser with the tools for developers:

| Fault | What has to happen |
|:--|:--|
| The server refuses connections | Cards still turn. The start says that the server does not reply, and works when it is back |
| The server hangs | The same after 12 seconds |
| The server answers 503 | The same at once |
| The session has ended | A sentence and a button to load the page again |

## Figures

Version 1.0.0, 2 January 2027. 300 simulated students, 50 at the same time, Moodle 5.3, PHP 8.3, PostgreSQL 17, one laptop with ten cores that was also
running other work.

| Step | Half of them below | 95 of 100 below | Failed |
|:--|--:|--:|--:|
| Page of the quiz | 1.5 s | 2.8 s | 0 |
| All cards | 1.2 s | 2.7 s | 0 |
| Place saved, for each of nine cards | 0.8 to 1.1 s | 1.4 to 2.1 s | 0 |
| Answer checked | 0.8 to 0.9 s | 1.6 to 1.7 s | 0 |
| Warm-up finished | 0.7 s | 1.4 s | 0 |
| Attempt started | 2.2 s | 3.1 s | 0 |

The table under *Who is ready* needs the same 17 database reads for 30 and for 300 people. Backup of the course with all 300 people: 4 seconds, restore:
5 seconds, with 300 warm-ups and 600 answers in both.

## Tracing a fault

- **Somebody cannot start:** *Who is ready* names the state. Then look at the duty in the settings of the quiz and at the row of the person in
  `quizaccess_warmup_pass`. `attempt` is the number of the attempt that comes next, and `timefinished` has to be above 0.
- **A card is missing for students but stands in the editor:** its kind is unknown or its data is broken. With debugging for developers, the page of the
  cards names the number of the card and the reason.
- **Buttons do nothing:** open the console of the browser. Without JavaScript the cards appear as a list with a form, and everything still works.
- **Wrong look after an update:** purge the caches.

A report of a fault needs the versions of Moodle and the plugin, the duty of the quiz, the role, and the steps. Leave out real names.
