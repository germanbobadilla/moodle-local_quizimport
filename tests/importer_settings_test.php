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

namespace local_quizimport;

use local_quizimport\local\importer;
use local_quizimport\local\quiz_inspector;

/**
 * An imported quiz keeps its questions' settings, whatever the target course already has.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_quizimport\local\importer
 */
final class importer_settings_test extends \advanced_testcase {
    /**
     * Load the libraries the tests need.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
    }

    /**
     * A course with a quiz of one multiple-choice question: no numbering, no "Select one:".
     *
     * @return array The course and the quiz.
     */
    private function create_source(): array {
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $contextid = \context_course::instance($course->id)->id;
        if (class_exists('\core_question\local\bank\question_bank_helper')) {
            $bank = $this->getDataGenerator()->create_module('qbank', ['course' => $course->id]);
            $contextid = \context_module::instance($bank->cmid)->id;
        }
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => $contextid]);
        $question = $generator->create_question('multichoice', 'one_of_four', ['category' => $category->id]);
        $this->set_settings((int) $question->id, 'none', 0);
        quiz_add_quiz_question($question->id, $quiz);
        return [$course, $quiz];
    }

    /**
     * Change how a question's choices are shown.
     *
     * @param int $questionid
     * @param string $numbering
     * @param int $instruction
     */
    private function set_settings(int $questionid, string $numbering, int $instruction): void {
        global $DB;
        $DB->set_field('qtype_multichoice_options', 'answernumbering', $numbering, ['questionid' => $questionid]);
        $DB->set_field('qtype_multichoice_options', 'showstandardinstruction', $instruction, ['questionid' => $questionid]);
        \question_bank::notify_question_edited($questionid);
    }

    /**
     * The question a quiz uses, with its settings and number of answers.
     *
     * @param int $cmid
     * @return \stdClass
     */
    private function used_question(int $cmid): \stdClass {
        global $DB;
        return $DB->get_record_sql(
            "SELECT o.questionid, qv.questionbankentryid AS entryid, o.answernumbering, o.showstandardinstruction,
                    (SELECT COUNT(1) FROM {question_answers} a WHERE a.question = o.questionid) AS answers
               FROM {course_modules} cm
               JOIN {quiz_slots} s ON s.quizid = cm.instance
               JOIN {question_references} qr ON qr.itemid = s.id AND qr.component = 'mod_quiz' AND qr.questionarea = 'slot'
               JOIN {question_versions} qv ON qv.questionbankentryid = qr.questionbankentryid
               JOIN {qtype_multichoice_options} o ON o.questionid = qv.questionid
              WHERE cm.id = ?",
            [$cmid],
            MUST_EXIST
        );
    }

    /**
     * The ways to import a quiz.
     *
     * @return array
     */
    public static function modes_provider(): array {
        return [
            'only its questions' => [importer::MODE_EXACT, null],
            'whole categories' => [importer::MODE_ALL, null],
            'in a named category' => [importer::MODE_EXACT, 'Week 1'],
        ];
    }

    /**
     * The ways to import a quiz without a category of its own.
     *
     * @return array
     */
    public static function plain_modes_provider(): array {
        return [
            'only its questions' => [importer::MODE_EXACT],
            'whole categories' => [importer::MODE_ALL],
        ];
    }

    /**
     * A question in the target course with the same name and text but other settings, as a Common
     * Cartridge import leaves it, is not used in place of the source's question.
     *
     * @dataProvider modes_provider
     * @param string $mode
     * @param string|null $group
     */
    public function test_question_with_other_settings_is_not_reused(string $mode, ?string $group): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $quiz] = $this->create_source();
        $target = $this->getDataGenerator()->create_course();
        $userid = (int) get_admin()->id;

        $first = (new importer((int) $target->id, $userid, $mode))->import_quiz((int) $quiz->cmid, false, $group);
        $old = $this->used_question($first->cmid);
        $this->set_settings((int) $old->questionid, 'abc', 1);

        $second = (new importer((int) $target->id, $userid, $mode))->import_quiz((int) $quiz->cmid, false, $group);
        $new = $this->used_question($second->cmid);
        $this->assertSame('none', $new->answernumbering);
        $this->assertEquals(0, $new->showstandardinstruction);
        $this->assertEquals(4, $new->answers);

        // The quiz that was there keeps its own question.
        $kept = $this->used_question($first->cmid);
        $this->assertEquals($old->entryid, $kept->entryid);
        $this->assertSame('abc', $kept->answernumbering);
    }

    /**
     * On Moodle 4.5, a question that is the same in everything is reused from the course bank, not
     * copied again. On 5.x every copied quiz keeps its own questions in its own bank.
     *
     * @dataProvider plain_modes_provider
     * @param string $mode
     */
    public function test_identical_question_is_reused(string $mode): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $quiz] = $this->create_source();
        $target = $this->getDataGenerator()->create_course();
        $userid = (int) get_admin()->id;

        $first = (new importer((int) $target->id, $userid, $mode))->import_quiz((int) $quiz->cmid);
        $second = (new importer((int) $target->id, $userid, $mode))->import_quiz((int) $quiz->cmid);
        if (!self::own_banks()) {
            $this->assertEquals($this->used_question($first->cmid)->entryid, $this->used_question($second->cmid)->entryid);
            return;
        }
        foreach ([$first, $second] as $result) {
            $this->assertEquals(\context_module::instance($result->cmid)->id, $this->used_category($result->cmid)->contextid);
        }
        $this->assertNotEquals($this->used_question($first->cmid)->entryid, $this->used_question($second->cmid)->entryid);
    }

    /**
     * A quiz whose questions have other settings does not count as already in the course.
     *
     * @covers \local_quizimport\local\quiz_inspector::fingerprint
     */
    public function test_fingerprint_sees_settings(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $quiz] = $this->create_source();
        $contextid = \context_module::instance($quiz->cmid)->id;
        $before = quiz_inspector::fingerprint($contextid);
        $this->set_settings((int) $this->used_question((int) $quiz->cmid)->questionid, 'abc', 1);
        $this->assertNotSame($before, quiz_inspector::fingerprint($contextid));
    }

    /**
     * Whether copied quizzes keep their questions in their own bank (Moodle 5.0 and later).
     *
     * @return bool
     */
    private static function own_banks(): bool {
        return class_exists('\\core_question\\local\\bank\\question_bank_helper');
    }

    /**
     * The category of the question a quiz uses.
     *
     * @param int $cmid
     * @return \stdClass
     */
    private function used_category(int $cmid): \stdClass {
        global $DB;
        $categoryid = $DB->get_field('question_bank_entries', 'questioncategoryid',
            ['id' => $this->used_question($cmid)->entryid], MUST_EXIST);
        return $DB->get_record('question_categories', ['id' => $categoryid], '*', MUST_EXIST);
    }

    /**
     * When the category's name is taken, the quiz still comes, into a new category next to it.
     */
    public function test_taken_name_gets_new_category(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $quiz] = $this->create_source();
        $target = $this->getDataGenerator()->create_course();
        $userid = (int) get_admin()->id;

        $categories = [];
        $entries = [];
        // Ticked as new, then twice as a quiz that is already here. On 5.x each copy's category is
        // in its own bank, so the name is never taken.
        $expectations = self::own_banks()
            ? [['Week 3', false], ['Week 3', true], ['Week 3', false]]
            : [['Week 3', false], ['Week 3 (2)', true], ['Week 3 (3)', false]];
        foreach ($expectations as [$expected, $separate]) {
            $importer = new importer((int) $target->id, $userid, importer::MODE_EXACT);
            $result = $importer->import_quiz((int) $quiz->cmid, $separate, 'Week 3');
            $category = $this->used_category($result->cmid);
            $this->assertSame($expected, $category->name);
            $this->assertSame($expected, $result->group);
            $this->assertEquals(1, $DB->count_records('question_bank_entries', ['questioncategoryid' => $category->id]));
            $categories[$category->parent][] = $category->id;
            $entries[] = $this->used_question($result->cmid)->entryid;
        }
        // Side by side (in the course bank, 4.5) or each in its quiz's bank (5.x), each quiz with a
        // question of its own.
        $this->assertCount(self::own_banks() ? 3 : 1, $categories);
        $this->assertCount(3, array_unique($entries));
        $this->assertEquals(3, $DB->count_records('quiz', ['course' => $target->id]));
    }

    /**
     * Two quizzes given the same name in one import share the new category on Moodle 4.5; on 5.x
     * each gets a category of that name in its own bank.
     */
    public function test_same_name_in_one_import_is_shared(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $quiz] = $this->create_source();
        // Another quiz in the same course, with a question of its own from the same category.
        $other = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $question = $generator->create_question('multichoice', 'one_of_four',
            ['category' => $this->used_category((int) $quiz->cmid)->id, 'name' => 'Another question']);
        quiz_add_quiz_question($question->id, $other);
        $target = $this->getDataGenerator()->create_course();

        $importer = new importer((int) $target->id, (int) get_admin()->id, importer::MODE_EXACT);
        $first = $importer->import_quiz((int) $quiz->cmid, false, 'Week 3');
        $second = $importer->import_quiz((int) $other->cmid, false, 'Week 3');
        $this->assertSame('Week 3', $second->group);
        if (self::own_banks()) {
            $this->assertSame('Week 3', $this->used_category($second->cmid)->name);
            $this->assertNotEquals($this->used_category($first->cmid)->id, $this->used_category($second->cmid)->id);
        } else {
            $this->assertEquals($this->used_category($first->cmid)->id, $this->used_category($second->cmid)->id);
        }
    }
}
