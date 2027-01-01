<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * English texts.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['addcard'] = 'Add a card';
$string['addpreset'] = 'Add a preset';
$string['aftertheanswer'] = 'Shown after the answer';
$string['allowskip'] = 'Can be skipped later';
$string['allowskip_help'] = 'Somebody who has gone through the cards before one attempt may leave them out before the next ones.';
$string['answeroffline'] = 'The answer could not be checked, because the server does not reply. You can go on without it, or try again.';
$string['answerother'] = 'Not quite. Have a look:';
$string['answerright'] = 'Right.';
$string['backtocards'] = 'Back to the cards';
$string['backtoquiz'] = 'Back to the quiz';
$string['beforeattempt'] = 'Before attempt';
$string['begun'] = 'Begun';
$string['carddeleted'] = 'The card was deleted.';
$string['cardduplicated'] = 'The card was duplicated.';
$string['cardof'] = 'Card {$a->place} of {$a->total}';
$string['cards'] = 'Cards';
$string['cardsaved'] = 'The card was saved.';
$string['cardscopied'] = 'Cards copied: {$a}';
$string['cardsinattempt'] = 'During the attempt you can read only the cards that are at hand there.';
$string['cardslater'] = 'Save the quiz first. Then you can add the cards here.';
$string['cardsread'] = 'cards read: {$a}';
$string['cardtitle'] = 'Title';
$string['changedmeanwhile'] = 'Somebody else has saved this card on {$a}. If you save again, your version replaces theirs.';
$string['checkanswer'] = 'Check';
$string['choosecards'] = 'Choose the cards to copy';
$string['choosepreset'] = 'Choose to fill in the settings below';
$string['confirmfirst'] = 'Please confirm the sentence above the button first.';
$string['confirmtext'] = 'Sentence to confirm';
$string['confirmtext_help'] = 'Shown on the last card with a box to tick, for example "I have read the safety rules." The attempt starts only when the box is ticked. Leave it empty if nothing has to be confirmed.';
$string['content'] = 'Text';
$string['continueattempt'] = 'Continue the attempt';
$string['continuewarmup'] = 'Go on with the warm-up';
$string['copycards'] = 'Copy from another quiz';
$string['copychosen'] = 'Copy these cards';
$string['copyintro'] = 'You see quizzes whose warm-up you can edit, and those that share their cards with this course. The copies are independent: later changes to the original do not reach them.';
$string['defaultsettings'] = 'Defaults for new quizzes';
$string['defaultsettings_desc'] = 'Teachers can change these in each quiz. A locked setting is fixed for all of them. You can also make <a href="{$a}">presets of your site</a>.';
$string['deletecardconfirm'] = 'Delete the card "{$a}"? Answers to it are deleted too.';
$string['describedone'] = 'Warm-up: done.';
$string['describeneeded'] = 'Warm-up: a few cards to go through before the attempt starts. The time of the quiz does not run yet.';
$string['describenone'] = 'Warm-up: there are no cards yet.';
$string['describeoptional'] = 'Warm-up: a few cards you can go through before the attempt starts.';
$string['dofirst'] = 'Please go through the warm-up first. Then you can start the attempt.';
$string['duty'] = 'Warm-up';
$string['duty_help'] = 'A few cards that students go through before the attempt starts, for example a formula sheet or one question to warm up. The time of the quiz does not run yet.

