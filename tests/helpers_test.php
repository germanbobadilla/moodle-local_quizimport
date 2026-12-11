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
 * Tests for lib.php helpers, the quiz inspector and the job queue's estimates.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_quizimport\local\quiz_inspector
 * @covers     \local_quizimport\local\jobs
 */
final class helpers_test extends \advanced_testcase {

    /**
     * A quiz with 2 fixed questions from category A (5 questions) and 1 random slot on B (3).
     *
     * @return array [course, quiz cm, catA, catB, questions of A]
     */
    protected function make_quiz(): array {
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $qgen = $gen->get_plugin_generator('core_question');
        $course = $gen->create_course();
        $ctx = \context_course::instance($course->id);
        $cata = $qgen->create_question_category(['contextid' => $ctx->id, 'name' => 'A']);
        $catb = $qgen->create_question_category(['contextid' => $ctx->id, 'name' => 'B']);
        $qa = [];
        for ($i = 1; $i <= 5; $i++) {
            $qa[] = $qgen->create_question('shortanswer', null, ['category' => $cata->id, 'name' => "A$i"]);
        }
        for ($i = 1; $i <= 3; $i++) {
            $qgen->create_question('shortanswer', null, ['category' => $catb->id, 'name' => "B$i"]);
        }
        $quiz = $gen->create_module('quiz', ['course' => $course->id, 'name' => 'Quiz 1']);
        quiz_add_quiz_question($qa[0]->id, $quiz);
        quiz_add_quiz_question($qa[1]->id, $quiz);
        \mod_quiz\quiz_settings::create($quiz->id)->get_structure()->add_random_questions(0, 1, ['filter' => ['category' => [
            'jointype' => 1, 'values' => [$catb->id], 'filteroptions' => ['includesubcategories' => false]]]]);
        $cm = get_fast_modinfo($course)->get_cm($quiz->cmid);
        return [$course, $cm, $cata, $catb, $qa];
    }

    public function test_parse_filter(): void {
        $this->assertSame([12, true], quiz_inspector::parse_filter(json_encode(
            ['filter' => ['category' => ['values' => [12], 'filteroptions' => ['includesubcategories' => true]]]])));
        $this->assertSame([7, false], quiz_inspector::parse_filter(json_encode(['questioncategoryid' => 7])));
        $this->assertSame([0, false], quiz_inspector::parse_filter('not json'));
        $this->assertSame([0, false], quiz_inspector::parse_filter(null));
    }

    public function test_plan_and_total(): void {
        $this->resetAfterTest();
        [, $cm, $cata, $catb] = $this->make_quiz();

        $exact = quiz_inspector::plan($cm->context->id, importer::MODE_EXACT);
        $this->assertSame(2, $exact->fixedslots);
        $this->assertSame(1, $exact->randomslots);
        $this->assertSame(5, $exact->questions, '2 used from A + all 3 of B');
        $this->assertEqualsCanonicalizing([$cata->id, $catb->id], $exact->categories);

        $all = quiz_inspector::plan($cm->context->id, importer::MODE_ALL);
        $this->assertSame(8, $all->questions, 'all 5 of A + all 3 of B');

        // The same quiz twice: shared categories and questions are counted once.
        $this->assertSame(5, quiz_inspector::total([$exact, $exact])->questions);
        $this->assertSame(8, quiz_inspector::total([$exact, $all])->questions);
        $this->assertSame([$cata->id => 5, $catb->id => 3], quiz_inspector::category_sizes([$cata->id, $catb->id]));
    }

    public function test_fingerprint_ignores_name(): void {
        $this->resetAfterTest();
        [$course, $cm, , , $qa] = $this->make_quiz();
        $this->assertNotSame('', quiz_inspector::fingerprint($cm->context->id));

        $gen = $this->getDataGenerator();
        $empty = $gen->create_module('quiz', ['course' => $course->id]);
        $this->assertSame('', quiz_inspector::fingerprint(\context_module::instance($empty->cmid)->id));

        // A quiz with the same fixed question but no random slot differs.
        $other = $gen->create_module('quiz', ['course' => $course->id, 'name' => 'Different name']);
        quiz_add_quiz_question($qa[0]->id, $other);
        quiz_add_quiz_question($qa[1]->id, $other);
        $this->assertNotSame(quiz_inspector::fingerprint($cm->context->id),
            quiz_inspector::fingerprint(\context_module::instance($other->cmid)->id));
    }

