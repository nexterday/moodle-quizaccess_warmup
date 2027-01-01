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
 * A room: several students go through the warm-up at the same time and start the quiz.
 *
 * It uses the accounts and the quiz of seed.php and speaks to the site over the network, as browsers do. At the end it prints how
 * long each kind of request took and what went wrong. Example, from the root of Moodle:
 * php mod/quiz/accessrule/warmup/tests/trial/room.php --cmid=12 --password=... --students=10
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['cmid' => 0, 'password' => '', 'students' => 10, 'parallel' => 10, 'url' => $CFG->wwwroot]);
if (!$options['cmid'] || $options['password'] === '') {
    cli_error('Needed: --cmid=... --password=...');
}

/**
 * Sends one request for each student, a limited number at the same time, and prints the times.
 *
 * @param string $name of the step
 * @param array $room students, by name; cookies and the last page are kept there
 * @param callable $request gets a student, returns address and data, null for a page without data, a string for JSON
 * @param callable $check gets a student, returns whether the answer is as expected
 * @param int $parallel
 */
function warmup_trial_step(string $name, array $room, callable $request, callable $check, int $parallel): void {
    $multi = curl_multi_init();
    $waiting = $room;
    $open = $times = $failed = [];
    $begin = microtime(true);
    while ($waiting || $open) {
        while ($waiting && count($open) < $parallel) {
            $student = array_shift($waiting);
            [$url, $data] = $request($student);
            $curl = $student->curl;
            curl_setopt_array($curl, [
                CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_COOKIEFILE => '',
                CURLOPT_TIMEOUT => 60, CURLOPT_HTTPGET => $data === null,
                CURLOPT_HTTPHEADER => is_string($data) ? ['Content-Type: application/json'] : [],
            ]);
            if ($data !== null) {
                curl_setopt($curl, CURLOPT_POSTFIELDS, is_string($data) ? $data : http_build_query($data, '', '&'));
            }
            curl_multi_add_handle($multi, $curl);
            $open[spl_object_id($curl)] = $student;
        }
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.05);
        while ($done = curl_multi_info_read($multi)) {
            $student = $open[spl_object_id($done['handle'])];
            unset($open[spl_object_id($done['handle'])]);
            $student->page = (string)curl_multi_getcontent($done['handle']);
            $times[] = curl_getinfo($done['handle'], CURLINFO_TOTAL_TIME);
            $status = curl_getinfo($done['handle'], CURLINFO_RESPONSE_CODE);
            if ($status !== 200 || !$check($student)) {
                $failed[] = $student->name . " ($status)";
            }
            curl_multi_remove_handle($multi, $done['handle']);
        }
    }
    sort($times);
    printf(
        "%-16s %4d requests  median %5.2f s  95%% below %5.2f s  longest %5.2f s  all %5.1f s  failed %d %s\n",
        $name,
        count($times),
        $times[intdiv(count($times), 2)],
        $times[(int)floor(count($times) * 0.95)],
        end($times),
        microtime(true) - $begin,
        count($failed),
        implode(', ', array_slice($failed, 0, 5))
    );
}

/**
 * The part of a page that a pattern finds.
 *
 * @param stdClass $student
 * @param string $pattern
 * @return string
 */
function warmup_trial_find(stdClass $student, string $pattern): string {
    return preg_match($pattern, $student->page, $found) ? $found[1] : '';
}

$root = $options['url'];
$cmid = (int)$options['cmid'];
$parallel = (int)$options['parallel'];
$room = [];
for ($i = 1; $i <= $options['students']; $i++) {
    $name = sprintf('s%03d', $i);
    $room[$name] = (object)['name' => $name, 'curl' => curl_init(), 'page' => '', 'sesskey' => '', 'cards' => []];
}
$ajax = fn(stdClass $student, string $method, array $args) => [
    "$root/lib/ajax/service.php?sesskey=$student->sesskey",
    json_encode([['index' => 0, 'methodname' => "quizaccess_warmup_$method", 'args' => ['cmid' => $cmid] + $args]]),
];
$worked = fn(stdClass $student) => str_contains($student->page, '"error":false');

warmup_trial_step('login page', $room, fn($student) => ["$root/login/index.php", null], function ($student) {
    return warmup_trial_find($student, '/name="logintoken" value="(\w+)"/') !== '';
}, $parallel);
warmup_trial_step('login', $room, fn($student) => ["$root/login/index.php", [
    'username' => $student->name, 'password' => $options['password'],
    'logintoken' => warmup_trial_find($student, '/name="logintoken" value="(\w+)"/'),
]], function ($student) {
    $student->sesskey = warmup_trial_find($student, '/"sesskey":"(\w+)"/');
    return !str_contains($student->page, 'name="logintoken"');
}, $parallel);
warmup_trial_step('page of the quiz', $room, fn($student) => ["$root/mod/quiz/view.php?id=$cmid", null], function ($student) {
    return str_contains($student->page, 'accessrule/warmup/deck.php');
}, $parallel);
$deck = "$root/mod/quiz/accessrule/warmup/deck.php?cmid=$cmid";
warmup_trial_step('deck', $room, fn() => [$deck, null], function ($student) {
    $student->sesskey = warmup_trial_find($student, '/"sesskey":"(\w+)"/');
    $student->cards = array_map('intval', explode(',', warmup_trial_find($student, '/data-shown="([\d,]+)"/')));
    return count($student->cards) > 1;
}, $parallel);
foreach (array_keys(reset($room)->cards) as $place) {
    warmup_trial_step('card ' . ($place + 1), $room, fn($student) => $ajax($student, 'save_place', [
        'card' => $student->cards[$place] ?? 0, 'seen' => array_slice($student->cards, 0, $place + 1),
    ]), $worked, $parallel);
}
$questions = $DB->get_fieldset_sql("SELECT c.id
                                      FROM {quizaccess_warmup_card} c
                                      JOIN {course_modules} cm ON cm.instance = c.quizid
                                     WHERE cm.id = ? AND c.type = 'question'
                                  ORDER BY c.sortorder", [$cmid]);
foreach ($questions as $number => $card) {
    warmup_trial_step('answer ' . ($number + 1), $room, fn($student) => $ajax($student, 'check_answer', [
        'card' => (int)$card, 'response' => (string)random_int(0, 2),
    ]), $worked, $parallel);
}
warmup_trial_step('finish', $room, fn($student) => $ajax($student, 'finish', [
    'shown' => $student->cards, 'confirmed' => true,
]), fn($student) => $worked($student) && str_contains($student->page, '"problem":""'), $parallel);
warmup_trial_step('start', $room, fn($student) => ["$root/mod/quiz/startattempt.php", [
    'cmid' => $cmid, 'sesskey' => $student->sesskey, '_qf__mod_quiz_form_preflight_check_form' => 1,
]], fn($student) => str_contains($student->page, 'id="responseform"'), $parallel);
