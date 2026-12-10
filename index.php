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
 * Import quizzes into a course: choose a course, choose its quizzes and what to bring, import.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_quizimport\form\choose_course;
use local_quizimport\form\select_quizzes;
use local_quizimport\local\importer;
use local_quizimport\local\jobs;
use local_quizimport\local\quiz_inspector;

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$courseid = required_param('id', PARAM_INT);
$sourceid = optional_param('source', 0, PARAM_INT);

$course = get_course($courseid);
$context = context_course::instance($course->id);
require_login($course);
if (!local_quizimport_can_import($context)) {
    throw new required_capability_exception($context, 'local/quizimport:import', 'nopermissions', '');
}

$url = new moodle_url('/local/quizimport/index.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('importquizzes', 'local_quizimport') . ': ' . $course->shortname);
$PAGE->set_heading($course->fullname);
$courseurl = new moodle_url('/course/view.php', ['id' => $course->id]);

// The courses this user may import from, with at least one quiz: with roles chosen in the site
// settings, the courses where the user has one of them; otherwise Moodle's own import rule.
$sources = [];
if (!is_siteadmin() && ($roles = local_quizimport_roles())) {
    [$rolesql, $roleparams] = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED);
    $candidates = $DB->get_records_sql(
        "SELECT DISTINCT c.id, c.shortname, c.fullname
           FROM {course} c
           JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = :level
           JOIN {role_assignments} ra ON ra.contextid = ctx.id
          WHERE ra.userid = :userid AND ra.roleid $rolesql
       ORDER BY c.fullname",
        ['level' => CONTEXT_COURSE, 'userid' => $USER->id] + $roleparams
    );
} else {
    $candidates = get_user_capability_course('moodle/backup:backuptargetimport', $USER->id, true,
        'shortname, fullname', 'fullname ASC') ?: [];
}
$withquizzes = $DB->get_fieldset_sql(
    "SELECT DISTINCT cm.course
       FROM {course_modules} cm
       JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
      WHERE cm.deletioninprogress = 0"
);
foreach ($candidates as $candidate) {
    if ($candidate->id != $course->id && $candidate->id != SITEID && in_array($candidate->id, $withquizzes)) {
        $sources[$candidate->id] = format_string($candidate->fullname) . ' (' . format_string($candidate->shortname) . ')';
    }
}

// Step 1: choose the course.
if (!$sourceid || !isset($sources[$sourceid])) {
    $form = new choose_course($url, ['courses' => $sources]);
    $form->set_data(['id' => $course->id]);
    if ($form->is_cancelled()) {
        redirect($courseurl);
    }
    if ($data = $form->get_data()) {
        redirect(new moodle_url($url, ['source' => $data->source]));
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('importquizzes', 'local_quizimport'));
    echo html_writer::tag('p', get_string('intro', 'local_quizimport'));
    echo local_quizimport_guide_link($course->id);
    if ($sources) {
        $form->display();
    } else {
        echo $OUTPUT->notification(get_string('nosourcecourses', 'local_quizimport'), 'info');
        echo $OUTPUT->continue_button($courseurl);
    }
    echo local_quizimport_jobs_table($course->id);
    echo $OUTPUT->footer();
    exit;
}

// Step 2: choose the quizzes and what to bring.
$source = get_course($sourceid);
// What this user may do: bring whole categories, choose, rename, import copies, go over the limit.
$can = local_quizimport_permissions($context);
$defaultmode = local_quizimport_mode($can);
$largelimit = (int) get_config('local_quizimport', 'largeimport');

$quizzes = [];
$plans = [];
$targetfingerprints = null;
$modinfo = get_fast_modinfo($source);
foreach ($modinfo->get_instances_of('quiz') as $cm) {
    if ($cm->deletioninprogress) {
        continue;
    }
    $exact = quiz_inspector::plan($cm->context->id, importer::MODE_EXACT);
    $all = quiz_inspector::plan($cm->context->id, importer::MODE_ALL);
    $plans[$cm->id] = [importer::MODE_EXACT => $exact, importer::MODE_ALL => $all];
    $quizzes[$cm->id] = (object) [
        'name' => format_string($cm->name),
        'section' => get_section_name($source, $cm->sectionnum),
        'fixedslots' => $exact->fixedslots,
        'randomslots' => $exact->randomslots,
        'categories' => count($exact->categories),
        'exactquestions' => $exact->questions,
        'allquestions' => $all->questions,
        'existing' => null,
    ];
    if ($copy = quiz_inspector::existing_copy($cm, $course->id, $targetfingerprints)) {
        $quizzes[$cm->id]->existing = format_string($copy->name);
    }
}

