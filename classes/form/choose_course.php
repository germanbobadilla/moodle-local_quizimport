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

namespace local_quizimport\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Step 1: the course to import quizzes from.
 *
 * Custom data: courses (id => name), the courses the user may import from.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class choose_course extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement(
            'autocomplete',
            'source',
            get_string('sourcecourse', 'local_quizimport'),
            ['' => ''] + $this->_customdata['courses'],
            ['noselectionstring' => get_string('choosecourse', 'local_quizimport')]
        );
        $mform->setType('source', PARAM_INT);
        $mform->addRule('source', null, 'required', null, 'client');
        $mform->addHelpButton('source', 'sourcecourse', 'local_quizimport');
        $mform->addElement('static', 'sourcedesc', '', \html_writer::div(
            get_string('sourcecourse_desc', 'local_quizimport'),
            'text-muted small'
        ));

        $this->add_action_buttons(true, get_string('next'));
    }
}