    public function test_permissions_and_mode(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $ctx = \context_course::instance($course->id);
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student = $gen->create_and_enrol($course, 'student');
        $manager = $gen->create_and_enrol($course, 'manager');

        $this->assertTrue(local_quizimport_can_import($ctx, $teacher->id));
        $this->assertFalse(local_quizimport_can_import($ctx, $student->id));
        set_config('enabled', 0, 'local_quizimport');
        $this->assertFalse(local_quizimport_can_import($ctx, $teacher->id), 'disabled plugin');
        set_config('enabled', 1, 'local_quizimport');

        $t = local_quizimport_permissions($ctx, $teacher->id);
        $this->assertFalse($t['whole']);
        $this->assertFalse($t['choose'], 'choosemode only counts with wholecategories');
        $this->assertTrue($t['rename'] && $t['copy'] && $t['large']);
        $m = local_quizimport_permissions($ctx, $manager->id);
        $this->assertTrue($m['whole'] && $m['choose']);

        // A teacher always gets exact, whatever they ask for or the site default says.
        set_config('defaultmode', importer::MODE_ALL, 'local_quizimport');
        $this->assertSame(importer::MODE_EXACT, local_quizimport_mode($t, importer::MODE_ALL));
        $this->assertSame(importer::MODE_ALL, local_quizimport_mode($m, null));
        $this->assertSame(importer::MODE_EXACT, local_quizimport_mode($m, importer::MODE_EXACT));
        $this->assertSame(importer::MODE_ALL, local_quizimport_mode($m, 'bogus'));
        $nochoose = ['choose' => false] + $m;
        $this->assertSame(importer::MODE_ALL, local_quizimport_mode($nochoose, importer::MODE_EXACT));
    }

    public function test_run_as(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $target = $gen->create_course();
        $source = $gen->create_course();
        $teacher = $gen->create_and_enrol($target, 'editingteacher');
        $gen->enrol_user($teacher->id, $source->id, 'editingteacher');
        $this->assertNull(local_quizimport_run_as($target->id, $source->id, $teacher->id));

        // A role with only the plugin's capability runs the copy as the admin.
        $roleid = create_role('Importer', 'importer', '');
        assign_capability('local/quizimport:import', CAP_ALLOW, $roleid, \context_system::instance());
        $user = $gen->create_user();
        $gen->enrol_user($user->id, $target->id, 'importer');
        $gen->enrol_user($user->id, $source->id, 'importer');
        $this->assertSame((int) get_admin()->id, local_quizimport_run_as($target->id, $source->id, $user->id));
    }

    public function test_group_names(): void {
        $this->resetAfterTest();
        set_config('grouppattern', 'Unit', 'local_quizimport');
        $this->assertSame('Unit #', local_quizimport_group_pattern());
        set_config('grouppattern', '  ', 'local_quizimport');
        $this->assertSame(get_string('grouppattern_default', 'local_quizimport'), local_quizimport_group_pattern());

        $gen = $this->getDataGenerator();
        $qgen = $gen->get_plugin_generator('core_question');
        $course = $gen->create_course();
        $ctx = \context_course::instance($course->id);
        $this->assertSame(1, local_quizimport_next_group_number($course->id, 'Week #'));
        $qgen->create_question_category(['contextid' => $ctx->id, 'name' => 'Week 1']);
        $qgen->create_question_category(['contextid' => $ctx->id, 'name' => 'Week 7']);
        $qgen->create_question_category(['contextid' => $ctx->id, 'name' => 'Week 7b']);
        $this->assertSame(8, local_quizimport_next_group_number($course->id, 'Week #'));
        $this->assertSame(1, local_quizimport_next_group_number($course->id, '(#) Unit'));
    }

    public function test_estimates(): void {
        $this->resetAfterTest();
        global $DB;
        $this->assertSame(jobs::DEFAULT_SECONDS_PER_QUESTION, jobs::seconds_per_question());
        $this->assertSame(11, jobs::estimate(2, 10)); // 2 * 4 + 10 * 0.25 = 10.5.

        // Learnt once finished imports add up to 50 questions: 100 questions in 4 + 50 seconds.
        $DB->insert_record('local_quizimport_jobs', (object) ['courseid' => 1, 'sourcecourseid' => 1, 'userid' => 2,
            'mode' => 'exact', 'cmids' => '[1]', 'questions' => 100, 'status' => jobs::DONE,
            'timecreated' => 1000, 'timestarted' => 1000, 'timefinished' => 1054]);
        $this->assertEqualsWithDelta(0.5, jobs::seconds_per_question(), 0.0001);

        $this->assertSame(get_string('time_lessthanminute', 'local_quizimport'), jobs::format_duration(59));
        $this->assertSame(get_string('time_oneminute', 'local_quizimport'), jobs::format_duration(89));
        $this->assertSame(get_string('time_minutes', 'local_quizimport', 12), jobs::format_duration(720));

        // Queued behind a running import into the same course: waits for it.
        $running = (object) ['id' => 0, 'courseid' => 5, 'status' => jobs::RUNNING, 'timestarted' => time(), 'estimate' => 100];
        $this->assertEqualsWithDelta(100, jobs::time_left($running), 1);
        $this->assertNull(jobs::time_left((object) ['status' => jobs::DONE]));
        $row = ['courseid' => 5, 'sourcecourseid' => 1, 'userid' => 2, 'mode' => 'exact', 'cmids' => '[1]',
            'timecreated' => time(), 'estimate' => 30];
        $DB->insert_record('local_quizimport_jobs', (object) ($row + ['status' => jobs::RUNNING, 'timestarted' => time()]));
        $id = $DB->insert_record('local_quizimport_jobs', (object) ($row + ['status' => jobs::QUEUED]));
        $this->assertEqualsWithDelta(jobs::CRON_WAIT + 30 + 30, jobs::time_left($DB->get_record('local_quizimport_jobs',
            ['id' => $id])), 1);
    }
}
