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

/**
 * Several quizzes imported in one job each come with all their questions, as when imported one by one.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_quizimport\local\importer
 */
final class importer_multi_test extends \advanced_testcase {
    /** Questions in each quiz. */
    private const PER_QUIZ = 4;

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
     * Where the source quizzes keep their questions, and how they use them.
     *
     * @return array
     */
    public static function sources_provider(): array {
        $cases = [];
        $modes = [
            'category per quiz' => [importer::MODE_EXACT, true],
            'only its questions' => [importer::MODE_EXACT, false],
            'whole categories' => [importer::MODE_ALL, false],
        ];
        $banks = ['shared bank' => 'shared', 'own banks' => 'own', 'duplicated quizzes' => 'cloned',
            'questions in the first quiz\'s bank' => 'borrowed', 'first quiz shared, others own' => 'mixed',
            'each quiz uses its own bank and a shared one' => 'both'];
        foreach ($banks as $bankname => $bank) {
            foreach (['fixed' => false, 'random' => true] as $slotname => $random) {
                foreach ($modes as $modename => [$mode, $groups]) {
                    $cases["$bankname, $slotname, $modename"] = [$bank, $random, $mode, $groups];
                }
            }
        }
        return $cases;
    }

    /**
     * A template course with three quizzes, each using its own category of questions.
     *
     * @param string $bank 'shared': the categories are in one question bank of the course (in 4.5,
     *     the course bank); 'own': each quiz's category is in the quiz's own bank; 'cloned': like
     *     'own', but the second and third quizzes were made with "Duplicate" from the first and their
     *     questions edited, so their categories and questions keep the first quiz's stamps;
     *     'borrowed': every quiz's category is in the first quiz's own bank, as templates made
     *     before Moodle 5.0 can have it; 'mixed': the first quiz's category is in the course's
     *     question bank, the others' in their own banks; 'both': each quiz uses half its questions
     *     from the shared bank and half from its own bank.
     * @param bool $random The quizzes draw their questions at random instead of using them directly.
     * @param int $count How many quizzes.
     * @return array The course and its quizzes.
     */
    private function create_template(string $bank, bool $random, int $count = 3): array {
        $course = $this->getDataGenerator()->create_course(['fullname' => 'RC 240 TEMPLATE']);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $sharedcontextid = \context_course::instance($course->id)->id;
        if (class_exists('\core_question\local\bank\question_bank_helper')) {
            $qbank = $this->getDataGenerator()->create_module('qbank', ['course' => $course->id, 'name' => 'RC 240 bank']);
            $sharedcontextid = \context_module::instance($qbank->cmid)->id;
        }

        $quizzes = [];
        if ($bank === 'cloned') {
            return [$course, $this->create_cloned_quizzes($course, $random)];
        }
        $names = ['Open Book Quiz#2', 'Open Book Quiz #3', 'Test#1 (Remotely Proctored)'];
        for ($i = 4; count($names) < $count; $i++) {
            $names[] = "Open Book Quiz #$i";
        }
        foreach ($names as $name) {
            $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'name' => $name]);
            if ($bank === 'both') {
                $this->add_half_and_half($quiz, $name, $sharedcontextid, $random);
                $quizzes[] = $quiz;
                continue;
            }
            $contextid = match ($bank) {
                'own' => \context_module::instance($quiz->cmid)->id,
                'borrowed' => \context_module::instance($quizzes ? $quizzes[0]->cmid : $quiz->cmid)->id,
                'mixed' => $quizzes ? \context_module::instance($quiz->cmid)->id : $sharedcontextid,
                default => $sharedcontextid,
            };
            $category = $generator->create_question_category(['contextid' => $contextid, 'name' => $name]);
            for ($i = 1; $i <= self::PER_QUIZ; $i++) {
                $question = $generator->create_question(
                    'truefalse',
                    null,
                    ['category' => $category->id, 'name' => "$name Q$i", 'questiontext' => "$name question $i"]
                );
                if (!$random) {
                    quiz_add_quiz_question($question->id, $quiz);
                }
            }
            if ($random) {
                \mod_quiz\quiz_settings::create($quiz->id)->get_structure()->add_random_questions(0, self::PER_QUIZ, [
                    'filter' => ['category' => ['jointype' => 1, 'values' => [$category->id],
                        'filteroptions' => ['includesubcategories' => false]]],
                ]);
            }
            $quizzes[] = $quiz;
        }
        return [$course, $quizzes];
    }

    /**
     * Give a quiz half its questions from the shared bank and half from its own bank.
     *
     * @param \stdClass $quiz
     * @param string $name
     * @param int $sharedcontextid
     * @param bool $random
     */
    private function add_half_and_half(\stdClass $quiz, string $name, int $sharedcontextid, bool $random): void {
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $half = intdiv(self::PER_QUIZ, 2);
        foreach (['shared' => $sharedcontextid, 'own' => \context_module::instance($quiz->cmid)->id] as $where => $contextid) {
            $category = $generator->create_question_category(['contextid' => $contextid, 'name' => "$name ($where)"]);
            for ($i = 1; $i <= $half; $i++) {
                $question = $generator->create_question(
                    'truefalse',
                    null,
                    ['category' => $category->id, 'name' => "$name $where Q$i", 'questiontext' => "$name $where question $i"]
                );
                if (!$random) {
                    quiz_add_quiz_question($question->id, $quiz);
                }
            }
            if ($random) {
                \mod_quiz\quiz_settings::create($quiz->id)->get_structure()->add_random_questions(0, $half, [
                    'filter' => ['category' => ['jointype' => 1, 'values' => [$category->id],
                        'filteroptions' => ['includesubcategories' => false]]],
                ]);
            }
        }
    }

    /**
     * Quizzes made by duplicating the first one and editing the copies' questions.
     *
     * @param \stdClass $course
     * @param bool $random
     * @return array The quizzes.
     */
    private function create_cloned_quizzes(\stdClass $course, bool $random): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $first = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'name' => 'Open Book Quiz#2']);
        $category = $generator->create_question_category(
            ['contextid' => \context_module::instance($first->cmid)->id, 'name' => 'Open Book Quiz#2']
        );
        for ($i = 1; $i <= self::PER_QUIZ; $i++) {
            $question = $generator->create_question(
                'truefalse',
                null,
                ['category' => $category->id, 'name' => "Q$i", 'questiontext' => "Open Book Quiz#2 question $i"]
            );
            if (!$random) {
                quiz_add_quiz_question($question->id, $first);
            }
        }
        if ($random) {
            \mod_quiz\quiz_settings::create($first->id)->get_structure()->add_random_questions(0, self::PER_QUIZ, [
                'filter' => ['category' => ['jointype' => 1, 'values' => [$category->id],
                    'filteroptions' => ['includesubcategories' => false]]],
            ]);
        }

        $quizzes = [$first];
        foreach (['Open Book Quiz #3', 'Test#1 (Remotely Proctored)'] as $name) {
            if (method_exists('\\core_courseformat\\local\\cmactions', 'duplicate')) {
                $newcm = (new \core_courseformat\local\cmactions($course))->duplicate((int) $first->cmid);
            } else {
                $newcm = duplicate_module($course, get_fast_modinfo($course->id)->get_cm($first->cmid));
            }
            $DB->set_field('quiz', 'name', $name, ['id' => $newcm->instance]);
            $contextid = \context_module::instance($newcm->id)->id;
            // Edit the copy's questions, as a teacher writing the next quiz would.
            $questions = $DB->get_records_sql(
                "SELECT q.id, q.name FROM {question} q
                   JOIN {question_versions} qv ON qv.questionid = q.id
                   JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                   JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                  WHERE qc.contextid = ?",
                [$contextid]
            );
            foreach ($questions as $question) {
                $DB->set_field('question', 'questiontext', "$name question " . substr($question->name, 1), ['id' => $question->id]);
                \question_bank::notify_question_edited($question->id);
            }
            $copy = $DB->get_record('quiz', ['id' => $newcm->instance]);
            $copy->cmid = $newcm->id;
            $quizzes[] = $copy;
        }
        rebuild_course_cache($course->id, true);
        return $quizzes;
    }

    /**
     * What a copied quiz uses: its slots, and the questions they reach inside and outside the course.
     *
     * @param int $cmid
     * @param int $courseid The course it was imported into.
     * @return array slots, inside (questions it can use in the course), outside (slots pointing elsewhere)
     */
    private function usage(int $cmid, int $courseid): array {
        global $DB;
        $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
        $quizcontext = \context_module::instance($cmid);
        $course = \context_course::instance($courseid);
        $params = ['course' => $course->id, 'path' => $course->path . '/%', 'quizctx' => $quizcontext->id];

        $fixed = $DB->get_records_sql(
            "SELECT qr.id, qr.questionbankentryid, x.id AS contextid, x.path
               FROM {question_references} qr
               JOIN {question_bank_entries} qbe ON qbe.id = qr.questionbankentryid
               JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
               JOIN {context} x ON x.id = qc.contextid
              WHERE qr.usingcontextid = :quizctx AND qr.component = 'mod_quiz' AND qr.questionarea = 'slot'",
            $params
        );
        $sets = $DB->get_records(
            'question_set_references',
            ['usingcontextid' => $quizcontext->id, 'component' => 'mod_quiz', 'questionarea' => 'slot']
        );

        $questions = 0;
        $outside = 0;
        foreach ($fixed as $ref) {
            $in = $ref->contextid == $course->id || strpos($ref->path, $course->path . '/') === 0;
            $outside += $in ? 0 : 1;
            $questions += $in ? 1 : 0;
        }
        $pools = [];
        foreach ($sets as $set) {
            $filter = json_decode($set->filtercondition, true);
            $categoryid = (int) ($filter['filter']['category']['values'][0] ?? 0);
            $context = $DB->get_record_sql(
                "SELECT x.id, x.path FROM {question_categories} qc JOIN {context} x ON x.id = qc.contextid WHERE qc.id = ?",
                [$categoryid]
            );
            $in = $context && ($context->id == $course->id || strpos($context->path, $course->path . '/') === 0)
                && $set->questionscontextid == $context->id;
            if (!$in) {
                $outside++;
                continue;
            }
            $pools[$categoryid] = $DB->count_records('question_bank_entries', ['questioncategoryid' => $categoryid]);
        }
        $questions += array_sum($pools);

        return [
            'slots' => $DB->count_records('quiz_slots', ['quizid' => $cm->instance]),
            'questions' => $questions,
            'outside' => $outside,
        ];
    }

    /**
     * Importing three quizzes in one job gives each copy all its questions, inside the course, and
     * the same result as importing them one by one.
     *
     * @dataProvider sources_provider
     * @param string $bank
     * @param bool $random
     * @param string $mode
     * @param bool $groups
     */
    public function test_import_several_quizzes_in_one_job(string $bank, bool $random, string $mode, bool $groups): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $userid = (int) get_admin()->id;
        [, $quizzes] = $this->create_template($bank, $random);

        // All three in one job, as the scheduled task runs them.
        $together = $this->getDataGenerator()->create_course();
        $importer = new importer((int) $together->id, $userid, $mode);
        $results = [];
        foreach ($quizzes as $quiz) {
            $results[] = $importer->import_quiz((int) $quiz->cmid, false, $groups ? $quiz->name : null);
        }

        // One by one, each with its own importer, as when imported separately.
        $alone = $this->getDataGenerator()->create_course();
        $single = [];
        foreach ($quizzes as $quiz) {
            $single[] = (new importer((int) $alone->id, $userid, $mode))
                ->import_quiz((int) $quiz->cmid, false, $groups ? $quiz->name : null);
        }

        foreach ($quizzes as $i => $quiz) {
            $usage = $this->usage($results[$i]->cmid, (int) $together->id);
            $this->assertSame(self::PER_QUIZ, $usage['slots'], "$quiz->name: slots");
            $this->assertSame(0, $usage['outside'], "$quiz->name: slots pointing outside the course");
            $this->assertSame(self::PER_QUIZ, $usage['questions'], "$quiz->name: questions the copy can use");
            $this->assertEquals(self::PER_QUIZ, $results[$i]->questions, "$quiz->name: questions reported");
            $this->assertEquals($single[$i]->questions, $results[$i]->questions, "$quiz->name: same as one by one");
            $this->assertSame(self::usage($single[$i]->cmid, (int) $alone->id), $usage, "$quiz->name: same as one by one");
        }

        // Every quiz is imported the same way: no question bank activity is ever added (Moodle 5.x),
        // and each copy's questions are in its own bank.
        if (class_exists('\core_question\local\bank\question_bank_helper')) {
            foreach ([$together, $alone] as $course) {
                $banks = $DB->count_records_sql(
                    "SELECT COUNT(1) FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module AND m.name = 'qbank'
                      WHERE cm.course = ? AND cm.deletioninprogress = 0",
                    [$course->id]
                );
                $this->assertSame(0, $banks, 'question banks in the course');
            }
            foreach ($results as $result) {
                $this->assertSame(
                    self::PER_QUIZ,
                    $DB->count_records_sql(
                        "SELECT COUNT(1) FROM {question_bank_entries} qbe
                       JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                      WHERE qc.contextid = ?",
                        [\context_module::instance($result->cmid)->id]
                    ),
                    "$result->name: questions in its own bank"
                );
            }
        }

        // Every question the copies hold is in the course once: no stray copies left behind.
        $context = \context_course::instance($together->id);
        $entries = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {question_bank_entries} qbe
               JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
               JOIN {context} x ON x.id = qc.contextid
              WHERE x.id = ? OR x.path LIKE ?",
            [$context->id, $context->path . '/%']
        );
        $this->assertSame(3 * self::PER_QUIZ, $entries, 'questions in the course');
    }

    /**
     * Sixteen quizzes in one job, as in the import that failed in production: the first quiz uses a
     * shared bank, the others their own banks, some fixed and some random.
     */
    public function test_sixteen_quizzes_in_one_job(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        // Twelve quizzes with fixed questions, and four drawing at random from both kinds of bank.
        [, $fixed] = $this->create_template('mixed', false, 12);
        [, $random] = $this->create_template('both', true, 4);
        $quizzes = array_merge($fixed, $random);
        $target = $this->getDataGenerator()->create_course();
        $importer = new importer((int) $target->id, (int) get_admin()->id, importer::MODE_EXACT);
        foreach ($quizzes as $quiz) {
            $result = $importer->import_quiz((int) $quiz->cmid, false, $quiz->name);
            $usage = $this->usage($result->cmid, (int) $target->id);
            $this->assertSame(0, $usage['outside'], "$quiz->name: slots pointing outside the course");
            $this->assertSame(self::PER_QUIZ, $usage['questions'], "$quiz->name: questions the copy can use");
            $this->assertEquals(self::PER_QUIZ, $result->questions, "$quiz->name: questions reported");
        }
        $this->assertEquals(16, $DB->count_records('quiz', ['course' => $target->id]));
    }

    /**
     * A copy that ends up without its questions is reported as not imported, and removed, instead
     * of being left in the course as if it had worked.
     */
    public function test_incomplete_copy_fails_and_is_removed(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $quizzes] = $this->create_template('shared', false);
        $target = $this->getDataGenerator()->create_course();

        // An importer that loses the copy's questions, as the production import did.
        $importer = new class ((int) $target->id, (int) get_admin()->id, importer::MODE_EXACT) extends importer {
            /**
             * Import as usual, then delete the questions the copy uses.
             *
             * @param \stdClass $sourcecm
             * @param int $sourcecontextid
             * @param array $sourceslots
             * @param \stdClass $plan
             * @param int $newcmid
             * @param string $group
             * @param array $warnings
             * @return \stdClass
             */
            protected function import_flat(
                \stdClass $sourcecm,
                int $sourcecontextid,
                array $sourceslots,
                \stdClass $plan,
                int $newcmid,
                string $group,
                array $warnings
            ): \stdClass {
                global $DB;
                $result = parent::import_flat($sourcecm, $sourcecontextid, $sourceslots, $plan, $newcmid, $group, $warnings);
                $entries = $DB->get_fieldset_select(
                    'question_references',
                    'questionbankentryid',
                    'usingcontextid = ?',
                    [\context_module::instance($newcmid)->id]
                );
                foreach ($entries as $entryid) {
                    $DB->delete_records('question_bank_entries', ['id' => $entryid]);
                }
                return $result;
            }
        };

        try {
            $importer->import_quiz((int) $quizzes[0]->cmid, false, $quizzes[0]->name);
            $this->fail('An incomplete copy must not be reported as imported.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_incomplete', $e->errorcode);
            $this->assertStringContainsString((string) self::PER_QUIZ, $e->getMessage());
        }
        $this->assertFalse($DB->record_exists_sql(
            "SELECT 1 FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
              WHERE cm.course = ? AND cm.deletioninprogress = 0",
            [$target->id]
        ), 'the broken copy is removed');

        // The next quiz of the same job is imported as usual.
        $result = $importer->import_quiz((int) $quizzes[1]->cmid);
        $this->assertSame(self::PER_QUIZ, $this->usage($result->cmid, (int) $target->id)['questions']);
    }
}