* **Optional**: offered once, before the first attempt.
* **Needed once**: before the first attempt.
* **Before each attempt**: all cards the first time, later only the cards marked for it.';
$string['dutyeach'] = 'Before each attempt';
$string['dutyoff'] = 'No warm-up';
$string['dutyonce'] = 'Needed once';
$string['dutyoptional'] = 'Optional';
$string['editcards'] = 'Edit the warm-up cards';
$string['eventcardcreated'] = 'Warm-up card added';
$string['eventcarddeleted'] = 'Warm-up card deleted';
$string['eventcardupdated'] = 'Warm-up card changed';
$string['eventexemptioncreated'] = 'Warm-up: somebody was let through';
$string['eventexemptiondeleted'] = 'Warm-up: an exemption was taken back';
$string['eventfinished'] = 'Warm-up finished';
$string['everytime'] = 'Show before each attempt';
$string['everytime_help'] = 'Cards without this mark are shown only the first time. It matters when the warm-up is needed before each attempt.';
$string['everytimeshort'] = 'each time';
$string['example_content'] = 'Task';
$string['example_steps'] = 'Steps of the solution';
$string['example_steps_help'] = 'Leave an empty line between two steps. Students open them one after the other. Formulas can be written as \\( U = R \\cdot I \\).';
$string['exempt'] = 'Let through without the warm-up';
$string['exemptgroup'] = 'Let a group through';
$string['exemptremoved'] = 'Taken back. The warm-up is needed again.';
$string['exemptsaved'] = 'Saved. The quiz can be started without the warm-up.';
$string['false'] = 'False';
$string['fewanswers'] = 'Shown from {$a} answers on';
$string['film_badurl'] = 'This is not a web address. It has to begin with https:// or http://.';
$string['film_content'] = 'Text above the film';
$string['film_file'] = 'Film or sound file';
$string['film_file_help'] = 'One file, and a file with captions (.vtt) if you have one. An uploaded file plays without another site.';
$string['film_gone'] = 'The film is not available. You can go on without it.';
$string['film_load'] = 'Load the film';
$string['film_missing'] = 'Add a file or an address.';
$string['film_open'] = 'Open it on {$a}';
$string['film_outside'] = 'The film is on {$a}. That site learns your network address when you load it.';
$string['film_url'] = 'Or an address';
$string['film_url_help'] = 'Address of a film on another site. It is loaded only after a click. If the site cannot be reached, students can go on without the film.';
$string['finished'] = 'Finished';
$string['finishonly'] = 'Done';
$string['flash_back'] = 'Back';
$string['flash_back_help'] = 'What is read after the card was turned over. Formulas can be written as \\( U = R \\cdot I \\).';
$string['flash_content'] = 'Front';
$string['formula_content'] = 'Text or picture below';
$string['formula_missing'] = 'Add at least one formula, a text or a picture.';
$string['formula_rows'] = 'Formulas';
$string['formula_rows_help'] = 'One per line: name | formula | note. The note can be left out. Example:

