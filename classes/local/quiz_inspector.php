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

/**
 * Reads which questions a quiz uses, slot by slot, and works out what an import must bring.
 *
 * A slot either points at one question (a question reference) or draws a random question from
 * a category (a question set reference). The tables are the same in Moodle 4.5 and 5.x.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_inspector {
    /**
     * The quiz's slots, by slot number.
     *
     * @param int $quizcontextid The quiz's module context id.
     * @return array{fixed: array<int, \stdClass>, random: array<int, \stdClass>} fixed slots carry
     *     entryid and categoryid; random slots carry categoryid and includesubcategories.
     */
    public static function slots(int $quizcontextid): array {
        global $DB;

        $fixed = $DB->get_records_sql(
            "SELECT s.slot, qr.questionbankentryid AS entryid, qbe.questioncategoryid AS categoryid
               FROM {question_references} qr
               JOIN {quiz_slots} s ON s.id = qr.itemid
               JOIN {question_bank_entries} qbe ON qbe.id = qr.questionbankentryid
              WHERE qr.usingcontextid = :contextid
                    AND qr.component = 'mod_quiz'
                    AND qr.questionarea = 'slot'",
            ['contextid' => $quizcontextid]
        );

        $random = [];
        $sets = $DB->get_records_sql(
            "SELECT s.slot, qsr.filtercondition
               FROM {question_set_references} qsr
               JOIN {quiz_slots} s ON s.id = qsr.itemid
              WHERE qsr.usingcontextid = :contextid
                    AND qsr.component = 'mod_quiz'
                    AND qsr.questionarea = 'slot'",
            ['contextid' => $quizcontextid]
        );
        foreach ($sets as $set) {
            [$categoryid, $subcategories] = self::parse_filter($set->filtercondition);
            if ($categoryid) {
                $random[(int) $set->slot] = (object) [
                    'slot' => (int) $set->slot,
                    'categoryid' => $categoryid,
                    'includesubcategories' => $subcategories,
                ];
            }
        }

        return ['fixed' => $fixed, 'random' => $random];
    }

    /**
     * The category and "include subcategories" flag of a random slot's filter. Reads the current
     * format (Moodle 4.3+) and the older one, in case a quiz was never re-saved.
     *
     * @param string|null $json question_set_references.filtercondition
     * @return array{0: int, 1: bool}
     */
    public static function parse_filter(?string $json): array {
        $filter = json_decode((string) $json, true) ?: [];
        if (isset($filter['filter']['category']['values'][0])) {
            $category = $filter['filter']['category'];
            return [(int) $category['values'][0], !empty($category['filteroptions']['includesubcategories'])];
        }
        if (isset($filter['questioncategoryid'])) {
            return [(int) $filter['questioncategoryid'], !empty($filter['includingsubcategories'])];
        }
        return [0, false];
    }

    /**
     * A category and all the categories below it.
     *
     * @param int $categoryid
     * @return int[]
     */
    public static function with_descendants(int $categoryid): array {
        global $DB;
        $ids = [$categoryid];
        $queue = [$categoryid];
        while ($queue) {
            [$insql, $params] = $DB->get_in_or_equal($queue);
            $queue = $DB->get_fieldset_select('question_categories', 'id', "parent $insql", $params);
            $ids = array_merge($ids, $queue);
        }
        return array_map('intval', array_unique($ids));
    }

    /**
     * What an import of this quiz brings, in the given mode.
     *
     * - Categories in "complete" get every question: the ones random slots draw from (with their
     *   subcategories when the slot includes them), and in "all" mode every category the quiz uses.
     * - "entries" are the single questions fixed slots use in the other categories.
     *
     * @param int $quizcontextid
     * @param string $mode importer::MODE_EXACT or importer::MODE_ALL
     * @return \stdClass complete (int[] category ids), entries (int[] question bank entry ids),
     *     fixedslots, randomslots, categories (all category ids touched), questions (how many come)
     */
    public static function plan(int $quizcontextid, string $mode): \stdClass {
        global $DB;
        $slots = self::slots($quizcontextid);

        $complete = [];
        foreach ($slots['random'] as $random) {
            $ids = $random->includesubcategories ? self::with_descendants($random->categoryid) : [$random->categoryid];
            $complete = array_merge($complete, $ids);
        }
        $entries = [];
        $fixedcategories = [];
        foreach ($slots['fixed'] as $fixed) {
            $fixedcategories[(int) $fixed->entryid] = (int) $fixed->categoryid;
            if ($mode === importer::MODE_ALL) {
                $complete[] = (int) $fixed->categoryid;
            } else {
                $entries[(int) $fixed->entryid] = (int) $fixed->categoryid;
            }
        }
        $complete = array_values(array_unique($complete));
        // A question already covered by a complete category is not counted twice.
        $entries = array_keys(array_filter($entries, fn($categoryid) => !in_array($categoryid, $complete)));

        $questions = count($entries) + self::count_questions($complete);
        $categories = array_unique(array_merge($complete, array_map(fn($f) => (int) $f->categoryid, $slots['fixed'])));

        return (object) [
            'complete' => $complete,
            'entries' => $entries,
            'entrycategories' => array_map(fn($id) => $fixedcategories[$id], $entries),
            'fixedslots' => count($slots['fixed']),
            'randomslots' => count($slots['random']),
            'categories' => array_values($categories),
            'questions' => $questions,
        ];
    }

    /**
     * SQL condition, on an alias "qbe" for question_bank_entries, for entries that are questions in
     * their own right. The parts of a cloze (embedded answers) question have entries of their own
     * in Moodle 4.x, but they belong to their question: never count, compare or delete them alone.
     */
    public const TOP_LEVEL = "EXISTS (SELECT 1 FROM {question_versions} tlv JOIN {question} tlq ON tlq.id = tlv.questionid
                                 WHERE tlv.questionbankentryid = qbe.id AND tlq.parent = 0)";

    /**
     * How many questions (not cloze parts) are in some categories.
     *
     * @param int[] $categoryids
     * @return int
     */
    public static function count_questions(array $categoryids): int {
        global $DB;
        if (!$categoryids) {
            return 0;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_values(array_unique($categoryids)));
        return $DB->count_records_sql(
            "SELECT COUNT(1) FROM {question_bank_entries} qbe WHERE qbe.questioncategoryid $insql AND " . self::TOP_LEVEL,
            $params
        );
    }

    /**
     * Type, name and text: how a question is recognised when its stamp changed (copies made
     * through XML get a new stamp).
     *
     * @param \stdClass $question With qtype, name, questiontext.
     * @return string
     */
    public static function question_key(\stdClass $question): string {
        return 'key:' . sha1($question->qtype . '|' . trim($question->name) . '|' . trim(strip_tags($question->questiontext)));
    }

    /**
     * Keys that are equal only for questions that are the same to a student: type, name, text,
     * feedback, answers and display settings (such as the numbering of the choices). A question
     * brought by a Common Cartridge has the same name and text as its source, but other settings.
     *
     * @param \stdClass[] $questions With id, qtype, name, questiontext, generalfeedback.
     * @return string[] Question id => key.
     */
    public static function exact_keys(array $questions): array {
        global $DB;
        $clean = fn($text) => trim(preg_replace('/\s+/u', ' ', strip_tags((string) $text)));
        $parts = [];
        $bytype = [];
        foreach ($questions as $question) {
            $id = (int) $question->id;
            $parts[$id] = [self::question_key($question), $clean($question->generalfeedback)];
            $bytype[$question->qtype][] = $id;
        }
        foreach ($bytype as $qtype => $ids) {
            if ($qtype === 'multichoice') {
                $extra = ['qtype_multichoice_options', 'single', 'shuffleanswers', 'answernumbering', 'showstandardinstruction'];
                $idcolumn = 'questionid';
            } else {
                $type = \question_bank::get_qtype($qtype, false);
                $extra = $type->extra_question_fields();
                $idcolumn = $type->questionid_column_name();
            }
            foreach (array_chunk($ids, 1000) as $chunk) {
                if ($extra) {
                    $fields = array_slice($extra, 1);
                    $records = $DB->get_records_list($extra[0], $idcolumn, $chunk, '', "$idcolumn, " . implode(', ', $fields));
                    foreach ($records as $record) {
                        foreach ($fields as $field) {
                            $parts[(int) $record->$idcolumn][] = $field . '=' . $clean($record->$field);
                        }
                    }
                }
                $answers = $DB->get_recordset_list(
                    'question_answers',
                    'question',
                    $chunk,
                    'id',
                    'id, question, answer, fraction, feedback'
                );
                foreach ($answers as $answer) {
                    $parts[(int) $answer->question][] = $clean($answer->answer) . '|' . round((float) $answer->fraction, 5)
                        . '|' . $clean($answer->feedback);
                }
                $answers->close();
            }
        }
        return array_map(fn($part) => 'exact:' . sha1(json_encode($part)), $parts);
    }

    /**
     * What makes two quizzes "the same", whatever their names: the questions of their fixed slots
     * (by content and settings) and the categories their random slots draw from (by name).
     *
     * @param int $quizcontextid
     * @return string Empty for a quiz without questions.
     */
    public static function fingerprint(int $quizcontextid): string {
        global $DB;
        $slots = self::slots($quizcontextid);
        $questions = [];
        foreach ($slots['fixed'] as $fixed) {
            $question = $DB->get_record_sql(
                "SELECT q.id, q.qtype, q.name, q.questiontext, q.generalfeedback
                   FROM {question} q
                   JOIN {question_versions} qv ON qv.questionid = q.id
                  WHERE qv.questionbankentryid = ?
               ORDER BY qv.version DESC",
                [$fixed->entryid],
                IGNORE_MULTIPLE
            );
            if ($question) {
                $questions[] = $question;
            }
        }
        $parts = array_values(self::exact_keys($questions));
        foreach ($slots['random'] as $random) {
            $name = $DB->get_field('question_categories', 'name', ['id' => $random->categoryid]);
            $parts[] = 'random:' . trim((string) $name) . '|' . (int) $random->includesubcategories;
        }
        if (!$parts) {
            return '';
        }
        sort($parts);
        return sha1(implode("\n", $parts));
    }

    /**
     * Whether a quiz is already in the target course: imported before by this plugin, or a quiz
     * with the same questions under any name.
     *
     * @param \cm_info $source The quiz to import.
     * @param int $courseid The target course.
     * @param array|null $targets cmid => fingerprint of the target's quizzes; computed when null.
     * @return \cm_info|null The quiz already there.
     */
    public static function existing_copy(\cm_info $source, int $courseid, ?array &$targets = null): ?\cm_info {
        global $DB;
        $modinfo = get_fast_modinfo($courseid);
        // Keyed by course module id (get_instances_of() is keyed by quiz id).
        $quizzes = [];
        foreach ($modinfo->get_instances_of('quiz') as $cm) {
            if (!$cm->deletioninprogress) {
                $quizzes[$cm->id] = $cm;
            }
        }

        // Imported before: the results of finished imports name their source quiz.
        $jobs = $DB->get_records('local_quizimport_jobs', ['courseid' => $courseid, 'status' => jobs::DONE], '', 'id, results');
        foreach ($jobs as $job) {
            foreach (json_decode((string) $job->results) ?: [] as $result) {
                if (($result->sourcecmid ?? 0) == $source->id && isset($quizzes[$result->cmid ?? 0])) {
                    return $quizzes[$result->cmid];
                }
            }
        }

        // Same questions under any name.
        if ($targets === null) {
            $targets = [];
            foreach ($quizzes as $cm) {
                $targets[$cm->id] = self::fingerprint($cm->context->id);
            }
        }
        $fingerprint = self::fingerprint($source->context->id);
        if ($fingerprint !== '') {
            foreach ($targets as $cmid => $target) {
                if ($target === $fingerprint && isset($quizzes[$cmid])) {
                    return $quizzes[$cmid];
                }
            }
        }
        return null;
    }

    /**
     * How many questions and categories several quiz plans bring together. A category two quizzes
     * use is counted once, and so is a question that a complete category already brings.
     *
     * @param \stdClass[] $plans From plan().
     * @return \stdClass questions, categories
     */
    public static function total(array $plans): \stdClass {
        global $DB;
        $complete = [];
        $entries = [];
        $categories = [];
        foreach ($plans as $plan) {
            $complete += array_fill_keys($plan->complete, true);
            $entries += array_combine($plan->entries, $plan->entrycategories) ?: [];
            $categories += array_fill_keys($plan->categories, true);
        }
        $questions = count(array_filter($entries, fn($categoryid) => !isset($complete[$categoryid])))
            + self::count_questions(array_keys($complete));
        return (object) ['questions' => $questions, 'categories' => count($categories)];
    }

    /**
     * Questions per category, for the live total on the form.
     *
     * @param int[] $categoryids
     * @return array<int, int>
     */
    public static function category_sizes(array $categoryids): array {
        global $DB;
        if (!$categoryids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_values(array_unique($categoryids)));
        $sizes = array_fill_keys(array_unique($categoryids), 0);
        $rows = $DB->get_records_sql(
            "SELECT qbe.questioncategoryid, COUNT(1) AS n
               FROM {question_bank_entries} qbe
              WHERE qbe.questioncategoryid $insql AND " . self::TOP_LEVEL . "
           GROUP BY qbe.questioncategoryid",
            $params
        );
        foreach ($rows as $row) {
            $sizes[(int) $row->questioncategoryid] = (int) $row->n;
        }
        return $sizes;
    }
}
