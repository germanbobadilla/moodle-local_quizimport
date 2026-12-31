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

namespace local_quizimport\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy Subsystem implementation for local_quizimport.
 *
 * Each import records who started it, in the context of the course it imports into. Deleting a
 * user's data deletes their import records; the imported quizzes belong to the course and stay.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the personal data stored by this plugin.
     *
     * @param collection $collection The initialised collection to add items to.
     * @return collection The updated collection.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_quizimport_jobs', [
            'userid' => 'privacy:metadata:jobs:userid',
            'courseid' => 'privacy:metadata:jobs:courseid',
            'sourcecourseid' => 'privacy:metadata:jobs:sourcecourseid',
            'status' => 'privacy:metadata:jobs:status',
            'timecreated' => 'privacy:metadata:jobs:timecreated',
        ], 'privacy:metadata:jobs');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        return $collection;
    }

    /**
     * The course contexts where the user started imports.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
               JOIN {local_quizimport_jobs} j ON j.courseid = ctx.instanceid AND ctx.contextlevel = :level
              WHERE j.userid = :userid",
            ['level' => CONTEXT_COURSE, 'userid' => $userid]
        );
        return $contextlist;
    }

    /**
     * The users who started imports into a course.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_course) {
            $userlist->add_from_sql(
                'userid',
                "SELECT userid FROM {local_quizimport_jobs} WHERE courseid = :courseid",
                ['courseid' => $context->instanceid]
            );
        }
    }

    /**
     * Export the user's import records.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_course) {
                continue;
            }
            $jobs = $DB->get_records('local_quizimport_jobs', ['userid' => $userid, 'courseid' => $context->instanceid]);
            $data = array_map(fn($job) => (object) [
                'sourcecourseid' => $job->sourcecourseid,
                'mode' => $job->mode,
                'questions' => $job->questions,
                'status' => $job->status,
                'timecreated' => transform::datetime($job->timecreated),
            ], array_values($jobs));
            if ($data) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_quizimport')],
                    (object) ['imports' => $data]
                );
            }
        }
    }

    /**
     * Delete every import record for a course.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context instanceof \context_course) {
            $DB->delete_records('local_quizimport_jobs', ['courseid' => $context->instanceid]);
        }
    }

    /**
     * Delete the user's import records in the approved contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_course) {
                $DB->delete_records('local_quizimport_jobs', ['userid' => $userid, 'courseid' => $context->instanceid]);
            }
        }
    }

    /**
     * Delete several users' import records in one course.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if (!$context instanceof \context_course || !$userlist->get_userids()) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        $DB->delete_records_select(
            'local_quizimport_jobs',
            "courseid = :courseid AND userid $insql",
            ['courseid' => $context->instanceid] + $params
        );
    }
}
