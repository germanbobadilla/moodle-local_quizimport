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

use local_quizimport\task\import_quizzes;

/**
 * Background imports: queue them, run them, estimate how long they take, and tell the teacher
 * when they're done.
 *
 * Time estimates come from the imports already finished on this site (seconds per question, after
 * a fixed cost per quiz), so they follow the server's real speed. Until there are enough, a
 * default rate is used.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class jobs {
    /** Statuses. */
    public const QUEUED = 'queued';
    /** @var string */
    public const RUNNING = 'running';
    /** @var string */
    public const DONE = 'done';
    /** @var string */
    public const FAILED = 'failed';

    /** Seconds per quiz for backup and restore, whatever its size. */
    public const SECONDS_PER_QUIZ = 4;

    /** Seconds per question until the site has finished imports to learn from. */
    public const DEFAULT_SECONDS_PER_QUESTION = 0.25;

    /** Background tasks start on the next cron run, which is at most this far away. */
    public const CRON_WAIT = 60;

    /**
     * Queue an import.
     *
     * @param int $courseid Target course.
     * @param int $sourcecourseid
     * @param int $userid Who imports; the task runs as this user.
     * @param string $mode importer::MODE_EXACT or importer::MODE_ALL
     * @param int[] $cmids Source quizzes.
     * @param \stdClass $total quiz_inspector::total() for these quizzes in this mode.
     * @param int[] $separate The cmids to import as separate copies (they're already in the course).
     * @param int|null $runasid Run backup and restore as this user instead (role-based access).
     * @param array $groups cmid => name of the new category its categories go into ("Whole categories").
     * @return \stdClass The job, with its id.
     */
    public static function queue(
        int $courseid,
        int $sourcecourseid,
        int $userid,
        string $mode,
        array $cmids,
        \stdClass $total,
        array $separate = [],
        ?int $runasid = null,
        array $groups = []
    ): \stdClass {
        global $DB;
        $job = (object) [
            'courseid' => $courseid,
            'sourcecourseid' => $sourcecourseid,
            'userid' => $userid,
            'mode' => $mode,
            'cmids' => json_encode(array_values(array_map('intval', $cmids))),
            'separate' => json_encode(array_values(array_map('intval', $separate))),
            'runasid' => $runasid,
            'groupnames' => $groups ? json_encode($groups) : null,
            'questions' => $total->questions,
            'categories' => $total->categories,
            'estimate' => self::estimate(count($cmids), $total->questions),
            'status' => self::QUEUED,
            'timecreated' => time(),
        ];
        $job->id = $DB->insert_record('local_quizimport_jobs', $job);

        $task = new import_quizzes();
        $task->set_custom_data(['jobid' => $job->id]);
        $task->set_userid($runasid ?: $userid);
        \core\task\manager::queue_adhoc_task($task);
        return $job;
    }

    /**
     * Run a queued import. Called by the background task.
     *
     * @param int $jobid
     * @return bool False when another import into the same course is running; try again later.
     */
    public static function run(int $jobid): bool {
        global $DB;
        $job = $DB->get_record('local_quizimport_jobs', ['id' => $jobid]);
        if (!$job || $job->status !== self::QUEUED) {
            return true;
        }

        // One import per course at a time: each import only cleans up what it created, which it
        // tells apart by id, so two at once in the same course could take each other's questions.
        $lock = \core\lock\lock_config::get_lock_factory('local_quizimport')->get_lock('course' . $job->courseid, 5);
        if (!$lock) {
            return false;
        }
        try {
            // Keep the start time on $job too: it is saved again, whole, when the import finishes.
            $job->status = self::RUNNING;
            $job->timestarted = time();
            $DB->update_record('local_quizimport_jobs', (object) [
                'id' => $job->id, 'status' => $job->status, 'timestarted' => $job->timestarted,
            ]);

            $results = [];
            $cmids = json_decode($job->cmids, true);
            $separate = json_decode((string) $job->separate, true) ?: [];
            $groups = json_decode((string) ($job->groupnames ?? ''), true) ?: [];
            try {
                $importer = new importer($job->courseid, $job->runasid ?: $job->userid, $job->mode);
                foreach ($cmids as $cmid) {
                    try {
                        $results[] = $importer->import_quiz($cmid, in_array($cmid, $separate), $groups[$cmid] ?? null);
                    } catch (\Throwable $e) {
                        $name = $DB->get_field_sql(
                            "SELECT q.name FROM {quiz} q JOIN {course_modules} cm ON cm.instance = q.id WHERE cm.id = ?",
                            [$cmid]
                        ) ?: (string) $cmid;
                        $results[] = (object) ['name' => format_string($name), 'error' => $e->getMessage()];
                    }
                }
            } catch (\Throwable $e) {
                // The target course is gone, or similar: nothing was imported.
                $results[] = (object) ['name' => '', 'error' => $e->getMessage()];
            }

            $done = array_filter($results, fn($r) => !isset($r->error));
            $job->status = $done ? self::DONE : self::FAILED;
            $job->results = json_encode($results);
            $job->timefinished = time();
            $DB->update_record('local_quizimport_jobs', $job);
        } finally {
            $lock->release();
        }

        if ($done && $DB->record_exists('course', ['id' => $job->courseid])) {
            \local_quizimport\event\quizzes_imported::create([
                'context' => \context_course::instance($job->courseid),
                'userid' => $job->userid,
                'other' => [
                    'sourcecourseid' => $job->sourcecourseid,
                    'mode' => $job->mode,
                    'cmids' => $cmids,
                    'newcmids' => array_values(array_map(fn($r) => $r->cmid, $done)),
                ],
            ])->trigger();
        }
        self::notify($job, $results);
        return true;
    }

    /**
     * Expected running time of an import, in seconds.
     *
     * @param int $quizzes
     * @param int $questions
     * @return int
     */
    public static function estimate(int $quizzes, int $questions): int {
        return (int) ceil($quizzes * self::SECONDS_PER_QUIZ + $questions * self::seconds_per_question());
    }

    /**
     * Seconds per question, learnt from the last finished imports that brought questions.
     *
     * @return float
     */
    public static function seconds_per_question(): float {
        global $DB;
        $recent = $DB->get_records_select(
            'local_quizimport_jobs',
            "status = :done AND questions > 0 AND timestarted IS NOT NULL AND timefinished IS NOT NULL",
            ['done' => self::DONE],
            'timefinished DESC',
            'id, cmids, questions, timestarted, timefinished',
            0,
            20
        );
        $seconds = 0;
        $questions = 0;
        foreach ($recent as $job) {
            $fixed = count(json_decode($job->cmids, true)) * self::SECONDS_PER_QUIZ;
            $seconds += max(0, $job->timefinished - $job->timestarted - $fixed);
            $questions += $job->questions;
        }
        if ($questions < 50) {
            return self::DEFAULT_SECONDS_PER_QUESTION;
        }
        return min(5, max(0.02, $seconds / $questions));
    }

    /**
     * Seconds until a job should finish: the wait for cron and for earlier imports into the same
     * course, then its own estimate. For a running job, what's left of its estimate.
     *
     * @param \stdClass $job
     * @return int|null Null when the job is finished.
     */
    public static function time_left(\stdClass $job): ?int {
        global $DB;
        if ($job->status === self::RUNNING) {
            return max(0, $job->timestarted + $job->estimate - time());
        }
        if ($job->status !== self::QUEUED) {
            return null;
        }
        $ahead = $DB->get_records_select(
            'local_quizimport_jobs',
            "courseid = :courseid AND status IN ('queued', 'running') AND id < :id",
            ['courseid' => $job->courseid, 'id' => $job->id]
        );
        $wait = self::CRON_WAIT;
        foreach ($ahead as $other) {
            $wait += self::time_left($other) ?? 0;
        }
        return $wait + $job->estimate;
    }

    /**
     * "less than a minute", "about 1 minute", "about 12 minutes".
     *
     * @param int $seconds
     * @return string
     */
    public static function format_duration(int $seconds): string {
        if ($seconds < 60) {
            return get_string('time_lessthanminute', 'local_quizimport');
        }
        $minutes = (int) round($seconds / 60);
        return $minutes === 1
            ? get_string('time_oneminute', 'local_quizimport')
            : get_string('time_minutes', 'local_quizimport', $minutes);
    }

    /**
     * The latest imports into a course.
     *
     * @param int $courseid
     * @param int $limit
     * @return \stdClass[]
     */
    public static function for_course(int $courseid, int $limit = 10): array {
        global $DB;
        return $DB->get_records('local_quizimport_jobs', ['courseid' => $courseid], 'timecreated DESC, id DESC', '*', 0, $limit);
    }

    /**
     * Tell whoever started the import how it went.
     *
     * @param \stdClass $job
     * @param \stdClass[] $results From importer::import_quiz(), or with an error.
     */
    protected static function notify(\stdClass $job, array $results): void {
        global $DB;
        $user = \core_user::get_user($job->userid);
        if (!$user || $user->deleted) {
            return;
        }
        $course = $DB->get_record('course', ['id' => $job->courseid]);
        $coursename = $course ? format_string($course->fullname) : '';

        $lines = [];
        $questions = 0;
        foreach ($results as $result) {
            if (isset($result->error)) {
                $lines[] = get_string('importing_failed', 'local_quizimport', $result);
            } else {
                $lines[] = get_string('importing_quiz', 'local_quizimport', $result);
                $questions += $result->questions;
            }
        }
        $ok = $job->status === self::DONE;
        $a = (object) ['course' => $coursename, 'questions' => format_float($questions, 0)];

        $message = new \core\message\message();
        $message->component = 'local_quizimport';
        $message->name = 'importfinished';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = get_string($ok ? 'message_done_subject' : 'message_failed_subject', 'local_quizimport', $a);
        $intro = get_string($ok ? 'message_done' : 'message_failed', 'local_quizimport', $a);
        $message->fullmessage = $intro . "\n\n" . implode("\n", $lines);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = \html_writer::tag('p', s($intro)) . \html_writer::alist(array_map('s', $lines));
        $message->smallmessage = $intro;
        $message->notification = 1;
        if ($course) {
            $message->courseid = $course->id;
            $message->contexturl = (new \moodle_url('/local/quizimport/index.php', ['id' => $course->id]))->out(false);
            $message->contexturlname = get_string('importquizzes', 'local_quizimport');
        }
        message_send($message);
    }
}
