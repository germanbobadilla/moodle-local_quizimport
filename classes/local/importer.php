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

namespace local_quizimport\local;

use context_course;
use context_module;
use question_bank;

/**
 * Imports quizzes from one course into another, with exactly the questions and categories the
 * chosen mode asks for.
 *
 * Each quiz is copied with Moodle's own backup and restore (as "Duplicate" does), which copies
 * questions of every type with their files. What a quiz backup carries differs by version: 4.5
 * takes the whole course question bank, 5.x takes the quiz's own bank whole and only the used
 * questions from shared banks. So after the restore the copy is trimmed and completed:
 *
 * 0. Localise: questions the copy still uses from outside the target course (5.x keeps pointing at
 *    shared question banks; 4.5 at system or category banks) are copied into a bank of the target
 *    course, with their category path, and the copy's slots are repointed to them.
 *    Reuse: questions and random categories already in the target course are used instead of the
 *    restored copies, so nothing already there is imported twice. A "separate copy" skips this
 *    and puts everything under a new category instead.
 * 1. Map each source category the quiz uses to its copy, through the slots of both quizzes.
 * 2. Complete: categories that must come whole (random slots, and every category in "all" mode)
 *    get any question that the backup left out, copied through Moodle XML.
 * 3. Trim: questions created by this restore that the mode doesn't ask for are deleted, then the
 *    categories (and, in 5.x, question banks) the restore created and left empty.
 *
 * Only rows created after the import started, in the target course, are ever deleted.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class importer {

    /** Bring the questions the quiz uses, plus whole categories for random slots. */
    public const MODE_EXACT = 'exact';

    /** Bring every question in each category the quiz uses. */
    public const MODE_ALL = 'all';

    /** @var \stdClass The course the quizzes are imported into. */
    protected \stdClass $course;

    /** @var int */
    protected int $userid;

    /** @var string self::MODE_EXACT or self::MODE_ALL */
    protected string $mode;

    /** @var array<int, int> Source category id => its copy in the target course (localised). */
    protected array $local = [];

    /** @var array<int, int> Source bank context id => target bank context id. */
    protected array $banks = [];

    /** @var bool Importing a separate copy: copy every question, under a new category. */
    protected bool $separate = false;

    /** @var string Name of the new category for a separate copy. */
    protected string $freshname = '';

    /** @var array<int, int> Bank context id => the separate copy's new category there. */
    protected array $freshroots = [];

    /** @var \stdClass|null Ids above which rows were created by the current import. */
    protected ?\stdClass $since = null;

    /**
     * Set up an import into one course.
     *
     * @param int $courseid The course to import into.
     * @param int $userid Who imports. Backup and restore check this user's capabilities.
     * @param string $mode self::MODE_EXACT or self::MODE_ALL
     */
    public function __construct(int $courseid, int $userid, string $mode) {
        if (!in_array($mode, [self::MODE_EXACT, self::MODE_ALL], true)) {
            throw new \coding_exception('Unknown import mode: ' . $mode);
        }
        $this->course = get_course($courseid);
        $this->userid = $userid;
        $this->mode = $mode;
    }

    /**
     * Import one quiz.
     *
     * @param int $sourcecmid The quiz's course module id in the source course.
     * @param bool $separate Import it as a separate copy: every question is copied, under a new
     *     category named after the quiz, even when the course has it already.
     * @return \stdClass name, sourcecmid, cmid (the new quiz), categories, questions, reused
     *     (questions already in the course that the copy uses), added (copied through XML),
     *     removed (left out after the restore), separate, warnings (string[])
     */
    public function import_quiz(int $sourcecmid, bool $separate = false): \stdClass {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');

        $sourcecm = get_coursemodule_from_id('quiz', $sourcecmid, 0, false, MUST_EXIST);
        $sourcecontext = context_module::instance($sourcecm->id);
        $plan = quiz_inspector::plan($sourcecontext->id, $this->mode);
        $sourceslots = quiz_inspector::slots($sourcecontext->id);

        // Anything above these ids was created by this import.
        $this->since = $since = (object) [
            'category' => (int) $DB->get_field_sql('SELECT MAX(id) FROM {question_categories}'),
            'entry' => (int) $DB->get_field_sql('SELECT MAX(id) FROM {question_bank_entries}'),
            'cm' => (int) $DB->get_field_sql('SELECT MAX(id) FROM {course_modules}'),
        ];

        $this->separate = $separate;
        $this->local = [];
        $this->freshroots = [];
        $this->freshname = get_string('separatecategory', 'local_quizimport', (object) [
            'name' => $sourcecm->name,
            'date' => userdate(time(), get_string('strftimedatefullshort', 'langconfig')),
        ]);

        $warnings = [];
        $newcmid = $this->copy_activity($sourcecm->id, $sourcecontext->id, $warnings);
        $quizcontextid = context_module::instance($newcmid)->id;
        $added = $this->localise($quizcontextid, $warnings);
        if (!$separate) {
            $this->reuse_existing($quizcontextid);
        }
        $targetslots = quiz_inspector::slots(context_module::instance($newcmid)->id);

        // 1. Map source categories to their copies, and note the entries fixed slots point at.
        $map = [];
        $keepentries = [];
        foreach ($sourceslots['fixed'] as $slot => $fixed) {
            if (isset($targetslots['fixed'][$slot])) {
                $copy = $targetslots['fixed'][$slot];
                $map[(int) $fixed->categoryid] = (int) $copy->categoryid;
                $keepentries[(int) $copy->entryid] = true;
            }
        }
        foreach ($sourceslots['random'] as $slot => $random) {
            if (isset($targetslots['random'][$slot])) {
                $map[$random->categoryid] = $targetslots['random'][$slot]->categoryid;
            }
        }
        foreach ($plan->complete as $categoryid) {
            if (!$this->map_category($categoryid, $map)) {
                $warnings[] = get_string('warning_categorynotmapped', 'local_quizimport',
                    format_string($DB->get_field('question_categories', 'name', ['id' => $categoryid])));
            }
        }

        // 2. Complete the categories that come whole.
        $completetargets = [];
        foreach ($plan->complete as $categoryid) {
            if (isset($map[$categoryid])) {
                $completetargets[$map[$categoryid]] = true;
                $added += $this->complete_category($categoryid, $map[$categoryid], $warnings);
            }
        }

        // 3. Trim what the restore created and the mode doesn't ask for.
        $contextids = $this->course_contextids();
        [$ctxsql, $ctxparams] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED);
        $newentries = $DB->get_records_sql(
            "SELECT qbe.id, qbe.questioncategoryid
               FROM {question_bank_entries} qbe
               JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
              WHERE qbe.id > :since AND qc.contextid $ctxsql",
            ['since' => $since->entry] + $ctxparams
        );
        // A category that comes whole keeps its new questions, except duplicates of one already in
        // it: the restore can add the source's questions into a category an earlier import made.
        $seen = [];
        foreach (array_keys($completetargets) as $categoryid) {
            foreach ($this->questions_in($categoryid, false) as $question) {
                $entryid = (int) $DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $question->id]);
                if ($entryid <= $since->entry) {
                    $seen[$categoryid][self::question_key($question)] = true;
                }
            }
        }
        $removed = 0;
        foreach ($newentries as $entry) {
            $categoryid = (int) $entry->questioncategoryid;
            if (isset($keepentries[(int) $entry->id])) {
                continue;
            }
            if (isset($completetargets[$categoryid])) {
                $latest = $DB->get_record_sql(
                    "SELECT q.qtype, q.name, q.questiontext
                       FROM {question} q
                       JOIN {question_versions} qv ON qv.questionid = q.id
                      WHERE qv.questionbankentryid = ?
                   ORDER BY qv.version DESC",
                    [$entry->id], IGNORE_MULTIPLE);
                $key = $latest ? self::question_key($latest) : '';
                if (!isset($seen[$categoryid][$key])) {
                    $seen[$categoryid][$key] = true;
                    continue;
                }
            }
            $this->delete_entry((int) $entry->id);
            $removed++;
        }
        $this->delete_empty_categories($since->category, $contextids, array_values($map));
        $this->delete_empty_question_banks($since->cm);
        if ($separate) {
            $this->gather_under_fresh_roots($contextids, $quizcontextid);
        }

        // Slots may now point at other questions: recompute the quiz's total marks.
        $quizid = (int) $DB->get_field('course_modules', 'instance', ['id' => $newcmid]);
        \mod_quiz\quiz_settings::create($quizid)->get_grade_calculator()->recompute_quiz_sumgrades();

        // What the copy holds now, and how many of its slots use what the course already had.
        $finalslots = quiz_inspector::slots($quizcontextid);
        $reused = count(array_filter($finalslots['fixed'], fn($f) => $f->entryid <= $since->entry))
            + count(array_filter($finalslots['random'], fn($r) => $r->categoryid <= $since->category));
        $categories = array_unique(array_values($map));
        $questions = count(array_filter(array_keys($keepentries), function($id) use ($DB, $completetargets) {
            $categoryid = (int) $DB->get_field('question_bank_entries', 'questioncategoryid', ['id' => $id]);
            return !isset($completetargets[$categoryid]);
        }));
        if ($completetargets) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($completetargets));
            $questions += $DB->count_records_select('question_bank_entries', "questioncategoryid $insql", $params);
        }

        return (object) [
            'name' => format_string($sourcecm->name),
            'sourcecmid' => (int) $sourcecm->id,
            'cmid' => $newcmid,
            'categories' => count($categories),
            'questions' => $questions,
            'reused' => $reused,
            'separate' => $separate,
            'added' => $added,
            'removed' => $removed,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /**
     * Copy the quiz into the target course with backup and restore, without user data.
     *
     * @param int $cmid
     * @param int $contextid The quiz's context, to find its copy among the restored activities.
     * @param string[] $warnings Restore precheck warnings are added here.
     * @return int The new course module id.
     */
    protected function copy_activity(int $cmid, int $contextid, array &$warnings): int {
        global $CFG;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        require_once($CFG->libdir . '/filelib.php');

        $bc = new \backup_controller(\backup::TYPE_1ACTIVITY, $cmid, \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO, \backup::MODE_IMPORT, $this->userid);
        $backupid = $bc->get_backupid();
        $basepath = $bc->get_plan()->get_basepath();
        $bc->execute_plan();
        $bc->destroy();

        $rc = new \restore_controller($backupid, $this->course->id, \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT, $this->userid, \backup::TARGET_CURRENT_ADDING);
        try {
            if (!$rc->execute_precheck()) {
                $results = $rc->get_precheck_results();
                if (!empty($results['errors'])) {
                    throw new \moodle_exception('error_restore', 'local_quizimport', '', implode(' ', $results['errors']));
                }
                $warnings = array_merge($warnings, $results['warnings'] ?? []);
            }
            $rc->execute_plan();

            $newcmid = 0;
            foreach ($rc->get_plan()->get_tasks() as $task) {
                if ($task instanceof \restore_activity_task && $task->get_old_contextid() == $contextid) {
                    $newcmid = (int) $task->get_moduleid();
                }
            }
        } finally {
            $rc->destroy();
            if (empty($CFG->keeptempdirectoriesonbackup)) {
                fulldelete($basepath);
            }
        }
        if (!$newcmid) {
            throw new \moodle_exception('error_restore', 'local_quizimport', '', '');
        }
        return $newcmid;
    }

    /**
     * Find or create the copy of a source category, below the copy of its parent. Used for the
     * subcategories of a random slot, which the slots alone don't map.
     *
     * @param int $categoryid Source category.
     * @param array $map source category id => target category id, extended in place.
     * @return bool False when no ancestor of the category is mapped.
     */
    protected function map_category(int $categoryid, array &$map): bool {
        global $DB;
        if (isset($map[$categoryid])) {
            return true;
        }
        $source = $DB->get_record('question_categories', ['id' => $categoryid], '*', MUST_EXIST);
        if (!$source->parent || !$this->map_category((int) $source->parent, $map)) {
            return false;
        }
        $parent = $DB->get_record('question_categories', ['id' => $map[$source->parent]], '*', MUST_EXIST);
        $copy = $DB->get_record('question_categories', ['parent' => $parent->id, 'stamp' => $source->stamp])
            ?: $DB->get_record('question_categories', ['parent' => $parent->id, 'name' => $source->name], '*', IGNORE_MULTIPLE);
        if (!$copy) {
            $copy = (object) [
                'name' => $source->name,
                'info' => $source->info,
                'infoformat' => $source->infoformat,
                'contextid' => $parent->contextid,
                'parent' => $parent->id,
                'sortorder' => $source->sortorder,
            ];
            $copy = $this->create_category($copy, $source->stamp);
        }
        $map[$categoryid] = (int) $copy->id;
        return true;
    }

    /**
     * Insert a category, keeping the source's stamp when the context doesn't have it yet (as
     * restore does), so later imports recognise it.
     *
     * @param \stdClass $category name, info, infoformat, contextid, parent, sortorder
     * @param string $stamp The source category's stamp.
     * @return \stdClass The category with its id.
     */
    protected function create_category(\stdClass $category, string $stamp): \stdClass {
        global $DB;
        $taken = $DB->record_exists('question_categories', ['contextid' => $category->contextid, 'stamp' => $stamp]);
        $category->stamp = $taken ? make_unique_id_code() : $stamp;
        $category->id = $DB->insert_record('question_categories', $category);
        \core\event\question_category_created::create_from_question_category_instance($category)->trigger();
        return $category;
    }

    /**
     * Step 0: copy into the target course what the copied quiz still uses from elsewhere, and
     * repoint its slots. Fixed slots get their question; random slots get their category (which
     * is completed later, like any category a random slot draws from).
     *
     * @param int $quizcontextid The copied quiz.
     * @param string[] $warnings
     * @return int How many questions were copied.
     */
    protected function localise(int $quizcontextid, array &$warnings): int {
        global $DB;
        $contextids = $this->course_contextids();
        $copied = 0;

        // Fixed slots, grouped by the category their question is in.
        $refs = $DB->get_records_sql(
            "SELECT qr.id, qr.version, qr.questionbankentryid, qbe.questioncategoryid, qc.contextid
               FROM {question_references} qr
               JOIN {question_bank_entries} qbe ON qbe.id = qr.questionbankentryid
               JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
              WHERE qr.usingcontextid = :contextid AND qr.component = 'mod_quiz' AND qr.questionarea = 'slot'",
            ['contextid' => $quizcontextid]
        );
        // A separate copy also copies what the restore matched to questions already in the course.
        $bycategory = [];
        foreach ($refs as $ref) {
            $outside = !in_array((int) $ref->contextid, $contextids);
            $existing = $this->separate && (int) $ref->questionbankentryid <= $this->since->entry;
            if ($outside || $existing) {
                $bycategory[(int) $ref->questioncategoryid][] = $ref;
            }
        }
        foreach ($bycategory as $sourcecatid => $catrefs) {
            $targetcatid = $this->local_category($sourcecatid);
            [$entries, $count] = $this->copy_entries($sourcecatid, $targetcatid,
                array_unique(array_map(fn($r) => (int) $r->questionbankentryid, $catrefs)), $warnings);
            $copied += $count;
            foreach ($catrefs as $ref) {
                if (isset($entries[(int) $ref->questionbankentryid])) {
                    // Version numbers belong to the source entry; the copy always uses its latest.
                    $DB->update_record('question_references', (object) [
                        'id' => $ref->id,
                        'questionbankentryid' => $entries[(int) $ref->questionbankentryid],
                        'version' => null,
                    ]);
                }
            }
        }

        // Random slots.
        $sets = $DB->get_records('question_set_references',
            ['usingcontextid' => $quizcontextid, 'component' => 'mod_quiz', 'questionarea' => 'slot']);
        foreach ($sets as $set) {
            [$sourcecatid] = quiz_inspector::parse_filter($set->filtercondition);
            $category = $sourcecatid ? $DB->get_record('question_categories', ['id' => $sourcecatid]) : null;
            $inside = $category && in_array((int) $category->contextid, $contextids);
            $existing = $category && $this->separate && (int) $category->id <= $this->since->category;
            if (!$category || ($inside && !$existing)) {
                continue;
            }
            $targetcatid = $this->local_category($sourcecatid);
            $targetctx = (int) $DB->get_field('question_categories', 'contextid', ['id' => $targetcatid]);
            $filter = json_decode($set->filtercondition, true);
            if (!isset($filter['filter'])) {
                $filter = \core_question\question_reference_manager::convert_legacy_set_reference_filter_condition($filter);
            }
            $filter['filter']['category']['values'] = [$targetcatid];
            $filter['cat'] = "{$targetcatid},{$targetctx}";
            $DB->update_record('question_set_references', (object) [
                'id' => $set->id,
                'questionscontextid' => $targetctx,
                'filtercondition' => json_encode($filter),
            ]);
        }
        return $copied;
    }

    /**
     * The copy, in the target course, of a category from another course's (or the site's) bank:
     * found or created with the same path below the bank's top.
     *
     * @param int $sourceid
     * @return int Target category id.
     */
    protected function local_category(int $sourceid): int {
        global $DB;
        if (isset($this->local[$sourceid])) {
            return $this->local[$sourceid];
        }
        $source = $DB->get_record('question_categories', ['id' => $sourceid], '*', MUST_EXIST);
        $bankcontextid = $this->local_bank((int) $source->contextid);
        if (!$source->parent) {
            return $this->local[$sourceid] = $this->separate
                ? $this->fresh_root($bankcontextid)
                : (int) question_get_top_category($bankcontextid, true)->id;
        }
        $parentid = $this->local_category((int) $source->parent);
        $copy = $this->separate ? null
            : ($DB->get_record('question_categories', ['parent' => $parentid, 'stamp' => $source->stamp])
            ?: $DB->get_record('question_categories', ['parent' => $parentid, 'name' => $source->name], '*', IGNORE_MULTIPLE));
        if (!$copy) {
            $copy = $this->create_category((object) [
                'name' => $source->name,
                'info' => $source->info,
                'infoformat' => $source->infoformat,
                'contextid' => $bankcontextid,
                'parent' => $parentid,
                'sortorder' => $source->sortorder,
            ], $source->stamp);
        }
        return $this->local[$sourceid] = (int) $copy->id;
    }

    /**
     * The bank in the target course that receives questions from a bank outside it. In 5.x, a
     * question bank activity named like the source bank (reused by later imports); in 4.5, the
     * course's own bank.
     *
     * @param int $sourcecontextid
     * @return int Target bank context id.
     */
    protected function local_bank(int $sourcecontextid): int {
        global $DB;
        if (isset($this->banks[$sourcecontextid])) {
            return $this->banks[$sourcecontextid];
        }
        if (in_array($sourcecontextid, $this->course_contextids())) {
            // A separate copy of questions already in this course: keep them in the same bank.
            return $this->banks[$sourcecontextid] = $sourcecontextid;
        }
        if (!$DB->record_exists('modules', ['name' => 'qbank'])) {
            return $this->banks[$sourcecontextid] = context_course::instance($this->course->id)->id;
        }
        $source = \context::instance_by_id($sourcecontextid);
        $name = $source instanceof context_module
            ? $DB->get_field('qbank', 'name', ['id' => get_coursemodule_from_id('qbank', $source->instanceid)->instance])
            : get_string('importedquestions', 'local_quizimport');
        $name = \core_text::substr($name, 0, \core_question\local\bank\question_bank_helper::BANK_NAME_MAX_LENGTH);
        // Read the database, not the course cache: a bank made earlier in this process (another
        // quiz of the same import) may not be in it yet.
        $existing = $DB->get_records_sql(
            "SELECT cm.id
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module AND m.name = 'qbank'
               JOIN {qbank} b ON b.id = cm.instance
              WHERE cm.course = :course AND cm.deletioninprogress = 0 AND b.name = :name
           ORDER BY cm.id",
            ['course' => $this->course->id, 'name' => $name], 0, 1);
        if ($existing) {
            return $this->banks[$sourcecontextid] = context_module::instance(reset($existing)->id)->id;
        }
        $cm = \core_question\local\bank\question_bank_helper::create_default_open_instance($this->course, $name);
        return $this->banks[$sourcecontextid] = $cm->context->id;
    }

    /**
     * Copy given entries of a source category into a target category, reusing questions already
     * there.
     *
     * @param int $sourceid
     * @param int $targetid
     * @param int[] $entryids Source question bank entry ids.
     * @param string[] $warnings
     * @return array{0: array<int, int>, 1: int} source entry id => target entry id, and how many
     *     questions were copied.
     */
    protected function copy_entries(int $sourceid, int $targetid, array $entryids, array &$warnings): array {
        global $DB;
        $present = [];
        foreach ($this->questions_in($targetid, false) as $question) {
            $entry = (int) $DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $question->id]);
            $present[$question->stamp] = $entry;
            $present[self::question_key($question)] = $entry;
        }
        $map = [];
        $missing = [];
        foreach ($this->questions_in($sourceid, true) as $question) {
            $entry = (int) $DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $question->id]);
            if (!in_array($entry, $entryids)) {
                continue;
            }
            $found = $present[$question->stamp] ?? $present[self::question_key($question)] ?? null;
            if ($found) {
                $map[$entry] = $found;
            } else {
                $missing[$entry] = $question;
            }
        }
        if (!$missing) {
            return [$map, 0];
        }
        $taken = $DB->get_fieldset_select('question_bank_entries', 'idnumber',
            'questioncategoryid = ? AND idnumber IS NOT NULL', [$targetid]);
        foreach ($missing as $question) {
            if ($question->idnumber !== null && in_array($question->idnumber, $taken)) {
                $question->idnumber = null;
            }
        }
        $newids = xml_copier::copy(array_values($missing), $targetid, $this->course);
        if ($newids === null || count($newids) !== count($missing)) {
            $warnings[] = get_string('warning_xmlcopy', 'local_quizimport',
                format_string($DB->get_field('question_categories', 'name', ['id' => $sourceid])));
        }
        // The import keeps the export's order.
        foreach (array_keys($missing) as $i => $sourceentry) {
            if (isset($newids[$i])) {
                $map[$sourceentry] = (int) $DB->get_field('question_versions', 'questionbankentryid',
                    ['questionid' => $newids[$i]]);
            }
        }
        return [$map, count($newids ?? [])];
    }

    /**
     * Copy into the target category any question of the source category it doesn't have yet.
     *
     * A question counts as present when a version with the same stamp is there (restore keeps
     * stamps), or one with the same type, name and text (for copies made through XML).
     *
     * @param int $sourceid
     * @param int $targetid
     * @param string[] $warnings
     * @return int How many questions were copied.
     */
    protected function complete_category(int $sourceid, int $targetid, array &$warnings): int {
        global $DB;
        $present = [];
        foreach ($this->questions_in($targetid, false) as $question) {
            $present[$question->stamp] = true;
            $present[self::question_key($question)] = true;
        }
        $missing = array_filter($this->questions_in($sourceid, true),
            fn($q) => !isset($present[$q->stamp]) && !isset($present[self::question_key($q)]));
        if (!$missing) {
            return 0;
        }

        // An idnumber must be unique within a category; drop the ones already taken there.
        $taken = $DB->get_fieldset_select('question_bank_entries', 'idnumber',
            'questioncategoryid = ? AND idnumber IS NOT NULL', [$targetid]);
        foreach ($missing as $question) {
            if ($question->idnumber !== null && in_array($question->idnumber, $taken)) {
                $question->idnumber = null;
            }
        }

        $copied = xml_copier::copy(array_values($missing), $targetid, $this->course);
        if ($copied === null) {
            $warnings[] = get_string('warning_xmlcopy', 'local_quizimport',
                format_string($DB->get_field('question_categories', 'name', ['id' => $sourceid])));
        }
        return count($copied ?? []);
    }

    /**
     * The questions in one category, with their options loaded for export.
     *
     * @param int $categoryid
     * @param bool $latestonly Only the latest version of each question, skipping hidden ones.
     * @return \stdClass[]
     */
    protected function questions_in(int $categoryid, bool $latestonly): array {
        global $DB;
        $sql = "SELECT q.*, qv.status, qbe.idnumber, qbe.questioncategoryid AS category, qc.contextid
                  FROM {question} q
                  JOIN {question_versions} qv ON qv.questionid = q.id
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                 WHERE qc.id = :categoryid AND q.parent = 0";
        if ($latestonly) {
            $sql .= " AND qv.status <> :hidden
                      AND qv.version = (SELECT MAX(v2.version) FROM {question_versions} v2
                                         WHERE v2.questionbankentryid = qv.questionbankentryid)";
        }
        $questions = $DB->get_records_sql($sql, [
            'categoryid' => $categoryid,
            'hidden' => \core_question\local\bank\question_version_status::QUESTION_STATUS_HIDDEN,
        ]);
        if ($latestonly) {
            foreach ($questions as $question) {
                $question->export_process = true;
                question_bank::get_qtype($question->qtype, false)->get_question_options($question);
            }
        }
        return $questions;
    }

    /**
     * Type, name and text: how a question is recognised when its stamp changed.
     *
     * @param \stdClass $question
     * @return string
     */
    protected static function question_key(\stdClass $question): string {
        return quiz_inspector::question_key($question);
    }

    /**
     * Point the copy at questions and random categories the course already had, instead of the
     * ones the restore just created; trimming then removes the unused copies.
     *
     * A question matches by stamp (same origin) or by type, name and text. A random slot's
     * category matches an existing one with the same stamp, or the same name and at least one
     * question in common; questions it lacks are added later, when the category is completed.
     *
     * @param int $quizcontextid The copied quiz.
     */
    protected function reuse_existing(int $quizcontextid): void {
        global $DB;
        [$ctxsql, $ctxparams] = $DB->get_in_or_equal($this->shared_contextids(), SQL_PARAMS_NAMED);
        $rows = $DB->get_recordset_sql(
            "SELECT q.id, q.stamp, q.qtype, q.name, q.questiontext, qbe.id AS entryid, qbe.questioncategoryid
               FROM {question} q
               JOIN {question_versions} qv ON qv.questionid = q.id
               JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
               JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
              WHERE qc.contextid $ctxsql AND qbe.id <= :since AND q.parent = 0",
            ['since' => $this->since->entry] + $ctxparams
        );
        $byquestion = [];
        $bycategory = [];
        foreach ($rows as $row) {
            $key = self::question_key($row);
            $byquestion[$row->stamp] = (int) $row->entryid;
            $byquestion[$key] = (int) $row->entryid;
            $bycategory[(int) $row->questioncategoryid][$key] = true;
        }
        $rows->close();
        if (!$byquestion) {
            return;
        }

        $refs = $DB->get_records_sql(
            "SELECT qr.id, qr.questionbankentryid
               FROM {question_references} qr
              WHERE qr.usingcontextid = :contextid AND qr.component = 'mod_quiz' AND qr.questionarea = 'slot'
                    AND qr.questionbankentryid > :since",
            ['contextid' => $quizcontextid, 'since' => $this->since->entry]
        );
        foreach ($refs as $ref) {
            $latest = $DB->get_record_sql(
                "SELECT q.stamp, q.qtype, q.name, q.questiontext
                   FROM {question} q
                   JOIN {question_versions} qv ON qv.questionid = q.id
                  WHERE qv.questionbankentryid = ?
               ORDER BY qv.version DESC",
                [$ref->questionbankentryid], IGNORE_MULTIPLE
            );
            $match = $latest ? ($byquestion[$latest->stamp] ?? $byquestion[self::question_key($latest)] ?? null) : null;
            if ($match) {
                $DB->update_record('question_references',
                    (object) ['id' => $ref->id, 'questionbankentryid' => $match, 'version' => null]);
            }
        }

        $sets = $DB->get_records('question_set_references',
            ['usingcontextid' => $quizcontextid, 'component' => 'mod_quiz', 'questionarea' => 'slot']);
        foreach ($sets as $set) {
            [$categoryid] = quiz_inspector::parse_filter($set->filtercondition);
            $category = $categoryid ? $DB->get_record('question_categories', ['id' => $categoryid]) : null;
            if (!$category || $category->id <= $this->since->category) {
                continue;
            }
            $keys = array_map([self::class, 'question_key'], $this->questions_in((int) $category->id, false));
            $match = null;
            $candidates = $DB->get_records_select('question_categories',
                "id <= :since AND contextid $ctxsql AND (stamp = :stamp OR name = :name)",
                ['since' => $this->since->category, 'stamp' => $category->stamp, 'name' => $category->name] + $ctxparams);
            foreach ($candidates as $candidate) {
                $shared = count(array_intersect_key(array_flip($keys), $bycategory[(int) $candidate->id] ?? []));
                if ($candidate->stamp === $category->stamp || $shared > 0) {
                    $match = $candidate;
                    break;
                }
            }
            if ($match) {
                $filter = json_decode($set->filtercondition, true);
                $filter['filter']['category']['values'] = [(int) $match->id];
                $filter['cat'] = "{$match->id},{$match->contextid}";
                $DB->update_record('question_set_references', (object) [
                    'id' => $set->id,
                    'questionscontextid' => $match->contextid,
                    'filtercondition' => json_encode($filter),
                ]);
            }
        }
    }

    /**
     * The new category a separate copy puts its questions under, in one bank: created once,
     * below the bank's top category.
     *
     * @param int $contextid
     * @return int Category id.
     */
    protected function fresh_root(int $contextid): int {
        global $DB;
        // Trimming deletes it if it ended up empty; make it again when something needs it.
        $cached = $this->freshroots[$contextid] ?? null;
        if ($cached && !$DB->record_exists('question_categories', ['id' => $cached])) {
            unset($this->freshroots[$contextid]);
        }
        if (!isset($this->freshroots[$contextid])) {
            $top = question_get_top_category($contextid, true);
            $this->freshroots[$contextid] = (int) $this->create_category((object) [
                'name' => \core_text::substr($this->freshname, 0, 255),
                'info' => '',
                'infoformat' => FORMAT_HTML,
                'contextid' => $contextid,
                'parent' => $top->id,
                'sortorder' => 999,
            ], make_unique_id_code())->id;
        }
        return $this->freshroots[$contextid];
    }

    /**
     * Separate copy: move the categories this import created at the top of a bank under the
     * copy's new category, so everything it brought sits together. The copied quiz's own bank
     * (5.x) belongs to that quiz alone and stays as it is.
     *
     * @param int[] $contextids The target course's contexts.
     * @param int $quizcontextid The copied quiz.
     */
    protected function gather_under_fresh_roots(array $contextids, int $quizcontextid): void {
        global $DB;
        [$ctxsql, $ctxparams] = $DB->get_in_or_equal(array_diff($contextids, [$quizcontextid]), SQL_PARAMS_NAMED);
        $new = $DB->get_records_sql(
            "SELECT qc.id, qc.contextid
               FROM {question_categories} qc
               JOIN {question_categories} parent ON parent.id = qc.parent AND parent.parent = 0
              WHERE qc.id > :since AND qc.contextid $ctxsql",
            ['since' => $this->since->category] + $ctxparams
        );
        foreach ($new as $category) {
            if (!in_array((int) $category->id, $this->freshroots)) {
                $root = $this->fresh_root((int) $category->contextid);
                $DB->set_field('question_categories', 'parent', $root, ['id' => $category->id]);
            }
        }
    }

    /**
     * Delete every version of a question bank entry the import created.
     *
     * @param int $entryid
     */
    protected function delete_entry(int $entryid): void {
        global $DB;
        $questionids = $DB->get_fieldset_select('question_versions', 'questionid', 'questionbankentryid = ?', [$entryid]);
        foreach ($questionids as $questionid) {
            question_delete_question($questionid);
        }
    }

    /**
     * Delete the categories this import created that ended up empty and unused, deepest first.
     * Top categories and the copies the quiz uses (with their parents) are kept.
     *
     * @param int $sincecategory Categories above this id were created by the import.
     * @param int[] $contextids The target course's contexts.
     * @param int[] $keep Target categories the quiz uses.
     */
    protected function delete_empty_categories(int $sincecategory, array $contextids, array $keep): void {
        global $DB;
        $keepall = [];
        foreach ($keep as $id) {
            $cat = $DB->get_record('question_categories', ['id' => $id]);
            while ($cat) {
                $keepall[(int) $cat->id] = true;
                $cat = $DB->get_record('question_categories', ['id' => $cat->parent]);
            }
        }
        [$ctxsql, $ctxparams] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED);
        do {
            $empty = $DB->get_records_sql(
                "SELECT qc.*
                   FROM {question_categories} qc
                  WHERE qc.id > :since AND qc.parent <> 0 AND qc.contextid $ctxsql
                        AND NOT EXISTS (SELECT 1 FROM {question_bank_entries} qbe WHERE qbe.questioncategoryid = qc.id)
                        AND NOT EXISTS (SELECT 1 FROM {question_categories} child WHERE child.parent = qc.id)",
                ['since' => $sincecategory] + $ctxparams
            );
            $empty = array_filter($empty, fn($cat) => !isset($keepall[(int) $cat->id]));
            foreach ($empty as $category) {
                $DB->delete_records('question_categories', ['id' => $category->id]);
                \core\event\question_category_deleted::create_from_question_category_instance($category)->trigger();
            }
        } while ($empty);
    }

    /**
     * Moodle 5.x only: delete question banks (mod_qbank) the restore created that hold no questions.
     *
     * @param int $sincecm Course modules above this id were created by the import.
     */
    protected function delete_empty_question_banks(int $sincecm): void {
        global $CFG, $DB;
        if (!$DB->record_exists('modules', ['name' => 'qbank'])) {
            return;
        }
        require_once($CFG->dirroot . '/course/lib.php');
        $banks = $DB->get_records_sql(
            "SELECT cm.id
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module AND m.name = 'qbank'
              WHERE cm.course = :course AND cm.id > :since",
            ['course' => $this->course->id, 'since' => $sincecm]
        );
        foreach ($banks as $bank) {
            $contextid = context_module::instance($bank->id)->id;
            $hasquestions = $DB->record_exists_sql(
                "SELECT 1
                   FROM {question_bank_entries} qbe
                   JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                  WHERE qc.contextid = ?",
                [$contextid]
            );
            if (!$hasquestions) {
                course_delete_module($bank->id);
            }
        }
    }

    /**
     * The target course's banks that other quizzes may use: the course bank (4.5) and question
     * bank activities (5.x). A quiz's own bank (5.x) belongs to that quiz alone.
     *
     * @return int[]
     */
    protected function shared_contextids(): array {
        global $DB;
        $ids = [context_course::instance($this->course->id)->id];
        if (!defined('FEATURE_PUBLISHES_QUESTIONS')) {
            // Moodle 4.5: the course bank is the only shared one in a course.
            return $ids;
        }
        // From the database, not the course cache (see local_bank()).
        $cms = $DB->get_records_sql(
            "SELECT cm.id, m.name AS modname
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module
              WHERE cm.course = ? AND cm.deletioninprogress = 0",
            [$this->course->id]);
        foreach ($cms as $cm) {
            if (plugin_supports('mod', $cm->modname, FEATURE_PUBLISHES_QUESTIONS, false)) {
                $ids[] = context_module::instance($cm->id)->id;
            }
        }
        return $ids;
    }

    /**
     * The target course's context and its activities' contexts: where restored questions land.
     *
     * @return int[]
     */
    protected function course_contextids(): array {
        global $DB;
        $course = context_course::instance($this->course->id);
        $ids = $DB->get_fieldset_select('context', 'id', 'path LIKE ?', [$course->path . '/%']);
        $ids[] = $course->id;
        return array_map('intval', $ids);
    }
}