// Each quiz's questions go in a category of its own: named after the quiz, or
// numbered from the site's pattern. Propose the next numbers not used yet in this course.
$groupnaming = get_config('local_quizimport', 'groupnaming') ?: importer::GROUP_QUIZNAME;
$grouppattern = local_quizimport_group_pattern();
$groupdefaults = [];
$next = local_quizimport_next_group_number($course->id, $grouppattern);
foreach ($quizzes as $cmid => $quiz) {
    $groupdefaults[$cmid] = $groupnaming === importer::GROUP_PATTERN
        ? str_replace('#', (string) $next++, $grouppattern)
        : $modinfo->get_cm($cmid)->name;
}

$formurl = new moodle_url($url, ['source' => $source->id]);
// The guided tour matches this page by its URL (pattern "?%source=%").
$PAGE->set_url($formurl);
$form = new select_quizzes($formurl, ['quizzes' => $quizzes, 'can' => $can, 'defaultmode' => $defaultmode,
    'groupdefaults' => $groupdefaults, 'large' => $largelimit,
    'total' => fn(array $cmids, string $mode): int =>
        quiz_inspector::total(array_map(fn($cmid) => $plans[$cmid][$mode], $cmids))->questions]);
$form->set_data(['id' => $course->id, 'source' => $source->id]);
if ($form->is_cancelled()) {
    redirect($url);
}

