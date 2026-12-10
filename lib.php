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

/**
 * Library callbacks for the Quiz Import plugin.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add "Import quizzes" to the course's More menu for users who may import.
 *
 * @param navigation_node $navigation The course administration node.
 * @param stdClass $course
 * @param context $context The course context.
 */
function local_quizimport_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context): void {
    if (!local_quizimport_can_import($context)) {
        return;
    }
    $navigation->add(
        get_string('importquizzes', 'local_quizimport'),
        new moodle_url('/local/quizimport/index.php', ['id' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_quizimport',
        new pix_icon('i/import', '')
    );
}

/**
 * The course roles the site lets import quizzes (site setting), as role ids.
 *
 * @return int[] Empty when none are chosen: access then follows capabilities.
 */
function local_quizimport_roles(): array {
    return array_values(array_filter(array_map('intval', explode(',', (string) get_config('local_quizimport', 'roles')))));
}

/**
 * Whether the plugin is enabled and the user may import quizzes into, or from, this course.
 *
 * With roles chosen in the site settings, having one of them in the course is enough, whatever
 * the role's capabilities. Without, the user needs local/quizimport:import and Moodle's own
 * import capability.
 *
 * @param context $context A course context.
 * @param int|null $userid Defaults to the current user.
 * @return bool
 */
function local_quizimport_can_import(context $context, ?int $userid = null): bool {
    global $USER;
    $userid = $userid ?? (int) $USER->id;
    if (!get_config('local_quizimport', 'enabled')) {
        return false;
    }
    if (is_siteadmin($userid)) {
        return true;
    }
    if ($roles = local_quizimport_roles()) {
        $userroles = array_map(fn($ra) => (int) $ra->roleid, get_user_roles($context, $userid, true));
        return (bool) array_intersect($roles, $userroles);
    }
    return has_capability('local/quizimport:import', $context, $userid)
        && has_capability('moodle/restore:restoretargetimport', $context, $userid);
}

/**
 * Who backup and restore run as: the importer when they have Moodle's own permissions for it,
 * otherwise (access given by role, see local_quizimport_can_import()) the main site administrator.
 *
 * @param int $courseid Target course.
 * @param int $sourcecourseid
 * @param int $userid The importer.
 * @return int|null The user to run as, or null to run as the importer.
 */
function local_quizimport_run_as(int $courseid, int $sourcecourseid, int $userid): ?int {
    $target = context_course::instance($courseid);
    $source = context_course::instance($sourcecourseid);
    $allowed = has_all_capabilities(['moodle/restore:restoretargetimport', 'moodle/course:manageactivities',
            'moodle/question:add', 'moodle/question:managecategory'], $target, $userid)
        && has_capability('moodle/backup:backuptargetimport', $source, $userid);
    return $allowed ? null : (int) get_admin()->id;
}

/**
 * The site's pattern for numbered category names, e.g. "Week #". Always has one #.
 *
 * @return string
 */
function local_quizimport_group_pattern(): string {
    $pattern = trim((string) get_config('local_quizimport', 'grouppattern'));
    if ($pattern === '') {
        $pattern = get_string('grouppattern_default', 'local_quizimport');
    }
    return strpos($pattern, '#') === false ? $pattern . ' #' : $pattern;
}

/**
 * The first number not used yet by a category named with the pattern in this course: 3 when
 * "Week 1" and "Week 2" exist.
 *
 * @param int $courseid
 * @param string $pattern With one #.
 * @return int
 */
function local_quizimport_next_group_number(int $courseid, string $pattern): int {
    global $DB;
    $context = context_course::instance($courseid);
    $names = $DB->get_fieldset_sql(
        "SELECT qc.name
           FROM {question_categories} qc
           JOIN {context} ctx ON ctx.id = qc.contextid
          WHERE ctx.id = :ctx OR " . $DB->sql_like('ctx.path', ':path'),
        ['ctx' => $context->id, 'path' => $context->path . '/%']
    );
    [$before, $after] = array_pad(explode('#', $pattern, 2), 2, '');
    $regex = '/^' . preg_quote($before, '/') . '(\d+)' . preg_quote($after, '/') . '$/u';
    $max = 0;
    foreach ($names as $name) {
        if (preg_match($regex, $name, $m)) {
            $max = max($max, (int) $m[1]);
        }
    }
    return $max + 1;
}

/**
 * "New here? Read the step-by-step guide", shown on the import pages.
 *
 * @param int $courseid
 * @return string HTML
 */
function local_quizimport_guide_link(int $courseid): string {
    $link = html_writer::link(new moodle_url('/local/quizimport/guide.php', ['id' => $courseid]),
        get_string('guidelink', 'local_quizimport'), ['class' => 'local-quizimport-guidelink']);
    return html_writer::tag('p', get_string('guidenew', 'local_quizimport') . ' ' . $link);
}

/**
 * The latest imports into a course, with their status, time left or results.
 *
 * @param int $courseid
 * @return string HTML, empty when the course has no imports.
 */
function local_quizimport_jobs_table(int $courseid): string {
    global $DB, $OUTPUT;
    $jobs = \local_quizimport\local\jobs::for_course($courseid);
    if (!$jobs) {
        return '';
    }
    $modes = [
        \local_quizimport\local\importer::MODE_EXACT => get_string('mode_exact_short', 'local_quizimport'),
        \local_quizimport\local\importer::MODE_ALL => get_string('mode_all_short', 'local_quizimport'),
    ];
    $table = new html_table();
    $table->head = [
        get_string('when', 'local_quizimport'),
        get_string('sourcecourse', 'local_quizimport'),
        get_string('quizzes', 'local_quizimport'),
        get_string('status', 'local_quizimport'),
    ];
    $active = false;
    foreach ($jobs as $job) {
        $user = core_user::get_user($job->userid);
        $when = userdate($job->timecreated, get_string('strftimedatetimeshort', 'langconfig'))
            . html_writer::div($user ? fullname($user) : '', 'text-muted small');
        $source = $DB->get_record('course', ['id' => $job->sourcecourseid], 'id, fullname');
        $from = $source ? html_writer::link(new moodle_url('/course/view.php', ['id' => $source->id]),
            format_string($source->fullname)) : '';
        $quizzes = count(json_decode($job->cmids, true)) . html_writer::div($modes[$job->mode] ?? '', 'text-muted small');

        $left = \local_quizimport\local\jobs::time_left($job);
        $a = (object) [
            'time' => $left === null ? '' : \local_quizimport\local\jobs::format_duration($left),
            'questions' => format_float($job->questions, 0),
            'categories' => $job->categories,
        ];
        if ($left !== null) {
            $active = true;
            $status = html_writer::span(get_string('status_' . $job->status, 'local_quizimport'), 'badge bg-info text-dark')
                . html_writer::div(get_string('status_' . $job->status . '_detail', 'local_quizimport', $a), 'small');
        } else {
            $items = [];
            $questions = 0;
            foreach (json_decode((string) $job->results) ?: [] as $result) {
                if (isset($result->error)) {
                    $items[] = html_writer::span(s(get_string('importing_failed', 'local_quizimport', $result)), 'text-danger');
                    continue;
                }
                $questions += $result->questions;
                $item = html_writer::link(new moodle_url('/mod/quiz/edit.php', ['cmid' => $result->cmid]), s($result->name))
                    . ': ' . get_string(!empty($result->group) ? 'quizresult_group'
                        : (empty($result->separate) ? 'quizresult' : 'quizresult_separate'), 'local_quizimport', $result);
                if (!empty($result->warnings)) {
                    $item .= html_writer::alist(array_map('s', $result->warnings), ['class' => 'text-warning small']);
                }
                $items[] = $item;
            }
            $ok = $job->status === \local_quizimport\local\jobs::DONE;
            $a->questions = format_float($questions, 0);
            $status = html_writer::span(get_string('status_' . $job->status, 'local_quizimport'),
                'badge ' . ($ok ? 'bg-success' : 'bg-danger'));
            if ($ok) {
                $status .= html_writer::div(get_string('status_done_detail', 'local_quizimport', $a), 'small');
            }
            $status .= html_writer::alist($items, ['class' => 'small mb-0']);
        }
        $table->data[] = [$when, $from, $quizzes, $status];
    }

    $out = $OUTPUT->heading(get_string('recentimports', 'local_quizimport'), 3, 'mt-5')
        . html_writer::tag('p', get_string('recentimports_intro', 'local_quizimport'), ['class' => 'text-muted']);
    if ($active) {
        $out .= html_writer::tag('p', get_string('activehelp', 'local_quizimport') . ' '
            . html_writer::link(new moodle_url('/local/quizimport/index.php', ['id' => $courseid]),
                get_string('refresh', 'local_quizimport')));
    }
    return $out . html_writer::table($table);
}
