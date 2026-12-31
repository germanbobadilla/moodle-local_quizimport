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

use local_quizimport\local\importer;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Step 2: the quizzes to import and what to bring with them.
 *
 * Custom data:
 * - quizzes: cmid => object with name, section, fixedslots, randomslots, categories,
 *   exactquestions, allquestions (from quiz_inspector::plan())
 * - can: what the user may do, from local_quizimport_permissions()
 * - defaultmode: the mode selected first, from local_quizimport_mode()
 * - groupdefaults: cmid => the name proposed for that quiz's category
 * - large: the site's large-import limit (0 for none)
 * - total: function (int[] $cmids, string $mode): int, the questions an import would bring
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class select_quizzes extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $data = $this->_customdata;

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'source');
        $mform->setType('source', PARAM_INT);

        $mform->addElement('header', 'quizzesheader', get_string('quizzes', 'local_quizimport'));
        $mform->addElement(
            'static',
            'quizzesintro',
            '',
            \html_writer::tag('strong', get_string('quizzes_intro', 'local_quizimport'))
            . \html_writer::tag('p', get_string('quizzes_explain', 'local_quizimport'), ['class' => 'mt-2 mb-1'])
            . \html_writer::tag('p', get_string('quizzes_legend', 'local_quizimport'), ['class' => 'text-muted small mb-0'])
        );
        $can = $data['can'];
        foreach ($data['quizzes'] as $cmid => $quiz) {
            // Without whole categories, only the count for the questions the quiz uses matters.
            $summary = $can['whole'] ? 'quizsummary' : 'quizsummary_exact';
            $label = \html_writer::tag('strong', $quiz->name) . ' '
                . \html_writer::span(get_string($summary, 'local_quizimport', $quiz), 'text-muted small d-block');
            $attributes = ['group' => 1];
            if ($quiz->existing !== null) {
                // Already in this course: left unticked; ticking it brings a separate copy, for
                // those who may import copies. For the others it can't be ticked.
                $badge = \html_writer::span(
                    get_string('alreadyhere', 'local_quizimport', $quiz->existing),
                    'badge bg-warning text-dark local-quizimport-already'
                );
                $desc = $can['copy'] ? 'alreadyhere_desc' : 'alreadyhere_nocopy';
                $label .= \html_writer::div($badge . ' ' . get_string($desc, 'local_quizimport', $quiz), 'small mt-1');
                if (!$can['copy']) {
                    $attributes = ['disabled' => 'disabled'];
                }
            }
            $mform->addElement('advcheckbox', "quizzes[$cmid]", null, $label, $attributes);
        }
        $this->add_checkbox_controller(1);

        $mform->addElement('header', 'modeheader', get_string('whattobring', 'local_quizimport'));
        $mform->setExpanded('modeheader');
        $mform->addElement('static', 'modeintro', '', get_string('whattobring_intro', 'local_quizimport'));
        $modes = [importer::MODE_EXACT => 'mode_exact', importer::MODE_ALL => 'mode_all'];
        if ($can['choose']) {
            foreach ($modes as $value => $string) {
                $label = \html_writer::tag('strong', get_string($string, 'local_quizimport'));
                $mform->addElement('radio', 'mode', '', $label, $value);
                $mform->addElement(
                    'static',
                    "{$string}_desc",
                    '',
                    \html_writer::div(get_string("{$string}_desc", 'local_quizimport'), 'text-muted small ms-4 ml-4')
                );
            }
            $mform->setDefault('mode', $data['defaultmode']);
        } else {
            $string = $modes[$data['defaultmode']];
            $mform->addElement('static', 'modestatic', '', get_string('mode_fixed', 'local_quizimport') . ' '
                . \html_writer::tag('strong', get_string($string, 'local_quizimport'))
                . \html_writer::div(get_string("{$string}_desc", 'local_quizimport'), 'text-muted small'));
            $mform->addElement('hidden', 'mode', $data['defaultmode']);
        }
        $mform->setType('mode', PARAM_ALPHA);
        $mform->addElement('static', 'modehelp', '', \html_writer::div(get_string('mode_help', 'local_quizimport'), 'mt-2'));

        // Each quiz's questions go in a category of its own, named next to the quiz.
        $this->define_group_names($data);

        // Filled in by the page's script as quizzes are ticked; see index.php.
        $mform->addElement('html', \html_writer::div(
            get_string('summary_none', 'local_quizimport'),
            'local-quizimport-summary alert alert-info mt-3',
            ['id' => 'local-quizimport-summary', 'aria-live' => 'polite']
        ));

        $mform->addElement('static', 'submitnote', '', \html_writer::div(
            get_string('submit_note', 'local_quizimport'),
            'text-muted small'
        ));
        $this->add_action_buttons(true, get_string('importselected', 'local_quizimport'));
    }

    /**
     * A box next to each quiz for the name of the category its questions go into, filled in from
     * the site setting (the quiz's name, or the next numbered name).
     *
     * @param array $data Custom data.
     */
    protected function define_group_names(array $data): void {
        $mform = $this->_form;
        $mform->addElement(
            'static',
            'groupsintro',
            get_string('groups', 'local_quizimport'),
            \html_writer::div(get_string('groups_intro', 'local_quizimport'), 'alert alert-secondary mb-0')
        );
        foreach ($data['quizzes'] as $cmid => $quiz) {
            $mform->addElement('text', "groupname[$cmid]", $quiz->name, ['size' => 50, 'maxlength' => 255]);
            $mform->setType("groupname[$cmid]", PARAM_TEXT);
            $mform->setDefault("groupname[$cmid]", $data['groupdefaults'][$cmid] ?? $quiz->name);
            $mform->hideIf("groupname[$cmid]", "quizzes[$cmid]", 'notchecked');
            if (!$data['can']['rename']) {
                // Shown, but fixed: the proposed name is used.
                $mform->hardFreeze("groupname[$cmid]");
            }
        }
    }

    /**
     * At least one quiz must be chosen.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!array_filter($data['quizzes'] ?? [])) {
            // Shown under the first quiz: a header can't carry an error.
            $first = array_key_first($this->_customdata['quizzes']);
            $errors["quizzes[$first]"] = get_string('error_noquizzes', 'local_quizimport');
        }
        $can = $this->_customdata['can'];
        // Quizzes already here count only for those who may import copies (see index.php).
        $ticked = array_values(array_filter(
            array_keys(array_filter($data['quizzes'] ?? [])),
            fn($cmid) => $can['copy'] || ($this->_customdata['quizzes'][$cmid]->existing ?? null) === null
        ));
        // Each imported quiz needs a name for its category (fixed names are always filled in).
        if ($can['rename']) {
            foreach ($ticked as $cmid) {
                if (trim((string) ($data['groupname'][$cmid] ?? '')) === '') {
                    $errors["groupname[$cmid]"] = get_string('error_groupname', 'local_quizimport');
                }
            }
        }
        // Over the site's limit, only those who may make large imports can go ahead.
        $limit = (int) $this->_customdata['large'];
        if ($ticked && $limit > 0 && !$can['large']) {
            $mode = local_quizimport_mode($can, $data['mode'] ?? null);
            $questions = ($this->_customdata['total'])($ticked, $mode);
            if ($questions > $limit) {
                $errors['quizzes[' . $ticked[0] . ']'] = get_string('error_large', 'local_quizimport', (object) [
                    'questions' => format_float($questions, 0),
                    'limit' => format_float($limit, 0),
                ]);
            }
        }
        return $errors;
    }
}