Ohm\'s law | \\( U = R \\cdot I \\) | only for ohmic conductors';
$string['hiddentypes'] = 'Card types that are not offered';
$string['hiddentypes_desc'] = 'Teachers cannot add these. Cards that exist already stay.';
$string['inpanel'] = 'At hand during the attempt';
$string['inpanel_help'] = 'Students can open this card in a side panel while they answer the questions. Choose it only for what they are allowed to use.';
$string['inpanelshort'] = 'side panel';
$string['laptop'] = 'Laptop';
$string['lastcard'] = 'Last card';
$string['layout'] = 'Look';
$string['layout_help'] = 'One card at a time, or all cards below each other. Students can switch for themselves.';
$string['layoutdeck'] = 'One card at a time';
$string['layoutdeckshort'] = 'One card at a time';
$string['layoutlist'] = 'List';
$string['layoutlistshort'] = 'Show as a list';
$string['leaddone'] = 'You have been through these cards. You can read them again.';
$string['leadneeded'] = 'The time of the quiz does not run yet. There are no marks here.';
$string['leadpreview'] = 'Preview: you see what students see. Nothing is stored.';
$string['leadrunning'] = 'Your attempt is running. Reading here does not stop its time.';
$string['letthrough'] = 'Let through';
$string['loggedout'] = 'You have been logged out. Log in again to go on.';
$string['manycards'] = '{$a} cards';
$string['mintime'] = 'Least time per card';
$string['mintime_help'] = 'How long a card is shown before the next one can be opened. The server checks it. Use it sparingly: people read at different speeds, and waiting teaches nothing.';
$string['mintimeoff'] = 'No least time';
$string['mixed'] = 'Mixed order';
$string['mixed_help'] = 'Each student gets the cards in an own order. It stays the same after a reload.';
$string['newcards'] = 'Your teacher has just added something. Please have a look at it.';
$string['nextstep'] = 'Next step';
$string['noanswer'] = 'Please choose an answer or type a number.';
$string['nocards'] = 'There are no cards yet. Students notice nothing until you add one.';
$string['nocardsnow'] = 'There is no warm-up in this quiz at the moment.';
$string['nogroups'] = 'There is no group you can choose in this quiz.';
$string['nosource'] = 'The cards of this quiz cannot be copied here.';
$string['nosources'] = 'There is no quiz to copy from yet. Quizzes appear here when they have cards and you can edit them, or when they share them.';
$string['noteeverytime'] = 'From the second attempt on, nothing is shown: no card is marked "Show before each attempt".';
$string['noteoff'] = 'The warm-up is switched off. Students see these cards after you have switched it on in the settings of the quiz.';
$string['notyourstudent'] = 'This person or group is not among those you can see in this quiz.';
$string['onecard'] = '1 card';
$string['openinbrowser'] = 'This quiz begins with a short warm-up that the app cannot show. Go through it in the browser, then come back and start here: {$a}';
$string['openwarmup'] = 'Open the warm-up';
$string['panel'] = 'Side panel during the attempt';
$string['panel_help'] = 'Cards marked "At hand during the attempt" can be opened while answering the questions.';
$string['paneltitle'] = 'Cards at hand';
$string['phone'] = 'Phone';
$string['pluginname'] = 'Quiz warm-up';
$string['preset'] = 'Preset';
$string['preset_exam'] = 'Exam start';
$string['preset_exam_hint'] = 'needed once, for rules and a formula sheet';
$string['preset_help'] = 'Fills in the settings below. You can change each of them afterwards. Nothing else happens.';
$string['preset_lab'] = 'Before the lab';
$string['preset_lab_confirm'] = 'I have read the safety rules and will follow them.';
$string['preset_lab_hint'] = 'needed each time, with a sentence to confirm';
$string['preset_refresh'] = 'Refresh';
$string['preset_refresh_hint'] = 'needed the first time, can be skipped later';
$string['presetadded'] = 'The preset was added.';
$string['presetdeleted'] = 'The preset was deleted. Quizzes that were set up with it keep their settings.';
$string['presetname'] = 'Name';
$string['presets'] = 'Warm-up presets';
$string['presetsintro'] = 'Presets fill in the warm-up settings of a quiz with one choice. Three come with the plugin: Refresh, Before the lab, Exam start. Here you can add your own.';
$string['preview'] = 'Preview';
$string['previewoffline'] = 'The preview waits for the connection. Your text is still in the form.';
$string['previewwidth'] = 'Width of the preview';
$string['privacy:metadata:answer'] = 'The first answer of somebody to a question on a card. It is not marked.';
$string['privacy:metadata:attempt'] = 'Number of the attempt that follows the warm-up.';
$string['privacy:metadata:card'] = 'Cards, with the person who changed them last.';
$string['privacy:metadata:cardid'] = 'The card.';
$string['privacy:metadata:config'] = 'Texts in the own fields of the card, such as steps and explanations.';
$string['privacy:metadata:content'] = 'Text of the card.';
$string['privacy:metadata:correct'] = 'Whether it was right.';
$string['privacy:metadata:exempt'] = 'Who may start without the warm-up, and why.';
$string['privacy:metadata:groupid'] = 'The group, if a whole group was let through.';
$string['privacy:metadata:pass'] = 'How far somebody has come in the warm-up before an attempt.';
$string['privacy:metadata:preference'] = 'Whether the person wants the cards one at a time or as a list.';
$string['privacy:metadata:quizid'] = 'The quiz.';
$string['privacy:metadata:reason'] = 'The reason that was given.';
$string['privacy:metadata:response'] = 'The first answer.';
$string['privacy:metadata:seen'] = 'Cards the person has gone through.';
$string['privacy:metadata:settings'] = 'Settings of the warm-up in a quiz, with the person who changed them last.';
$string['privacy:metadata:skipped'] = 'Whether it was left out.';
$string['privacy:metadata:timecreated'] = 'When this was made.';
$string['privacy:metadata:timefinished'] = 'When it was finished.';
$string['privacy:metadata:timemodified'] = 'When this was changed last.';
$string['privacy:metadata:timestarted'] = 'When the warm-up was opened.';
$string['privacy:metadata:title'] = 'Title of the card.';
$string['privacy:metadata:tries'] = 'Number of answers to this card.';
$string['privacy:metadata:userid'] = 'The person.';
$string['privacy:metadata:usermodified'] = 'The person who did it.';
$string['publicnote'] = 'Everybody who may attempt the quiz can read all cards beforehand, also in the source of the page. Put nothing on them that belongs to the questions.';
$string['question_absolute'] = '(absolute)';
$string['question_choice'] = 'One of several answers';
$string['question_content'] = 'Question';
$string['question_isright'] = 'Answer {$a} is the right one';
$string['question_kind'] = 'Kind of answer';
$string['question_noright'] = 'Mark the right answer. It must not be empty.';
$string['question_notnumber'] = 'Enter a number.';
$string['question_number'] = 'A number';
$string['question_option'] = 'Answer {$a}';
$string['question_options'] = 'Answers';
$string['question_options_help'] = 'Mark the right one. Empty fields are left out.';
$string['question_tolerance'] = 'Tolerance';
$string['question_toleranceunit'] = 'Kind of tolerance';
$string['question_truefalse'] = 'True or false';
$string['question_truth'] = 'The right answer is';
$string['question_twooptions'] = 'Enter at least two answers.';
$string['question_unit'] = 'Unit';
$string['question_value'] = 'Right number';
$string['question_why'] = 'Explanation';
$string['question_why_help'] = 'Shown after the answer, also after a right one. A wrong answer never holds anybody up.';
$string['quizsettings'] = 'Settings of the quiz';
$string['readcards'] = 'Read the cards';
$string['ready'] = 'Ready';
$string['readytime'] = 'From the start of the attempt you have {$a}.';
$string['reason'] = 'Reason';
$string['reason_help'] = 'Only people who may let somebody through read it here, and the person in an export of their own data. It does not appear in the log.';
$string['reloadpage'] = 'Load the page again';
$string['reportnogroup'] = 'You are in no group of this quiz. Separate groups are set here, so there is nobody to show.';
$string['reportoff'] = 'The warm-up is switched off in the settings of this quiz. You see what was done before.';
$string['rightanswer'] = 'Right answer:';
$string['rules_allowed'] = 'Allowed';
$string['rules_allowed_help'] = 'One thing per line, for example: A calculator without network';
$string['rules_attempts'] = 'Number of attempts';
$string['rules_close'] = 'Closing time';
$string['rules_closes'] = 'The quiz closes on {$a}.';
$string['rules_content'] = 'More text';
$string['rules_forbidden'] = 'Not allowed';
$string['rules_forbidden_help'] = 'One thing per line, for example: Phones';
$string['rules_free'] = 'You can go back to earlier questions.';
$string['rules_manyattempts'] = 'You have {$a} attempts.';
$string['rules_missing'] = 'Choose at least one rule or write something.';
$string['rules_navigation'] = 'Going back to earlier questions';
$string['rules_notimelimit'] = 'There is no time limit.';
$string['rules_oneattempt'] = 'You have one attempt.';
$string['rules_sequential'] = 'You cannot go back to earlier questions.';
$string['rules_show'] = 'Out of the quiz settings';
$string['rules_show_help'] = 'These sentences follow the settings of the quiz. A student with extra time reads the own time.';
$string['rules_time'] = 'Time limit';
$string['rules_timelimit'] = 'You have {$a}.';
$string['rules_unlimited'] = 'You can try as often as you like.';
$string['savecard'] = 'Save the card';
$string['sharing'] = 'Share the cards';
$string['sharing_help'] = 'Who else can copy these cards into another quiz. People who can edit this warm-up can always do it.';
$string['sharingcategory'] = 'With the course category';
$string['sharingcourse'] = 'With this course';
$string['sharingnone'] = 'With nobody';
$string['showall'] = 'Show all cards';
$string['showneeded'] = 'Back to the cards for this attempt';
$string['skipthistime'] = 'Skip the warm-up this time';
$string['slip_ask'] = 'One step is wrong. Which one?';
$string['slip_here'] = 'Here is the slip';
$string['slip_nostep'] = 'There are only {$a} steps.';
$string['slip_right'] = 'Step {$a}';
$string['slip_steps'] = 'Steps, one of them wrong';
$string['slip_steps_help'] = 'Leave an empty line between two steps. Exactly one of them should have a mistake that people really make.';
$string['slip_twosteps'] = 'Write at least two steps, with an empty line between them.';
$string['slip_why'] = 'Why it is wrong';
$string['slip_why_help'] = 'Shown after the answer, whichever step was chosen.';
$string['slip_wrong'] = 'Number of the wrong step';
$string['startattempt'] = 'Start the attempt';
$string['startneeded'] = 'A few cards come before the questions. The time of the quiz does not run yet.';
$string['startoffline'] = 'The server does not reply, so the attempt has not started yet. Nothing is lost and no time is running. Try again in a moment.';
$string['startoptional'] = 'If you like, go through a few cards first. The time of the quiz does not run yet.';
$string['state'] = 'State';
$string['stateexempt'] = 'Let through';
$string['statemiddle'] = 'In the middle';
$string['statenone'] = 'Not begun';
$string['stateready'] = 'Ready';
$string['stateskipped'] = 'Left out';
$string['takeback'] = 'Take back';
$string['toolong'] = 'This text is too long. At most {$a} characters are possible.';
$string['toomanycards'] = 'A quiz can have at most {$a} warm-up cards.';
$string['toomanypresets'] = 'A site can have at most {$a} own presets.';
$string['true'] = 'True';
$string['turnover'] = 'Turn over';
$string['type_example'] = 'Worked example';
$string['type_example_hint'] = 'A task and its solution, step by step.';
$string['type_film'] = 'Film or sound';
$string['type_film_hint'] = 'From a file or an address.';
$string['type_flash'] = 'Flashcard';
$string['type_flash_hint'] = 'A question in front, the answer on the back.';
$string['type_formula'] = 'Formula sheet';
$string['type_formula_hint'] = 'Can stay at hand during the attempt.';
$string['type_question'] = 'Question';
$string['type_question_hint'] = 'Choice, number, or true and false. No mark.';
$string['type_rules'] = 'Rules of this quiz';
$string['type_rules_hint'] = 'Time, attempts and navigation, out of the settings.';
$string['type_slip'] = 'Find the slip';
$string['type_slip_hint'] = 'A solution with one wrong step.';
$string['type_text'] = 'Text';
$string['type_text_hint'] = 'With pictures, tables and formulas.';
$string['unknowntype'] = 'Unknown type of card. The plugin that added it may be missing.';
$string['waitfirst'] = 'You can go on in {$a} seconds.';
$string['warmup'] = 'Warm-up';
$string['warmup:exempt'] = 'Let somebody start without the warm-up';
$string['warmup:manage'] = 'Change the warm-up and its cards';
$string['warmup:viewreport'] = 'See who has done the warm-up';
$string['wentwrong'] = 'Went wrong at the first try';
$string['whoisready'] = 'Who is ready';
$string['wrongof'] = '{$a->wrong}% of {$a->people}';
$string['youranswer'] = 'Your answer';