if ($data = $form->get_data()) {
    // The teacher's choice counts only when they may choose.
    $mode = local_quizimport_mode($can, $data->mode ?? null);
    // Quizzes already here come again only for those who may import separate copies.
    $cmids = array_keys(array_filter($data->quizzes,
        fn($checked, $cmid) => $checked && isset($quizzes[$cmid]) && ($can['copy'] || $quizzes[$cmid]->existing === null),
        ARRAY_FILTER_USE_BOTH));

    // Run it in the background and come back here, where the import is listed.
    $total = quiz_inspector::total(array_map(fn($cmid) => $plans[$cmid][$mode], $cmids));
    // Quizzes already in the course that were ticked anyway come as separate copies.
    $separate = array_values(array_filter($cmids, fn($cmid) => $quizzes[$cmid]->existing !== null));
    $runas = local_quizimport_run_as($course->id, $source->id, $USER->id);
    // The name of the category each quiz's questions go into.
    $groups = [];
    foreach ($cmids as $cmid) {
        $name = $can['rename'] ? trim((string) ($data->groupname[$cmid] ?? '')) : '';
        $groups[$cmid] = core_text::substr($name !== '' ? $name : $groupdefaults[$cmid], 0, 255);
    }
    // Each quiz's questions go in a category of its own: count those, not the source's.
    $total->categories = max($total->categories, count(array_unique($groups)));
    $job = jobs::queue($course->id, $source->id, $USER->id, $mode, $cmids, $total, $separate, $runas, $groups);
    redirect($url, get_string('queued', 'local_quizimport', (object) [
        'quizzes' => count($cmids),
        'questions' => format_float($total->questions, 0),
        'time' => jobs::format_duration(jobs::time_left($job)),
    ]), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Live total on the form. Each quiz's plan in both modes, and the size of each category, so the
// script can count shared categories once, like quiz_inspector::total().
$payload = ['quizzes' => [], 'sizes' => [], 'large' => $largelimit, 'canlarge' => $can['large'],
    'mode' => $defaultmode, 'groupdefaults' => $groupdefaults,
    'rate' => jobs::seconds_per_question(), 'perquiz' => jobs::SECONDS_PER_QUIZ, 'wait' => jobs::CRON_WAIT,
    'strings' => [
        'time' => get_string('estimate', 'local_quizimport', '{t}'),
        'lessthanminute' => get_string('time_lessthanminute', 'local_quizimport'),
        'oneminute' => get_string('time_oneminute', 'local_quizimport'),
        'minutes' => get_string('time_minutes', 'local_quizimport', '{m}'),
        'none' => get_string('summary_none', 'local_quizimport'),
        'summary' => get_string('summary', 'local_quizimport', (object) ['questions' => '{q}', 'categories' => '{c}']),
        'large' => get_string('large', 'local_quizimport', '{q}'),
        'largeall' => get_string('large_all', 'local_quizimport'),
        'largeblocked' => get_string('large_blocked', 'local_quizimport', (object) ['questions' => '{q}',
            'limit' => format_float($largelimit, 0)]),
    ]];
$allcategories = [];
foreach ($plans as $cmid => $modes) {
    foreach ($modes as $mode => $plan) {
        $payload['quizzes'][$cmid][$mode] = [
            'complete' => $plan->complete,
            'entries' => array_combine($plan->entries, $plan->entrycategories) ?: (object) [],
            'categories' => $plan->categories,
        ];
        $allcategories = array_merge($allcategories, $plan->complete);
    }
}
$payload['sizes'] = quiz_inspector::category_sizes($allcategories) ?: (object) [];
$PAGE->requires->js_amd_inline('
    (function(data) {
        var form = document.querySelector("form.mform");
        var box = document.getElementById("local-quizimport-summary");
        if (!form || !box) {
            return;
        }
        var number = new Intl.NumberFormat(document.documentElement.lang || undefined);
        var update = function() {
            var checked = form.querySelector("input[type=radio][name=mode]:checked");
            var hidden = form.querySelector("input[type=hidden][name=mode]");
            var mode = checked ? checked.value : (hidden ? hidden.value : data.mode);
            var complete = {}, entries = {}, categories = {}, any = false, quizzes = 0;
            Object.keys(data.quizzes).forEach(function(cmid) {
                var tick = document.getElementById("id_quizzes_" + cmid);
                if (!tick || !tick.checked) {
                    return;
                }
                any = true;
                quizzes++;
                var plan = data.quizzes[cmid][mode];
                plan.complete.forEach(function(id) { complete[id] = true; });
                Object.keys(plan.entries).forEach(function(id) { entries[id] = plan.entries[id]; });
                plan.categories.forEach(function(id) { categories[id] = true; });
            });
            if (!any) {
                box.className = "local-quizimport-summary alert alert-info mt-3";
                box.textContent = data.strings.none;
                return;
            }
            var questions = 0;
            Object.keys(complete).forEach(function(id) { questions += data.sizes[id] || 0; });
            Object.keys(entries).forEach(function(id) {
                if (!complete[entries[id]]) {
                    questions++;
                }
            });
            var q = number.format(questions);
            // The questions of each quiz go in the category named next to it: count the distinct names.
            var names = {};
            Object.keys(data.quizzes).forEach(function(cmid) {
                var tick = document.getElementById("id_quizzes_" + cmid);
                var name = document.getElementById("id_groupname_" + cmid);
                // Without the permission to rename, the box is fixed text: use the proposed name.
                var value = name ? name.value.trim() : (data.groupdefaults[cmid] || "");
                if (tick && tick.checked && value !== "") {
                    names[value.toLowerCase()] = true;
                }
            });
            var count = Object.keys(names).length || Object.keys(categories).length;
            var text = data.strings.summary.replace("{q}", q).replace("{c}", count);
            var large = data.large && questions > data.large;
            var blocked = large && !data.canlarge;
            box.className = "local-quizimport-summary alert mt-3 "
                + (blocked ? "alert-danger" : (large ? "alert-warning" : "alert-info"));
            box.textContent = "";
            // Same estimate as jobs::estimate(), plus the wait for cron.
            var seconds = Math.ceil(quizzes * data.perquiz + questions * data.rate) + data.wait;
            var minutes = Math.round(seconds / 60);
            var time = seconds < 60 ? data.strings.lessthanminute
                : (minutes === 1 ? data.strings.oneminute : data.strings.minutes.replace("{m}", minutes));
            var lines = [text, data.strings.time.replace("{t}", time)];
            if (blocked) {
                lines.push(data.strings.largeblocked.replace("{q}", q));
            } else if (large) {
                lines.push(data.strings.large.replace("{q}", q));
                if (mode === "all") {
                    lines.push(data.strings.largeall);
                }
            }
            lines.forEach(function(line, i) {
                var p = document.createElement(i ? "p" : "strong");
                p.className = i ? "mb-0 mt-2" : "";
                p.textContent = line;
                box.appendChild(p);
            });
        };
        form.addEventListener("change", update);
        form.addEventListener("input", update);
        form.addEventListener("click", function(e) {
            // "Select all/none" changes the boxes without a change event.
            if (e.target.closest("a, button")) {
                setTimeout(update, 0);
            }
        });
        update();
    })(' . json_encode($payload) . ');
');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('importfrom', 'local_quizimport', $sources[$source->id]));
echo local_quizimport_guide_link($course->id);
if ($quizzes) {
    $form->display();
} else {
    echo $OUTPUT->notification(get_string('noquizzes', 'local_quizimport'), 'info');
    echo $OUTPUT->continue_button($url);
}
echo $OUTPUT->footer();
