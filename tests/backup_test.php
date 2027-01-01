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
 * Tests for backup, restore and copies.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup;

use backup;
use backup_controller;
use context_module;
use core_courseformat\formatactions;
use mod_quiz\quiz_settings;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use quizaccess_warmup\local\deck;
use quizaccess_warmup\local\settings;
use restore_controller;
use stdClass;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once(__DIR__ . '/quiz_testcase.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * A quiz comes back with its warm-up, with and without people, and from a file that somebody has edited.
 *
 * The classes of a backup cannot be named here: Moodle loads them only while a backup runs.
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
final class backup_test extends quiz_testcase {
    /** @var stdClass the quiz. */
    private stdClass $quiz;
    /** @var stdClass[] cards by name. */
    private array $cards;
    /** @var stdClass student. */
    private stdClass $student;

    /**
     * A quiz in which everything is used.
     */
    private function fill(): void {
        global $DB;
        $this->quiz = $this->create_quiz([
            'warmup_duty' => settings::DUTY_EACH, 'warmup_mintime' => 20, 'warmup_confirmtext' => 'I know p<0.05 & co',
        ]);
        $link = (new \moodle_url('/mod/quiz/view.php', ['id' => $this->quiz->cmid]))->out(false);
        $this->cards['text'] = $this->warmup->create_card([
            'quizid' => $this->quiz->id, 'title' => 'A & B', 'inpanel' => 1,
            'content' => '<p><img src="@@PLUGINFILE@@/circuit.png" alt="Circuit"> <a href="' . $link . '">Quiz</a></p>',
        ]);
        $this->cards['question'] = $this->warmup->create_card([
            'quizid' => $this->quiz->id, 'type' => 'question', 'everytime' => 1, 'contentformat' => FORMAT_MARKDOWN,
            'config' => '{"v":1,"kind":"truefalse","right":"1","why":"Because U = R I"}',
        ]);
        get_file_storage()->create_file_from_string([
            'contextid' => context_module::instance($this->quiz->cmid)->id, 'component' => 'quizaccess_warmup',
            'filearea' => 'content', 'itemid' => $this->cards['text']->id, 'filepath' => '/', 'filename' => 'circuit.png',
        ], 'picture');
        $this->student = $this->create_student();
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $ids = [(int)$this->cards['text']->id, (int)$this->cards['question']->id];
        $this->warmup->create_pass([
            'quizid' => $this->quiz->id, 'userid' => $this->student->id, 'cardid' => $ids[1], 'seen' => json_encode($ids),
        ]);
        $DB->insert_record('quizaccess_warmup_answer', [
            'quizid' => $this->quiz->id, 'cardid' => $ids[1], 'userid' => $this->student->id, 'attempt' => 1, 'response' => '0',
            'correct' => 0, 'tries' => 3, 'timecreated' => 1000,
        ]);
        $this->warmup->create_exempt(['quizid' => $this->quiz->id, 'userid' => $this->student->id, 'reason' => 'Broken arm']);
        $this->warmup->create_exempt(['quizid' => $this->quiz->id, 'groupid' => $group->id, 'reason' => 'Other exam']);
    }

    /**
     * Writes a backup of the course and restores it as a new one.
     *
     * @param array $settings of the backup, by name
     * @param callable|null $edit gets the folder of the backup before it is restored
     * @return stdClass the new quiz
     */
    private function copy_course(array $settings = ['users' => true], ?callable $edit = null): stdClass {
        global $CFG, $DB, $USER;
        $CFG->backup_file_logger_level = backup::LOG_NONE;
        $backup = new backup_controller(
            backup::TYPE_1COURSE,
            $this->course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $USER->id
        );
        foreach ($settings as $name => $value) {
            $setting = $backup->get_plan()->get_setting($name);
            $setting->set_status(\backup_setting::NOT_LOCKED);
            $setting->set_value($value);
        }
        $backupid = $backup->get_backupid();
        $backup->execute_plan();
        $backup->destroy();
        if ($edit) {
            $files = glob(make_backup_temp_directory($backupid) . '/activities/quiz_*/quiz.xml');
            file_put_contents($files[0], $edit(file_get_contents($files[0])));
        }
        $courseid = \restore_dbops::create_new_course('Copy', 'copy' . random_string(5), $this->course->category);
        $restore = new restore_controller(
            $backupid,
            $courseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();
        $quizid = (int)$DB->get_field('quiz', 'id', ['course' => $courseid], MUST_EXIST);
        return quiz_settings::create($quizid)->get_quiz();
    }

    /**
     * Everything comes back and points to the new cards.
     */
    public function test_with_people(): void {
        global $DB;
        $this->fill();
        $copy = $this->copy_course();
        $this->assertEquals(settings::stored((int)$this->quiz->id), settings::of_quiz($copy));
        $cards = array_values(deck::cards((int)$copy->id));
        $this->assertSame(['A & B', 'question'], [$cards[0]->title, $cards[1]->type]);
        $this->assertSame([1, 0, 0, 1], [
            (int)$cards[0]->inpanel, (int)$cards[0]->everytime, (int)$cards[1]->inpanel, (int)$cards[1]->everytime,
        ]);
        $this->assertSame([FORMAT_HTML, FORMAT_MARKDOWN], [$cards[0]->contentformat, $cards[1]->contentformat]);
        $this->assertSame('Because U = R I', json_decode($cards[1]->config)->why);
        $this->assertStringContainsString('/mod/quiz/view.php?id=' . $copy->cmid . '"', $cards[0]->content);
        $this->assertStringContainsString('@@PLUGINFILE@@/circuit.png', $cards[0]->content);
        $files = get_file_storage()->get_area_files(
            context_module::instance($copy->cmid)->id,
            'quizaccess_warmup',
            'content',
            $cards[0]->id,
            'id',
            false
        );
        $this->assertSame(['picture'], array_map(fn($file) => $file->get_content(), array_values($files)));

        $pass = $DB->get_record('quizaccess_warmup_pass', ['quizid' => $copy->id], '*', MUST_EXIST);
        $ids = [(int)$cards[0]->id, (int)$cards[1]->id];
        $this->assertSame([$ids[1], json_encode($ids)], [(int)$pass->cardid, $pass->seen]);
        $answer = $DB->get_record('quizaccess_warmup_answer', ['quizid' => $copy->id], '*', MUST_EXIST);
        $this->assertSame([$ids[1], 3], [(int)$answer->cardid, (int)$answer->tries]);
        $exempts = array_values($DB->get_records('quizaccess_warmup_exempt', ['quizid' => $copy->id], 'id'));
        $this->assertSame(['Broken arm', 'Other exam'], array_column($exempts, 'reason'));
        $this->assertSame($copy->course, $DB->get_field('groups', 'courseid', ['id' => $exempts[1]->groupid]));
    }

    /**
     * Without people only the cards, the settings and the groups come along.
     */
    public function test_without_people(): void {
        global $DB;
        $this->fill();
        $copy = $this->copy_course(['users' => false]);
        $this->assertCount(2, deck::cards((int)$copy->id));
        $this->assertSame(settings::DUTY_EACH, settings::duty($copy));
        $this->assertSame(0, $DB->count_records('quizaccess_warmup_pass', ['quizid' => $copy->id]));
        $this->assertSame(0, $DB->count_records('quizaccess_warmup_answer', ['quizid' => $copy->id]));
        $personal = "quizid = ? AND (userid <> 0 OR reason <> '')";
        $this->assertFalse($DB->record_exists_select('quizaccess_warmup_exempt', $personal, [$copy->id]));
    }

    /**
     * A reason does not survive when names are replaced.
     */
    public function test_anonymous(): void {
        global $DB;
        $this->fill();
        $found = true;
        $copy = $this->copy_course(['users' => true, 'anonymize' => true], function (string $xml) use (&$found): string {
            $found = str_contains($xml, 'Broken arm');
            return $xml;
        });
        $this->assertFalse($found);
        $this->assertSame(2, $DB->count_records('quizaccess_warmup_exempt', ['quizid' => $copy->id, 'reason' => '']));
    }

    /**
     * A quiz is duplicated in its course with the cards and the picture.
     */
    public function test_duplicate(): void {
        global $DB;
        $this->fill();
        $actions = formatactions::cm($this->course);
        // Since Moodle 5.2 the function is replaced by an action.
        $cm = method_exists($actions, 'duplicate') ? $actions->duplicate($this->quiz->cmid)
            : duplicate_module($this->course, get_fast_modinfo($this->course)->get_cm($this->quiz->cmid));
        $this->assertCount(2, deck::cards((int)$cm->instance));
        $this->assertSame(settings::DUTY_EACH, settings::stored((int)$cm->instance)->duty);
        $this->assertSame(0, $DB->count_records('quizaccess_warmup_pass', ['quizid' => $cm->instance]));
        $contextid = context_module::instance($cm->id)->id;
        $this->assertFalse(get_file_storage()->is_area_empty($contextid, 'quizaccess_warmup', 'content'));
    }

    /**
     * Wrong values in the file become allowed ones, and strangers stay out.
     */
    public function test_edited_file(): void {
        global $DB;
        $this->fill();
        set_config('locked', 'mintime', 'quizaccess_warmup');
        $stranger = $this->getDataGenerator()->create_user();
        $old = (int)$this->cards['question']->id;
        $copy = $this->copy_course(edit: function (string $xml) use ($stranger, $old): string {
            $swap = [
                '<duty>3<' => '<duty>99<',
                '<sharing>0<' => '<sharing>-4<',
                '<type>text<' => '<type>../../config<',
                '<everytime>1<' => '<everytime>7<',
                '<contentformat>4<' => '<contentformat>55<',
                '<attempt>1</attempt><cardid>' => '<attempt>0</attempt><cardid>',
                "<cardid>$old<" => '<cardid>999999<',
                '<tries>3<' => '<tries>-3<',
                '<reason>Broken arm<' => '<reason>&lt;script&gt;x&lt;/script&gt;Arm<',
            ];
            foreach ($swap as $from => $to) {
                $xml = str_replace($from, $to, $xml);
            }
            $group = '~(<warmup_exempt id="\d+">\s*<userid>0</userid>\s*<groupid>)\d+~';
            return preg_replace($group, '${1}' . $stranger->id, $xml);
        });
        $settings = settings::of_quiz($copy);
        $this->assertSame([settings::DUTY_EACH, 0], [$settings->duty, $settings->sharing]);
        $cards = array_values(deck::cards((int)$copy->id));
        $this->assertSame(['question'], array_column($cards, 'type'));
        $this->assertSame([1, FORMAT_HTML], [(int)$cards[0]->everytime, $cards[0]->contentformat]);
        // The card that was left out is no longer in the list of the cards read.
        $pass = $DB->get_record('quizaccess_warmup_pass', ['quizid' => $copy->id]);
        $this->assertSame([0, json_encode([(int)$cards[0]->id])], [(int)$pass->cardid, $pass->seen]);
        $this->assertSame(0, $DB->count_records('quizaccess_warmup_answer', ['quizid' => $copy->id]));
        $exempts = array_values($DB->get_records('quizaccess_warmup_exempt', ['quizid' => $copy->id]));
        $this->assertCount(1, $exempts);
        $this->assertSame([0, 'xArm'], [(int)$exempts[0]->groupid, $exempts[0]->reason]);
    }
}
