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
 * Card with a film or a sound.
 *
 * @package    quizaccess_warmup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_warmup\card;

use core_media_manager;
use moodle_url;
use MoodleQuickForm;
use quizaccess_warmup\local\cardview;
use stdClass;

/**
 * A film from a file or from an address.
 *
 * A film from another site is loaded only after a click, because its player sends the address of the visitor there. If it
 * cannot be played, the address stays as a link, and the card can be passed like every other one.
 */
class film extends base {
    #[\Override]
    public static function key(): string {
        return 'film';
    }

    #[\Override]
    public static function icon(): string {
        return 'fa-film';
    }

    #[\Override]
    public static function fits_panel(): bool {
        return false;
    }

    #[\Override]
    public function content_label(): string {
        return get_string('film_content', 'quizaccess_warmup');
    }

    #[\Override]
    public function add_fields(MoodleQuickForm $mform): void {
        $mform->addElement(
            'filemanager',
            'film_filemanager',
            get_string('film_file', 'quizaccess_warmup'),
            null,
            cardview::film_options()
        );
        $mform->addHelpButton('film_filemanager', 'film_file', 'quizaccess_warmup');
        $mform->addElement('text', 'cfg_url', get_string('film_url', 'quizaccess_warmup'), ['size' => 60, 'maxlength' => 1000]);
        $mform->setType('cfg_url', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('cfg_url', 'film_url', 'quizaccess_warmup');
    }

    #[\Override]
    public function clean(array $config): array {
        $url = self::text($config['url'] ?? '', 1000);
        // Only web addresses: others could run a script when somebody clicks on the link.
        $valid = preg_match('~^https?://[^\s]+$~i', $url) && clean_param($url, PARAM_URL) !== '';
        return ['url' => $valid ? $url : ''];
    }

    #[\Override]
    public function problems(array $config, bool $hascontent): array {
        // Whether a file was sent is checked in the form, which knows the draft area.
        return [];
    }

    #[\Override]
    public function export(stdClass $card, array $config, cardview $view): array {
        $files = $view->film_files($card);
        $data = ['content' => $view->rich($card), 'file' => $files['film'], 'captions' => $files['captions'],
            'audio' => $files['audio'], 'language' => current_language(), 'url' => '', 'host' => '', 'player' => ''];
        if (!$files['film'] && $config['url'] !== '') {
            $url = new moodle_url($config['url']);
            $media = core_media_manager::instance();
            $data['url'] = $url->out(false);
            $data['host'] = $url->get_host();
            $data['player'] = $media->can_embed_url($url) ? $media->embed_url($url) : '';
        }
        $data['nothing'] = !$files['film'] && $data['url'] === '';
        return $data;
    }
}
