# Quiz warm-up

> [!NOTE]
> The idea: a minute with the right formula in front of you is a friendlier start than a running clock.
> There is no confirmed science behind this plugin, and it does not promise better results. It is made for fun.

**A few cards to go through before a Moodle quiz begins. The clock starts after the last one.**

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/overview-dark.svg"><img src="docs/images/overview-light.svg" width="100%" alt="Without the plugin, a student opens the quiz and reads question 1 while the clock is already running. With it, the student first goes through a few cards, here with the formulas U = R times I and P = U times I, while the clock waits. Then question 1 begins."></picture>

A teacher puts together a short deck for one quiz: a formula sheet, a worked example, a question, the rules of the exam. Students see it when they start the quiz, on a laptop or a phone. Nothing on the cards is marked.

## What happens when somebody gets a card wrong?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-wrong-dark.svg"><img src="docs/images/scene-wrong-light.svg" width="100%" alt="Three steps. A card asks for the current of a lamp with 60 watts at 230 volts, and the student types 3.8. The card shows the explanation: I = P / U = 0.26 A. The student goes on with the next card. There is no mark and the clock has not started."></picture>

**Student:** reads why, and goes on. **Teacher:** sees later which questions went wrong, as soon as five people have answered.

## ... wants to skip straight to the quiz?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-straight-dark.svg"><img src="docs/images/scene-straight-light.svg" width="100%" alt="Three steps. A student presses Attempt quiz at once. The quiz does not start and shows a button to the warm-up. After the last card, the attempt starts and the clock runs."></picture>

This is the strict setting. The teacher can also make the warm-up optional, or let people leave it out from the second attempt on.

## ... loses the network in the middle?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-network-dark.svg"><img src="docs/images/scene-network-light.svg" width="100%" alt="Three steps. The connection to Moodle is cut while a student reads, and the cards can still be turned. At the start the page says that the server does not reply and that no time is running. When the connection is back, the attempt starts."></picture>

**Student:** leaves the page open. What they have read is not lost, also when they go on with another device.

## ... comes in late to an exam?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-late-dark.svg"><img src="docs/images/scene-late-light.svg" width="100%" alt="Three steps. In the list of the teacher, Mara and Lin are ready and Jonas has not begun. The teacher lets Jonas through with the reason that the bus was late. Jonas starts the quiz at once."></picture>

**Teacher:** opens *Who is ready* and lets one person or a whole group through. The names here are examples.

## ... needs the formula again during the quiz?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-panel-dark.svg"><img src="docs/images/scene-panel-light.svg" width="100%" alt="Three steps. The teacher ticks At hand during the attempt on the card with the formulas. During the quiz, the student opens this card at the side of question 2. The other cards cannot be opened while the attempt runs."></picture>

**Teacher:** ticks *At hand during the attempt* on the cards that are allowed. This also works in the secure window of Moodle.

## What it cannot do

- **Keep a secret.** Everybody who may attempt the quiz can read all cards beforehand. Put nothing on them that belongs to the questions.
- **Prove that somebody has read a card.** A least time per card can be set, but nobody can measure attention.
- **Run in the Moodle app.** The app shows the address of the warm-up. People go through it in the browser and then start in the app.
- **Start a quiz without a network.** Reading goes on, the start waits for the server.
- **Not yet tried:** a real class, and a screen reader used by somebody who depends on it. Three hundred simulated students have gone through it at once without a fault ([figures](docs/TEST_PLAN.md#figures)).

## Set it up

You need Moodle 5.0 to 5.3 and PHP 8.2 or later. Nothing else.

1. Copy the folder to `mod/quiz/accessrule/warmup`, from Moodle 5.1 on to `public/mod/quiz/accessrule/warmup`, and run the upgrade.
2. Open the settings of a quiz and find *Warm-up*. Choose a preset, for example *Exam start*, and save.
3. Press *Edit the warm-up cards* and add the first card. The preview beside the form shows what students will see.
4. Look at the whole deck once with *Preview*. Nothing is stored.

As long as there is no card, students notice nothing.

## Read more

| You want to | Page |
|:--|:--|
| Write good cards and prepare an exam | [Guide for teachers](docs/teachers.md) |
| Set defaults for a site, look up a permission or what is stored | [Guide for administrators](docs/administrators.md) |
| Add a kind of card from another plugin | [Own kinds of cards](docs/card-types.md) |
| Test it yourself | [Test plan](docs/TEST_PLAN.md) |

Found a fault, or used it with a real class? Please [tell me how it went](https://github.com/nexterday/moodle-quizaccess_warmup/issues).

## Colophon

| Version | Checks | Moodle | Licence |
|:--|:--|:--|:--|
| [1.0.0, beta](CHANGELOG.md) | [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/moodle-quizaccess_warmup/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-quizaccess_warmup/actions/workflows/ci.yml) | 5.0 to 5.3 | [GNU GPL v3 or later](LICENSE) |

Copyright 2027 [Nexterday](https://github.com/nexterday). Use at your own risk.
