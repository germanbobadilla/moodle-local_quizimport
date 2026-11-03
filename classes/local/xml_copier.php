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
 * Copies questions into a category through Moodle XML, the format of the question bank's own
 * export and import. Files embedded in the questions travel inside the XML.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class xml_copier {

    /**
     * Copy questions into a category.
     *
     * @param \stdClass[] $questions Latest versions, with options loaded for export (category and
     *     contextid set), as importer::questions_in() returns them.
     * @param int $categoryid Target category.
     * @param \stdClass $course The target course.
     * @return int[]|null The new question ids, in the order given, or null if the copy failed.
     */
    public static function copy(array $questions, int $categoryid, \stdClass $course): ?array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/question/format.php');
        require_once($CFG->dirroot . '/question/format/xml/format.php');

        $export = new \qformat_xml();
        $export->setQuestions($questions);
        $export->setCourse($course);
        $export->setCattofile(false);
        $export->setContexttofile(false);
        if (!$export->exportpreprocess()) {
            return null;
        }
        // Capabilities were checked by the backup of the source quiz.
        $xml = $export->exportprocess(false);
        if ($xml === false || $xml === '') {
            return null;
        }

        $file = make_request_directory() . '/questions.xml';
        file_put_contents($file, $xml);

        $category = $DB->get_record('question_categories', ['id' => $categoryid], '*', MUST_EXIST);
        $import = new \qformat_xml();
        $import->setCategory($category);
        $import->setContexts([\context::instance_by_id($category->contextid)]);
        $import->setCourse($course);
        $import->setFilename($file);
        $import->setRealfilename('questions.xml');
        $import->setMatchgrades('nearest');
        $import->setCatfromfile(false);
        $import->setContextfromfile(false);
        $import->setStoponerror(true);

        // The import prints its progress; keep it off the page.
        ob_start();
        try {
            $ok = $import->importpreprocess() && $import->importprocess() && $import->importpostprocess();
        } finally {
            ob_end_clean();
        }
        return $ok ? array_map('intval', $import->questionids) : null;
    }
}
