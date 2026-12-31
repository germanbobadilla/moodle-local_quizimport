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
 * How to import quizzes: a step-by-step guide with screenshots and explainers.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);
$context = context_course::instance($course->id);
require_login($course);
if (!local_quizimport_can_import($context)) {
    throw new required_capability_exception($context, 'local/quizimport:import', 'nopermissions', '');
}

$PAGE->set_url(new moodle_url('/local/quizimport/guide.php', ['id' => $course->id]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('guide', 'local_quizimport') . ': ' . $course->shortname);
$PAGE->set_heading($course->fullname);
$importurl = new moodle_url('/local/quizimport/index.php', ['id' => $course->id]);

$str = fn(string $id, $a = null) => get_string('guide_' . $id, 'local_quizimport', $a);

// A screenshot with its caption; $image is a file in pix/guide.
$shot = function (string $image, string $alt, string $caption) use ($OUTPUT): string {
    return html_writer::tag(
        'figure',
        html_writer::img(
            $OUTPUT->image_url('guide/' . $image, 'local_quizimport'),
            $alt,
            ['class' => 'lqi-shot', 'loading' => 'lazy']
        )
        . html_writer::tag('figcaption', $caption, ['class' => 'text-muted small mt-2']),
        ['class' => 'lqi-figure']
    );
};

// A row of small squares standing for questions; the first $used are "used by the quiz".
$squares = function (int $count, int $used = 0): string {
    $out = '';
    for ($i = 0; $i < $count; $i++) {
        $out .= html_writer::span('', 'lqi-sq' . ($i < $used ? ' lqi-used' : ''));
    }
    return html_writer::div($out, 'lqi-squares', ['aria-hidden' => 'true']);
};

// One numbered step of the guide; $body is HTML.
$step = function (int $number, string $title, string $body): string {
    return html_writer::tag(
        'section',
        html_writer::div(html_writer::span($number, 'lqi-num', ['aria-hidden' => 'true'])
            . html_writer::tag('h3', $title, ['class' => 'h4 mb-0']), 'lqi-step-head')
        . html_writer::div($body, 'lqi-step-body'),
        ['class' => 'lqi-step', 'id' => 'step' . $number]
    );
};

echo $OUTPUT->header();
echo html_writer::start_div('local-quizimport-guide');
echo $OUTPUT->heading(get_string('guide', 'local_quizimport'));
echo html_writer::tag('p', $str('intro'), ['class' => 'lead']);

// The whole process at a glance.
$flow = '';
foreach (['flow1', 'flow2', 'flow3', 'flow4', 'flow5'] as $i => $key) {
    $flow .= html_writer::tag('li', html_writer::span($i + 1, 'lqi-num') . html_writer::span($str($key), 'lqi-flow-text'));
}
echo html_writer::tag('h2', $str('glance'), ['class' => 'h5 mt-4']);
echo html_writer::tag('ol', $flow, ['class' => 'lqi-flow']);
$startbutton = html_writer::link($importurl, get_string('guide_start', 'local_quizimport'), ['class' => 'btn btn-primary']);
echo html_writer::div($startbutton, 'mb-4');

// Step by step.
echo html_writer::tag('h2', $str('steps'), ['class' => 'h5 mt-5']);
echo $step(
    1,
    $str('step1_title'),
    html_writer::tag('p', $str('step1')) . $shot('open', $str('step1_alt'), $str('step1_caption'))
);
echo $step(
    2,
    $str('step2_title'),
    html_writer::tag('p', $str('step2')) . $shot('course', $str('step2_alt'), $str('step2_caption'))
);
echo $step(
    3,
    $str('step3_title'),
    html_writer::tag('p', $str('step3'))
    . html_writer::alist([$str('step3_line'), $str('step3_badge'), $str('step3_select')])
    . $shot('quizzes', $str('step3_alt'), $str('step3_caption'))
);

// Step 4, with the explainer of the two options.
$compare = html_writer::div(
    html_writer::div(html_writer::tag('h4', $str('compare_source'), ['class' => 'h6'])
        . $squares(20, 2) . html_writer::div($str('compare_source_desc'), 'small text-muted'), 'lqi-card')
    . html_writer::div('→', 'lqi-arrow', ['aria-hidden' => 'true'])
    . html_writer::div(
        html_writer::div(html_writer::tag('h4', get_string('mode_exact', 'local_quizimport'), ['class' => 'h6'])
            . $squares(2, 2) . html_writer::div($str('compare_exact_desc'), 'small text-muted'), 'lqi-card lqi-result')
        . html_writer::div(html_writer::tag('h4', get_string('mode_all', 'local_quizimport'), ['class' => 'h6'])
            . $squares(20, 2) . html_writer::div($str('compare_all_desc'), 'small text-muted'), 'lqi-card lqi-result'),
        'lqi-results'
    ),
    'lqi-compare',
    ['role' => 'group', 'aria-label' => $str('compare_label')]
);
$legend = html_writer::div(html_writer::span('', 'lqi-sq lqi-used', ['aria-hidden' => 'true'])
    . ' ' . $str('legend_used') . ' '
    . html_writer::span('', 'lqi-sq ms-3 ml-3', ['aria-hidden' => 'true']) . ' ' . $str('legend_other'), 'small text-muted mb-3');
$random = html_writer::div(
    html_writer::tag('h4', $str('random_title'), ['class' => 'h6'])
    . $squares(15, 15) . html_writer::div($str('random_desc'), 'small text-muted'),
    'lqi-card lqi-random'
);
echo $step(
    4,
    $str('step4_title'),
    html_writer::tag('p', $str('step4')) . $compare . $legend . $random
    . html_writer::tag('p', $str('step4_group'), ['class' => 'mt-3'])
    . html_writer::tag('p', $str('step4_total'))
    . $shot('bring', $str('step4_alt'), $str('step4_caption'))
);

echo $step(
    5,
    $str('step5_title'),
    html_writer::tag('p', $str('step5')) . $shot('queued', $str('step5_alt'), $str('step5_caption'))
);
echo $step(
    6,
    $str('step6_title'),
    html_writer::tag('p', $str('step6'))
    . html_writer::div(
        $shot('notification', $str('step6_alt1'), $str('step6_caption1'))
        . $shot('done', $str('step6_alt2'), $str('step6_caption2')),
        'lqi-pair'
    )
);

// Questions people ask.
echo html_writer::tag('h2', $str('faq'), ['class' => 'h5 mt-5']);
foreach (['already', 'separate', 'where', 'organised', 'random', 'students', 'time', 'who', 'tour'] as $key) {
    echo html_writer::tag(
        'details',
        html_writer::tag('summary', $str('faq_' . $key . '_q'))
        . html_writer::div($str('faq_' . $key . '_a'), 'mt-2'),
        ['class' => 'lqi-faq']
    );
}

// For administrators.
if (has_capability('moodle/site:config', context_system::instance())) {
    echo html_writer::tag('h2', $str('admin'), ['class' => 'h5 mt-5']);
    $settingsurl = new moodle_url('/admin/settings.php', ['section' => 'local_quizimport']);
    echo html_writer::tag('p', $str('admin_intro', $settingsurl->out()));
    echo html_writer::alist([$str('admin_enabled'), $str('admin_permissions'), $str('admin_mode'), $str('admin_group'),
        $str('admin_large')]);
}

echo html_writer::div($startbutton, 'mt-4');
echo html_writer::end_div();
echo $OUTPUT->footer();
