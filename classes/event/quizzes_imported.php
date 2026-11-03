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

namespace local_quizimport\event;

/**
 * Quizzes were imported into a course. Logged in the target course.
 *
 * other: sourcecourseid, mode, cmids (the source quizzes), newcmids (their copies).
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizzes_imported extends \core\event\base {

    /**
     * Init method.
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_quizzesimported', 'local_quizimport');
    }

    /**
     * Event description.
     *
     * @return string
     */
    public function get_description() {
        $count = count($this->other['newcmids'] ?? []);
        return "The user with id '{$this->userid}' imported {$count} quiz(zes) from the course with id "
            . "'{$this->other['sourcecourseid']}' into the course with id '{$this->courseid}' "
            . "(mode: {$this->other['mode']}).";
    }

    /**
     * Link to the target course.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/course/view.php', ['id' => $this->courseid]);
    }

    /**
     * Validate the event data.
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['sourcecourseid'], $this->other['mode'])) {
            throw new \coding_exception('sourcecourseid and mode must be set in other.');
        }
    }
}
