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
use local_quizimport\local\jobs;
use local_quizimport\local\quiz_inspector;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/quizimport/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

/**
 * End-to-end imports: backup, restore, localise and trim, run through the job queue.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_quizimport\local\importer
 * @covers     \local_quizimport\local\jobs
 * @covers     \local_quizimport\privacy\provider
 */
final class importer_test extends \advanced_testcase {

    /** @var \stdClass */
    protected $source;
    /** @var \stdClass */
    protected $target;
    /** @var \stdClass */
    protected $cata;
    /** @var \stdClass */
    protected $catb;
    /** @var \stdClass[] */
    protected $qa;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $this->source = $gen->create_course(['fullname' => 'Source']);
        $this->target = $gen->create_course(['fullname' => 'Target']);
        $qgen = $gen->get_plugin_generator('core_question');
        $ctx = \context_course::instance($this->source->id);
        $this->cata = $qgen->create_question_category(['contextid' => $ctx->id, 'name' => 'A']);
        $this->catb = $qgen->create_question_category(['contextid' => $ctx->id, 'name' => 'B']);
        $this->qa = [];
        for ($i = 1; $i <= 5; $i++) {
            $this->qa[] = $qgen->create_question('shortanswer', null, ['category' => $this->cata->id, 'name' => "A$i"]);
        }
        for ($i = 1; $i <= 3; $i++) {
            $qgen->create_question('truefalse', null, ['category' => $this->catb->id, 'name' => "B$i"]);
        }
    }

    /**
     * Quiz with fixed slots on A1, A2 and one random slot on B.
     *
     * @param string $name
     * @return \stdClass quiz record with cmid
     */
    protected function make_quiz(string $name = 'Quiz 1'): \stdClass {
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->source->id, 'name' => $name]);
        quiz_add_quiz_question($this->qa[0]->id, $quiz);
        quiz_add_quiz_question($this->qa[1]->id, $quiz);
        \mod_quiz\quiz_settings::create($quiz->id)->get_structure()->add_random_questions(0, 1, ['filter' => ['category' => [
            'jointype' => 1, 'values' => [$this->catb->id], 'filteroptions' => ['includesubcategories' => false]]]]);
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        return $quiz;
    }

    /**
     * Queue and run an import the way index.php and cron do.
     */
    protected function import(array $cmids, string $mode, array $groups, array $separate = []): \stdClass {
        global $DB, $USER;
        $plans = array_map(fn($cmid) => quiz_inspector::plan(\context_module::instance($cmid)->id, $mode), $cmids);
        $job = jobs::queue($this->target->id, $this->source->id, $USER->id, $mode, $cmids,
            quiz_inspector::total($plans), $separate, null, $groups);
        ob_start();
        $this->runAdhocTasks('\local_quizimport\task\import_quizzes');
        ob_end_clean();
        return $DB->get_record('local_quizimport_jobs', ['id' => $job->id]);
    }

    /** Top-level questions in the target course's banks, by category name. */
    protected function target_questions(): array {
        global $DB;
        $ctx = \context_course::instance($this->target->id);
        return $DB->get_records_sql_menu(
            "SELECT qc.name, COUNT(qbe.id)
               FROM {question_categories} qc
               JOIN {question_bank_entries} qbe ON qbe.questioncategoryid = qc.id
              WHERE qc.contextid = ? AND " . quiz_inspector::TOP_LEVEL . "
           GROUP BY qc.name", [$ctx->id]);
    }

    /** The import's copied quiz slots all point at the target course's bank. */
    protected function assert_slots_local(int $cmid): void {
        global $DB;
        $ctx = \context_course::instance($this->target->id);
        $slots = quiz_inspector::slots(\context_module::instance($cmid)->id);
        $this->assertCount(2, $slots['fixed']);
        $this->assertCount(1, $slots['random']);
        foreach ($slots['fixed'] as $f) {
            $this->assertEquals($ctx->id, $DB->get_field('question_categories', 'contextid', ['id' => $f->categoryid]));
        }
        foreach ($slots['random'] as $r) {
            $this->assertEquals($ctx->id, $DB->get_field('question_categories', 'contextid', ['id' => $r->categoryid]));
        }
    }

    public function test_exact_mode_with_group(): void {
        $quiz = $this->make_quiz();
        $sink = $this->redirectMessages();
        $events = $this->redirectEvents();
        $job = $this->import([$quiz->cmid], importer::MODE_EXACT, [$quiz->cmid => 'Week 1']);

        $this->assertSame(jobs::DONE, $job->status, $job->results);
        $result = json_decode($job->results)[0];
        $this->assertSame(5, $result->questions);
        $this->assertSame('Week 1', $result->group);
        $this->assertEmpty($result->warnings);
        // A and B are siblings: Week 1 holds them, with their own names. A brings only A1, A2.
        $this->assertEquals(['A' => 2, 'B' => 3], $this->target_questions());
        $this->assert_slots_local($result->cmid);
        global $DB;
        $week = $DB->get_record('question_categories', ['name' => 'Week 1'], '*', MUST_EXIST);
        $this->assertEquals($week->id, $DB->get_field('question_categories', 'parent', ['id' =>
            $DB->get_field('question_categories', 'id', ['name' => 'A', 'contextid' => $week->contextid])]));
        // The source is untouched.
        $this->assertSame(5, quiz_inspector::count_questions([$this->cata->id]));
        $this->assertEquals(3, $DB->get_field('quiz', 'sumgrades', ['id' => $DB->get_field('course_modules', 'instance',
            ['id' => $result->cmid])]));

        $this->assertCount(1, $sink->get_messages());
        $this->assertSame('local_quizimport', $sink->get_messages()[0]->component);
        $imported = array_filter($events->get_events(), fn($e) => $e instanceof event\quizzes_imported);
        $this->assertCount(1, $imported);
    }

    public function test_all_mode(): void {
        $quiz = $this->make_quiz();
        $job = $this->import([$quiz->cmid], importer::MODE_ALL, [$quiz->cmid => 'Quiz 1']);
        $this->assertSame(jobs::DONE, $job->status, $job->results);
        $this->assertSame(8, json_decode($job->results)[0]->questions);
        $this->assertEquals(['A' => 5, 'B' => 3], $this->target_questions());
    }

    public function test_reimport_reuses_and_separate_copies(): void {
        $quiz = $this->make_quiz();
        $this->import([$quiz->cmid], importer::MODE_EXACT, [$quiz->cmid => 'Week 1']);

        // Now it is recognised as already in the course.
        $cm = get_fast_modinfo($this->source)->get_cm($quiz->cmid);
        $this->assertNotNull(quiz_inspector::existing_copy($cm, $this->target->id));

        // Imported again under the same name: no question is copied twice.
        $job = $this->import([$quiz->cmid], importer::MODE_EXACT, [$quiz->cmid => 'Week 1']);
        $this->assertSame(jobs::DONE, $job->status, $job->results);
        $this->assertSame(0, json_decode($job->results)[0]->added);
        $this->assertEquals(['A' => 2, 'B' => 3], $this->target_questions());

        // As a separate copy: every question again, in a new category.
        $job = $this->import([$quiz->cmid], importer::MODE_EXACT, [$quiz->cmid => 'Week 1 copy'], [$quiz->cmid]);
        $this->assertSame(jobs::DONE, $job->status, $job->results);
        $this->assertTrue(json_decode($job->results)[0]->separate);
        $this->assertEquals(['A' => 4, 'B' => 6], $this->target_questions());
    }

    public function test_two_quizzes_share_category_name(): void {
        $q1 = $this->make_quiz('Quiz 1');
        $q2 = $this->make_quiz('Quiz 2');
        $job = $this->import([$q1->cmid, $q2->cmid], importer::MODE_EXACT, [$q1->cmid => 'Unit', $q2->cmid => 'Unit']);
        $this->assertSame(jobs::DONE, $job->status, $job->results);
        $this->assertEquals(['A' => 2, 'B' => 3], $this->target_questions(), 'shared name: shared questions');
    }

    public function test_shared_questions_not_copied_again_under_other_names(): void {
        global $DB;
        $q1 = $this->make_quiz('Quiz 1');                 // A1, A2, random from B.
        $q2 = $this->getDataGenerator()->create_module('quiz', ['course' => $this->source->id, 'name' => 'Quiz 2']);
        quiz_add_quiz_question($this->qa[1]->id, $q2);     // A2, shared with Quiz 1.
        quiz_add_quiz_question($this->qa[2]->id, $q2);     // A3.
        \mod_quiz\quiz_settings::create($q2->id)->get_structure()->add_random_questions(0, 1, ['filter' => ['category' => [
            'jointype' => 1, 'values' => [$this->catb->id], 'filteroptions' => ['includesubcategories' => false]]]]);

        $first = json_decode($this->import([$q1->cmid], importer::MODE_EXACT, [$q1->cmid => 'Week 1'])->results)[0];
        $job = $this->import([$q2->cmid], importer::MODE_EXACT, [$q2->cmid => 'Week 2']);
        $this->assertSame(jobs::DONE, $job->status, $job->results);
        $second = json_decode($job->results)[0];

        // Only A3 is new; A2 and B's questions are the ones Week 1 brought.
        $this->assertSame(1, $second->added);
        $this->assertEquals(['A' => 3, 'B' => 3], $this->target_questions());
        $this->assertSame(5, $second->questions);
        $one = quiz_inspector::slots(\context_module::instance($first->cmid)->id);
        $two = quiz_inspector::slots(\context_module::instance($second->cmid)->id);
        $this->assertEquals($one['fixed'][2]->entryid, $two['fixed'][1]->entryid, 'A2 is shared');
        $this->assertEquals(reset($one['random'])->categoryid, reset($two['random'])->categoryid, 'B is shared');
        $this->assert_slots_local($second->cmid);

        // A quiz whose questions are all in the course already: nothing copied, no empty category.
        $q3 = $this->getDataGenerator()->create_module('quiz', ['course' => $this->source->id, 'name' => 'Quiz 3']);
        quiz_add_quiz_question($this->qa[0]->id, $q3);
        $job = $this->import([$q3->cmid], importer::MODE_EXACT, [$q3->cmid => 'Week 3']);
        $this->assertSame(jobs::DONE, $job->status, $job->results);
        $this->assertSame(0, json_decode($job->results)[0]->added);
        $this->assertFalse($DB->record_exists('question_categories', ['name' => 'Week 3']));
        $this->assertEquals(['A' => 3, 'B' => 3], $this->target_questions());
    }

    public function test_question_already_in_course_from_elsewhere(): void {
        // The course got A4 some other way (Moodle's import, by hand), in a category of its own.
        $qgen = $this->getDataGenerator()->get_plugin_generator('core_question');
        $other = $qgen->create_question_category(['contextid' => \context_course::instance($this->target->id)->id,
            'name' => 'Imported earlier']);
        $source = \question_bank::load_question_data($this->qa[3]->id);
        $qgen->create_question('shortanswer', null, ['category' => $other->id, 'name' => 'A4',
            'questiontext' => ['text' => $source->questiontext, 'format' => FORMAT_HTML]]);
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->source->id, 'name' => 'Quiz 4']);
        quiz_add_quiz_question($this->qa[3]->id, $quiz);
        quiz_add_quiz_question($this->qa[4]->id, $quiz);

        $job = $this->import([$quiz->cmid], importer::MODE_EXACT, [$quiz->cmid => 'Week 4']);
        $this->assertSame(jobs::DONE, $job->status, $job->results);
        $this->assertSame(1, json_decode($job->results)[0]->added, 'only A5 is copied');
        $this->assertEquals(['Imported earlier' => 1, 'Week 4' => 1], $this->target_questions());
    }

    /**
     * What the target course holds: quizzes, questions, non-top categories, recycle bin items.
     */
    protected function target_state(): array {
        global $DB;
        $ctx = \context_course::instance($this->target->id);
        return [
            'quizzes' => $DB->count_records('quiz', ['course' => $this->target->id]),
            'modules' => $DB->count_records('course_modules', ['course' => $this->target->id]),
            'questions' => $DB->count_records_sql("SELECT COUNT(1) FROM {question_bank_entries} qbe
                JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid WHERE qc.contextid = ?", [$ctx->id]),
            'categories' => $DB->count_records_select('question_categories', 'contextid = ? AND parent <> 0', [$ctx->id]),
            'recyclebin' => $DB->count_records('tool_recyclebin_course', ['courseid' => $this->target->id]),
        ];
    }

    public function test_failed_import_leaves_nothing_behind(): void {
        set_config('coursebinenable', 1, 'tool_recyclebin');
        $q1 = $this->make_quiz('Quiz 1');
        $q2 = $this->getDataGenerator()->create_module('quiz', ['course' => $this->source->id, 'name' => 'Quiz 2']);
        quiz_add_quiz_question($this->qa[2]->id, $q2);
        quiz_add_quiz_question($this->qa[3]->id, $q2);

        // A first import that works stays as it is.
        $this->import([$q1->cmid], importer::MODE_EXACT, [$q1->cmid => 'Week 1']);
        $before = $this->target_state();
        $this->assertSame(1, $before['quizzes']);

        // Fails after the quiz was copied and its questions restored.
        $failing = new class($this->target->id, get_admin()->id, importer::MODE_EXACT) extends importer {
            protected function default_category(int $contextid): \stdClass {
                throw new \moodle_exception('generalexceptionmessage', 'error', '', 'Failed on purpose');
            }
        };
        try {
            $failing->import_quiz($q2->cmid, false, 'Week 2');
            $this->fail('The import should have failed');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('Failed on purpose', $e->getMessage());
        }
        $this->assertSame($before, $this->target_state());
        $this->assertEquals(['A' => 2, 'B' => 3], $this->target_questions());
    }

    public function test_failure_right_after_restore_leaves_nothing_behind(): void {
        set_config('coursebinenable', 1, 'tool_recyclebin');
        $quiz = $this->make_quiz();
        $before = $this->target_state();
        $failing = new class($this->target->id, get_admin()->id, importer::MODE_EXACT) extends importer {
            protected function copy_activity(int $cmid, int $contextid, array &$warnings): int {
                parent::copy_activity($cmid, $contextid, $warnings);
                throw new \moodle_exception('error_restore', 'local_quizimport', '', 'on purpose');
            }
        };
        try {
            $failing->import_quiz($quiz->cmid, false, 'Week 1');
            $this->fail('The import should have failed');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_restore', $e->errorcode);
        }
        $this->assertSame($before, $this->target_state());
    }

    public function test_no_user_data(): void {
        global $DB;
        $quiz = $this->make_quiz();
        $student = $this->getDataGenerator()->create_and_enrol($this->source, 'student');
        $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $student->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $attempt = quiz_create_attempt($quizobj, 1, false, time(), false, $student->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, time());
        quiz_attempt_save_started($quizobj, $quba, $attempt);

        $job = $this->import([$quiz->cmid], importer::MODE_EXACT, [$quiz->cmid => 'Week 1']);
        $newquizid = $DB->get_field('course_modules', 'instance', ['id' => json_decode($job->results)[0]->cmid]);
        $this->assertSame(0, $DB->count_records('quiz_attempts', ['quiz' => $newquizid]));
    }

    public function test_quiz_using_system_and_course_questions(): void {
        // A quiz mixing a course-bank question and a site-bank (system context) question.
        $qgen = $this->getDataGenerator()->get_plugin_generator('core_question');
        $syscat = $qgen->create_question_category(['contextid' => \context_system::instance()->id, 'name' => 'Site']);
        $sysq = $qgen->create_question('shortanswer', null, ['category' => $syscat->id, 'name' => 'S1']);
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->source->id, 'name' => 'Mixed']);
        quiz_add_quiz_question($this->qa[0]->id, $quiz);
        quiz_add_quiz_question($sysq->id, $quiz);

        $job = $this->import([$quiz->cmid], importer::MODE_EXACT, [$quiz->cmid => 'Mixed']);
        $this->assertSame(jobs::DONE, $job->status, $job->results);
        $result = json_decode($job->results)[0];
        $this->assertSame(2, $result->questions);
        // Both come into the target course, in the quiz's category.
        $this->assertEquals(['Mixed' => 2], $this->target_questions());
        global $DB;
        foreach (quiz_inspector::slots(\context_module::instance($result->cmid)->id)['fixed'] as $f) {
            $this->assertEquals(\context_course::instance($this->target->id)->id,
                $DB->get_field('question_categories', 'contextid', ['id' => $f->categoryid]));
        }
    }

    public function test_privacy(): void {
        global $USER;
        $quiz = $this->make_quiz();
        $this->import([$quiz->cmid], importer::MODE_EXACT, [$quiz->cmid => 'Week 1']);
        $ctx = \context_course::instance($this->target->id);
        $contexts = privacy\provider::get_contexts_for_userid($USER->id)->get_contextids();
        $this->assertContains((string) $ctx->id, array_map('strval', $contexts));

        $list = new \core_privacy\local\request\approved_contextlist($USER, 'local_quizimport', [$ctx->id]);
        privacy\provider::export_user_data($list);
        $this->assertTrue(\core_privacy\local\request\writer::with_context($ctx)->has_any_data());
        privacy\provider::delete_data_for_user($list);
        $this->assertEmpty(jobs::for_course($this->target->id));
    }
}
