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
 * Tests for the export and deletion of personal data.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\privacy;

use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;

/**
 * What is said, found, exported and deleted.
 */
#[CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /** @var stdClass the quiz. */
    private stdClass $quiz;
    /** @var stdClass[] people by name. */
    private array $people;
    /** @var context_module of the quiz. */
    private context_module $context;

    #[\Override]
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        foreach (['mara', 'jonas', 'lin'] as $name) {
            $this->people[$name] = $generator->create_and_enrol($course, $name === 'lin' ? 'editingteacher' : 'student');
        }
        $this->setUser($this->people['lin']);
        $this->quiz = $generator->create_module('quiz', ['course' => $course->id, 'warmup_duty' => 2]);
        $this->context = context_module::instance($this->quiz->cmid);
        $warmup = $generator->get_plugin_generator('quizaccess_warmup');
        $card = $warmup->create_card([
            'quizid' => $this->quiz->id, 'title' => 'Ohm & co', 'usermodified' => $this->people['lin']->id,
            'type' => 'flash', 'config' => '{"v":1,"back":"I = U / R"}',
        ]);
        get_file_storage()->create_file_from_string([
            'contextid' => $this->context->id, 'component' => 'quizaccess_warmup', 'filearea' => 'content',
            'itemid' => $card->id, 'filepath' => '/', 'filename' => 'circuit.png',
        ], 'picture');
        foreach (['mara', 'jonas'] as $name) {
            $id = $this->people[$name]->id;
            $warmup->create_pass(['quizid' => $this->quiz->id, 'userid' => $id, 'cardid' => $card->id, 'seen' => "[$card->id]"]);
            $DB->insert_record('quizaccess_warmup_answer', [
                'quizid' => $this->quiz->id, 'cardid' => $card->id, 'userid' => $id, 'attempt' => 1,
                'response' => "Answer of $name", 'correct' => 1, 'tries' => 2, 'timecreated' => 1000,
            ]);
        }
        $warmup->create_exempt([
            'quizid' => $this->quiz->id, 'userid' => $this->people['mara']->id, 'usermodified' => $this->people['lin']->id,
            'reason' => 'Bus was late',
        ]);
    }

    /**
     * What somebody gets when asking for the own data.
     *
     * @param string $name
     * @return stdClass
     */
    private function export(string $name): stdClass {
        writer::reset();
        $user = $this->people[$name];
        provider::export_user_data(new approved_contextlist($user, 'quizaccess_warmup', [$this->context->id]));
        return (object)writer::with_context($this->context)->get_data([get_string('pluginname', 'quizaccess_warmup')]);
    }

    /**
     * Each column is declared or is no personal data, and each text exists.
     */
    public function test_metadata_is_complete(): void {
        global $CFG;
        $technical = [
            'quizaccess_warmup_exempt' => ['id'],
            'quizaccess_warmup_pass' => ['id'],
            'quizaccess_warmup_answer' => ['id'],
            'quizaccess_warmup_card' => ['id', 'type', 'sortorder', 'everytime', 'inpanel', 'contentformat'],
            'quizaccess_warmup' => [
                'id', 'duty', 'allowskip', 'mintime', 'confirmtext', 'panel', 'layout', 'mixed', 'sharing',
            ],
        ];
        $declared = [];
        foreach (provider::get_metadata(new collection('quizaccess_warmup'))->get_collection() as $item) {
            $this->assertTrue(get_string_manager()->string_exists($item->get_summary(), 'quizaccess_warmup'), $item->get_name());
            foreach ($item->get_privacy_fields() ?? [] as $field => $text) {
                $this->assertTrue(get_string_manager()->string_exists($text, 'quizaccess_warmup'), $text);
                $declared[$item->get_name()][] = $field;
            }
        }
        $file = new \xmldb_file(\core_component::get_component_directory('quizaccess_warmup') . '/db/install.xml');
        $file->loadXMLStructure();
        foreach ($file->getStructure()->getTables() as $table) {
            $columns = array_map(fn($field) => $field->getName(), $table->getFields());
            $known = array_merge($declared[$table->getName()], $technical[$table->getName()]);
            $this->assertEqualsCanonicalizing($columns, $known, $table->getName());
        }
    }

    /**
     * Everybody who appears in a table is found, in each role.
     */
    public function test_finding(): void {
        foreach ($this->people as $name => $user) {
            $this->assertEquals([$this->context->id], provider::get_contexts_for_userid((int)$user->id)->get_contextids(), $name);
        }
        $stranger = $this->getDataGenerator()->create_user();
        $this->assertSame([], provider::get_contexts_for_userid((int)$stranger->id)->get_contextids());
        $userlist = new userlist($this->context, 'quizaccess_warmup');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing(array_column($this->people, 'id'), $userlist->get_userids());
        $userlist = new userlist(\context_system::instance(), 'quizaccess_warmup');
        provider::get_users_in_context($userlist);
        $this->assertSame([], $userlist->get_userids());
    }

    /**
     * People get what is theirs and nothing of others.
     */
    public function test_export(): void {
        $data = $this->export('mara');
        $this->assertSame(['Ohm &amp; co'], $data->warmups[0]->cardsread);
        $this->assertSame('Answer of mara', $data->answers[0]->response);
        $this->assertSame(['Bus was late', 'Yes', 'No'], [
            $data->exemptions[0]->reason, $data->exemptions[0]->forme, $data->exemptions[0]->givenbyme,
        ]);
        $this->assertStringNotContainsString('jonas', json_encode($data));
        $this->assertObjectNotHasProperty('exemptions', $this->export('jonas'));
        $data = $this->export('lin');
        $this->assertSame('Yes', $data->exemptions[0]->givenbyme);
        $this->assertSame('Ohm &amp; co', $data->cards[0]->title);
        $this->assertSame(['back' => 'I = U / R'], $data->cards[0]->details);
        $files = writer::with_context($this->context)->get_files([get_string('pluginname', 'quizaccess_warmup')]);
        $this->assertCount(1, $files);
        $this->assertStringNotContainsString($this->people['mara']->lastname, json_encode($data));
    }

    /**
     * The chosen look of the cards.
     */
    public function test_preference(): void {
        $id = (int)$this->people['mara']->id;
        provider::export_user_preferences($id);
        $this->assertFalse(writer::with_context(\context_system::instance())->has_any_data());
        set_user_preference('quizaccess_warmup_layout', 1, $id);
        provider::export_user_preferences($id);
        $preference = writer::with_context(\context_system::instance())->get_user_preferences('quizaccess_warmup');
        $this->assertSame('List', $preference->quizaccess_warmup_layout->value);
    }

    /**
     * One person goes, the others stay. Cards of a teacher stay without the name.
     */
    public function test_delete(): void {
        global $DB;
        $context = [$this->context->id, \context_system::instance()->id];
        provider::delete_data_for_user(new approved_contextlist($this->people['mara'], 'quizaccess_warmup', $context));
        $this->assertSame([1, 1, 0], [
            $DB->count_records('quizaccess_warmup_pass'), $DB->count_records('quizaccess_warmup_answer'),
            $DB->count_records('quizaccess_warmup_exempt'),
        ]);
        $ids = [$this->people['lin']->id, $this->people['jonas']->id];
        provider::delete_data_for_users(new approved_userlist($this->context, 'quizaccess_warmup', $ids));
        $this->assertSame(0, $DB->count_records('quizaccess_warmup_pass'));
        $this->assertSame(['0'], $DB->get_fieldset('quizaccess_warmup_card', 'usermodified', []));
        $this->assertSame(['0'], $DB->get_fieldset('quizaccess_warmup', 'usermodified', []));
    }

    /**
     * All people of a quiz go at once.
     */
    public function test_delete_all(): void {
        global $DB;
        provider::delete_data_for_all_users_in_context(\context_system::instance());
        $this->assertSame(2, $DB->count_records('quizaccess_warmup_pass'));
        provider::delete_data_for_all_users_in_context($this->context);
        $userlist = new userlist($this->context, 'quizaccess_warmup');
        provider::get_users_in_context($userlist);
        $this->assertSame([], $userlist->get_userids());
        $this->assertSame(1, $DB->count_records('quizaccess_warmup_card'));
    }
}
