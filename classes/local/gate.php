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
 * Decides whether somebody still has to do the warm-up.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\local;

use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use moodle_url;
use stdClass;

/**
 * The state of one person in one quiz.
 *
 * A pass belongs to the number of the attempt it prepares. The number comes from the attempts table, where an attempt that
 * Moodle has prepared before the opening time already has its number but has not begun.
 *
 * The gate never blocks a running attempt, somebody who previews the quiz, somebody who was let through, or anybody while
 * the quiz has no cards.
 */
class gate {
    /** @var stdClass checked settings of the quiz. */
    private stdClass $settings;
    /** @var stdClass|null newest attempt that is no preview. */
    private ?stdClass $last;
    /** @var int number of the attempt that the warm-up belongs to. */
    private int $attempt;
    /** @var stdClass[] passes of the person by attempt number. */
    private array $passes;
    /** @var bool whether the person was let through by staff. */
    private bool $exempt = false;
    /** @var int cards to go through before this attempt. */
    private int $cards = 0;

    /**
     * Collects what the decisions need.
     *
     * @param quiz_settings $quizobj loaded for the person, so that overrides count
     * @param int $userid
     * @param bool $preview whether the person only previews the quiz
     */
    private function __construct(
        /** @var quiz_settings the quiz. */
        private readonly quiz_settings $quizobj,
        /** @var int the person. */
        private readonly int $userid,
        /** @var bool whether the person only previews the quiz. */
        private readonly bool $preview,
    ) {
        global $DB;
        $quizid = (int)$quizobj->get_quizid();
        $this->settings = settings::of_quiz($quizobj->get_quiz());
        $attempts = $DB->get_records(
            'quiz_attempts',
            ['quiz' => $quizid, 'userid' => $userid, 'preview' => 0],
            'attempt DESC',
            'id, attempt, state',
            0,
            1
        );
        $this->last = reset($attempts) ?: null;
        $this->attempt = match (true) {
            !$this->last => 1,
            $this->last->state === quiz_attempt::NOT_STARTED, $this->is_running() => (int)$this->last->attempt,
            default => (int)$this->last->attempt + 1,
        };
        $this->passes = $DB->get_records(
            'quizaccess_warmup_pass',
            ['quizid' => $quizid, 'userid' => $userid],
            'attempt',
            'attempt, id, timestarted, timefinished, skipped'
        );
        $counts = deck::counts($quizid);
        $this->cards = $this->is_later() ? $counts->everytime : $counts->total;
        if (!$preview && $this->cards) {
            $this->exempt = exemptions::covers($quizid, $userid);
        }
    }

    /**
     * The gate for one person.
     *
     * @param quiz_settings $quizobj
     * @param int $userid
     * @return self
     */
    public static function for_user(quiz_settings $quizobj, int $userid): self {
        global $USER;
        // The quiz knows only whether the current user previews it. Nobody else is asked about in the start of an attempt.
        return new self($quizobj, $userid, $userid === (int)$USER->id && $quizobj->is_preview_user());
    }

    /**
     * Address of the page with the cards.
     *
     * @param int $cmid
     * @return moodle_url
     */
    public static function deck_url(int $cmid): moodle_url {
        return new moodle_url('/mod/quiz/accessrule/warmup/deck.php', ['cmid' => $cmid]);
    }

    /**
     * Whether an attempt is going on.
     *
     * @return bool
     */
    public function is_running(): bool {
        return $this->last && in_array($this->last->state, [quiz_attempt::IN_PROGRESS, quiz_attempt::OVERDUE], true);
    }

    /**
     * Number of the attempt that the warm-up prepares.
     *
     * @return int
     */
    public function attempt_number(): int {
        return $this->attempt;
    }

    /**
     * Whether the person has gone through the whole deck before an earlier attempt.
     *
     * @return bool
     */
    public function is_later(): bool {
        foreach ($this->passes as $number => $pass) {
            if ($number < $this->attempt && $pass->timefinished && !$pass->skipped) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether everything is done for the coming attempt.
     *
     * @return bool
     */
    public function is_done(): bool {
        if (!empty($this->passes[$this->attempt]->timefinished)) {
            return true;
        }
        // Where once is enough, the number does not matter: after attempts were deleted it can be higher than the next one.
        return $this->settings->duty === settings::DUTY_ONCE
            && array_filter($this->passes, fn($pass) => $pass->timefinished && !$pass->skipped);
    }

    /**
     * Whether the person only previews the quiz.
     *
     * @return bool
     */
    public function is_preview(): bool {
        return $this->preview;
    }

    /**
     * Whether there is a warm-up that the person can go through now, needed or not.
     *
     * @return bool
     */
    public function is_open(): bool {
        return $this->settings->duty !== settings::DUTY_OFF
            && !$this->preview && $this->cards > 0 && !$this->is_running() && !$this->is_done();
    }

    /**
     * Whether an attempt must not start yet.
     *
     * @return bool
     */
    public function blocks(): bool {
        return in_array($this->settings->duty, settings::NEEDED, true)
            && !$this->exempt && $this->is_open();
    }

    /**
     * Whether an optional warm-up is offered in the start form: once, before the first attempt.
     *
     * @return bool
     */
    private function offers(): bool {
        return $this->settings->duty === settings::DUTY_OPTIONAL
            && !$this->preview && $this->cards > 0 && !$this->is_running() && $this->attempt === 1 && !$this->passes;
    }

    /**
     * Whether the start form has something to show.
     *
     * The quiz asks with the id of the current attempt, or null for a new one. An id alone does not mean that the attempt
     * has begun, because prepared attempts have one too. So the state decides, not the id.
     *
     * @param int|null $attemptid
     * @return bool
     */
    public function asks_before(?int $attemptid): bool {
        if ($attemptid !== null && (!$this->last || (int)$this->last->id !== $attemptid)) {
            return false;
        }
        return $this->blocks() || $this->offers();
    }

    /**
     * Whether the person may leave the warm-up out this time.
     *
     * @return bool
     */
    public function can_skip(): bool {
        return $this->settings->duty === settings::DUTY_EACH && $this->settings->allowskip && $this->is_later();
    }

    /**
     * Notes that the person has left the warm-up out.
     */
    public function record_skip(): void {
        passes::finish((int)$this->quizobj->get_quizid(), $this->userid, $this->attempt, true);
    }

    /**
     * One sentence for the page of the quiz, or nothing while there are no cards.
     *
     * @return string
     */
    public function describe(): string {
        if (!$this->cards) {
            return '';
        }
        $key = match (true) {
            $this->settings->duty === settings::DUTY_OPTIONAL => 'describeoptional',
            $this->is_done() && !$this->preview => 'describedone',
            $this->exempt => 'describeoptional',
            default => 'describeneeded',
        };
        return get_string($key, 'quizaccess_warmup');
    }

    /**
     * Data of the small card in the start form.
     *
     * @return array
     */
    public function export_startcard(): array {
        return [
            'needed' => $this->blocks(),
            'cards' => get_string($this->cards === 1 ? 'onecard' : 'manycards', 'quizaccess_warmup', $this->cards),
            'started' => isset($this->passes[$this->attempt]),
            'url' => self::deck_url((int)$this->quizobj->get_cmid())->out(false),
        ];
    }
}
