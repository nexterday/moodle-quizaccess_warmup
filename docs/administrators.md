# Guide for administrators

## Requirements and installation

Moodle 5.0 to 5.3, PHP 8.2 to 8.4, PostgreSQL or MariaDB. No other plugin, no service outside of Moodle, no scheduled task.

Copy the folder to `mod/quiz/accessrule/warmup`, from Moodle 5.1 on to `public/mod/quiz/accessrule/warmup`. Open *Site administration*, or run `php admin/cli/upgrade.php`.

After the installation nothing changes in existing quizzes: the warm-up is off until a teacher switches it on.

## Settings of the site

*Site administration > Plugins > Activity modules > Quiz > Quiz warm-up*

| Setting | Meaning |
|:--|:--|
| Defaults for new quizzes | What a teacher finds in a new quiz. A locked one is fixed for all quizzes that are saved or restored from then on |
| Card types that are not offered | Teachers cannot add these. Cards that exist stay |
| Presets of your site | Up to 20 own presets beside the three of the plugin |

## Permissions

| Capability | Allows | Given to |
|:--|:--|:--|
| `quizaccess/warmup:manage` | Change the warm-up and its cards | Editing teacher, manager |
| `quizaccess/warmup:viewreport` | See who has done the warm-up | Teacher, editing teacher, manager |
| `quizaccess/warmup:exempt` | Let somebody start without the warm-up | Teacher, editing teacher, manager |

Roles of your site that may already manage a quiz or see its reports get the first two at the installation. Students need `mod/quiz:attempt`, as for the quiz itself. With separate groups, staff without *Access all groups* see and change only people of their own groups.

## What is stored about people

| Data | Why | Deleted |
|:--|:--|:--|
| Progress: cards gone through, start, end, skipped | To continue on another device and to open the quiz | With the quiz, a course reset with attempts, or a privacy request |
| First answer to each question on a card, number of tries | For the figures of the teacher | The same |
| Exemptions, with reason and who gave them | To let people through | With the quiz or group, a course reset with overrides, or a privacy request |
| Who last changed cards and settings | To trace changes | The name is removed on a privacy request, the card stays |
| The chosen look, one card or list | Comfort | With the account |

Nothing is sent to other servers. If a teacher enters the address of a film on another site, the page names that site and loads the film only after a click. To rule this out, hide the kind *Film or sound*.

The log of Moodle records when somebody finishes or leaves out a warm-up, when cards change, and when somebody is let through. The reason is not in the log.

## Reports over the whole site

The report builder has a source *Quiz warm-up* for own reports, for example how many people left the warm-up out in each course.

## Load

The cards come with one page. After that, a browser sends a small request for each card and one for each answer. While the server does not reply, the browser keeps the progress and sends it later.

## Removing the plugin

Uninstalling deletes settings, cards, progress and exemptions of all quizzes. Attempts and marks are not touched. To keep the cards, back up the courses first.
