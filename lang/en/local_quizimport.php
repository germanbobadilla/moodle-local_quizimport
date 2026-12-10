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
 * English strings for the Quiz Import plugin.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['accessheading'] = 'Access';
$string['accessheading_desc'] = 'Who sees Quiz import, and who can use each of its features. Each feature also has a capability, which you can change for each role in Site administration > Users > Permissions > Define roles, under Quiz import.';
$string['activehelp'] = 'You\'ll get a notification when each import finishes, and its results appear here. You can leave this page.';
$string['alreadyhere'] = 'Already in this course as "{$a}"';
$string['alreadyhere_desc'] = 'It was imported before, or a quiz with the same questions is already here (perhaps under another name). It is not imported unless you tick it. If you do, it comes as a separate copy: its questions go into a new category, "{$a->name} (copy, today\'s date)", so you can change them without affecting the quiz already here.';
$string['alreadyhere_nocopy'] = 'It was imported before, or a quiz with the same questions is already here (perhaps under another name), so it can\'t be imported again.';
$string['categoryheading'] = 'Category for each quiz';
$string['choosecourse'] = 'Choose a course';
$string['error_groupname'] = 'Enter a name for this quiz\'s category.';
$string['error_large'] = 'This import would bring {$a->questions} questions, more than the {$a->limit} your site allows. Untick some quizzes or ask a manager to import them.';
$string['error_noquizzes'] = 'Choose at least one quiz.';
$string['error_restore'] = 'The quiz could not be copied: {$a}';
$string['estimate'] = 'Estimated time: {$a}. The import runs in the background: you can leave the page and you\'ll get a notification when it\'s done.';
$string['event_quizzesimported'] = 'Quizzes imported';
$string['groupnaming_pattern'] = 'A numbered name, such as Week 3';
$string['groupnaming_quizname'] = 'The quiz\'s name';
$string['grouppattern_default'] = 'Week #';
$string['groups'] = 'Category for each quiz';
$string['groups_intro'] = 'Each quiz\'s questions go into a category of their own, named in the box next to the quiz, inside this course\'s default category ("Default for ..."). They keep the arrangement they had in the other course: if the quiz uses one category, it arrives under this name; if it uses a category with subcategories, or several categories, they go inside it with their own names. If a category with this name already exists there, it is used and only the questions it doesn\'t have are added.';
$string['guide'] = 'How to import quizzes';
$string['guide_admin'] = 'For site administrators';
$string['guide_admin_enabled'] = '<strong>Enable quiz import</strong> shows Import quizzes in course menus.';
$string['guide_admin_group'] = '<strong>Name of each quiz\'s category</strong> and <strong>Numbered name</strong> choose what the name box next to each quiz is filled in with: the quiz\'s name, or a pattern such as "Week #".';
$string['guide_admin_intro'] = 'Settings are in <a href="{$a}">Site administration › Plugins › Local plugins › Quiz import</a>:';
$string['guide_admin_large'] = '<strong>Large import warning</strong> sets the number of questions above which teachers are warned.';
$string['guide_admin_mode'] = '<strong>What to bring by default</strong> sets the option that is selected first.';
$string['guide_admin_permissions'] = 'Each of those features also has a capability, set for each role in <strong>Site administration › Users › Permissions › Define roles</strong>, under Quiz import. People need both the role and the capability.';
$string['guide_admin_roles'] = '<strong>Roles that can import quizzes</strong> chooses who sees it, whatever their other permissions. The other role lists choose who can bring whole categories, choose what to bring, rename the category, import separate copies and make large imports.';
$string['guide_compare_all_desc'] = 'This course gets all 20, so you can build more quizzes from them here. The import can be much larger.';
$string['guide_compare_exact_desc'] = 'This course gets the 2 questions the quiz uses. Your question bank stays small.';
$string['guide_compare_label'] = 'What each option brings from a category of 20 questions';
$string['guide_compare_source'] = 'In the other course: category "Cells", 20 questions';
$string['guide_compare_source_desc'] = 'The quiz uses 2 of them.';
$string['guide_faq'] = 'Good to know';
$string['guide_faq_already_a'] = 'They are not copied again. The new quiz uses the questions this course already has, when they come from the same original question or have the same type, name and text. For a random question, a matching category already here is used, and only the questions it is missing are added.';
$string['guide_faq_already_q'] = 'What if the questions are already in this course?';
$string['guide_faq_organised_a'] = 'Each quiz gets one category in this course\'s question bank, with the name in the box next to the quiz. With "Only the questions the quiz uses" it holds just those questions; with "Whole categories", every question of the categories the quiz uses. Either way they keep their arrangement inside it: a single category arrives under the new name, and subcategories or sibling categories sit inside it with their own names. If a category with that name already exists, it is used and only the questions it doesn\'t have are added.';
$string['guide_faq_organised_q'] = 'How are the imported questions organised?';
$string['guide_faq_random_a'] = 'A random question picks a different question from its category at each attempt. Bringing only some of them would change the quiz, so the whole category comes.';
$string['guide_faq_random_q'] = 'Why does a random question bring a whole category?';
$string['guide_faq_separate_a'] = 'It is marked <strong>Already in this course</strong> and left unticked. If you tick it anyway, it comes as a separate copy: all its questions are copied into a new category named after the quiz with today\'s date, so you can change them without affecting the quiz you already have.';
$string['guide_faq_separate_q'] = 'What if the quiz is already in this course, maybe with another name?';
$string['guide_faq_students_a'] = 'No. Only the quizzes and their questions are copied. The new quizzes start with no attempts.';
$string['guide_faq_students_q'] = 'Are students, attempts or grades copied?';
$string['guide_faq_time_a'] = 'Usually a minute or two. Large imports take longer; the box before you import gives an estimate, and Recent imports shows the time left. You don\'t need to stay on the page.';
$string['guide_faq_time_q'] = 'How long does it take?';
$string['guide_faq_tour_a'] = 'Yes. The tour starts the first time you reach the list of quizzes. To see it again, open that page and use <strong>Reset user tour on this page</strong> at the bottom of the page.';
$string['guide_faq_tour_q'] = 'Can I see the guided tour again?';
$string['guide_faq_where_a'] = 'Into this course\'s question banks, in categories with the same names and structure as in the other course. Questions from a quiz\'s own question bank stay with the new quiz.';
$string['guide_faq_where_q'] = 'Where do the questions go?';
$string['guide_faq_who_a'] = 'People with the roles your site administrator chose (editing teachers and managers, unless changed), in both courses. What else they can do depends on their role: for example, bringing whole categories is only for managers, unless your site changed it.';
$string['guide_faq_who_q'] = 'Who can import quizzes?';
$string['guide_flow1'] = 'Open Import quizzes from the course menu';
$string['guide_flow2'] = 'Choose the course that has the quizzes';
$string['guide_flow3'] = 'Tick the quizzes you want';
$string['guide_flow4'] = 'Choose which questions come with them';
$string['guide_flow5'] = 'Import, keep working, get notified';
$string['guide_glance'] = 'At a glance';
$string['guide_intro'] = 'Import quizzes copies quizzes from another of your courses into this one, with the questions they need. This guide shows each step, what every option does, and what to expect afterwards.';
$string['guide_legend_other'] = 'other questions in the category';
$string['guide_legend_used'] = 'used by the quiz';
$string['guide_random_desc'] = 'All 15 come, whichever option you choose, so the quiz still has questions to pick from at each attempt. If the quiz also draws from the subcategories, they come too.';
$string['guide_random_title'] = 'A random question from "Vocabulary" (15 questions)';
$string['guide_start'] = 'Start importing';
$string['guide_step1'] = 'In the course you want the quizzes in, open <strong>More</strong> in the course menu and choose <strong>Import quizzes</strong>. If you don\'t see it, ask your site administrator: it depends on your role in the course.';
$string['guide_step1_alt'] = 'The course menu with More open and Import quizzes highlighted';
$string['guide_step1_caption'] = 'More → Import quizzes, in the course that receives the quizzes.';
$string['guide_step1_title'] = 'Open Import quizzes';
$string['guide_step2'] = 'Type part of the course name in <strong>Import from</strong> and pick it from the list, then click <strong>Next</strong>. The list shows only your other courses that have quizzes and that you are allowed to import from.';
$string['guide_step2_alt'] = 'The Import from field with Biology 101 (2025) chosen';
$string['guide_step2_caption'] = 'Pick the course, then Next.';
$string['guide_step2_title'] = 'Choose the course that has the quizzes';
$string['guide_step3'] = 'You see every quiz in that course. Tick the ones to bring; <strong>Select all/none</strong> ticks or clears them all at once. Each quiz is copied with its settings and the questions it needs, never with student attempts or grades.';
$string['guide_step3_alt'] = 'The list of quizzes: Unit 1 test marked Already in this course, Unit 2 test and Final exam ticked';
$string['guide_step3_badge'] = 'An orange <strong>Already in this course</strong> label means you have it already: it was imported before, or a quiz with the same questions is here, perhaps under another name. It stays unticked. If you tick it anyway, it comes as a separate copy with its own questions, in a new category.';
$string['guide_step3_caption'] = 'Unit 1 test is already here, so it is left unticked. Unit 2 test and Final exam are ticked.';
$string['guide_step3_line'] = 'The grey line under each quiz tells you where it is, how many fixed questions (always the same ones) and random questions (drawn from a category at each attempt) it has, and how many questions each option in the next step would bring.';
$string['guide_step3_select'] = 'You can tick as many quizzes as you like; they are imported together.';
$string['guide_step3_title'] = 'Tick the quizzes you want';
$string['guide_step4'] = 'Questions are added to this course\'s question banks, in categories with the same names as in the other course. You choose how much of each category comes:';
$string['guide_step4_alt'] = 'The What to bring options and the box with the total and the estimated time';
$string['guide_step4_caption'] = 'The box updates as you tick quizzes and change the option.';
$string['guide_step4_group'] = 'Each quiz\'s questions go into a category of their own, named in the box next to the quiz, and keep the arrangement they had in the other course: one category arrives under the new name; a category with subcategories, or several categories, sit inside it with their own names. The box is filled in for you (the quiz\'s name, or a numbered name like "Week 3", depending on your site) and you can change it. If the category already exists, only missing questions are added.';
$string['guide_step4_title'] = 'Choose which questions come with them';
$string['guide_step4_total'] = 'Below the options, a box keeps the running total: how many questions the import brings and about how long it will take. It turns yellow when the import is large. Questions this course already has are never copied twice; the new quizzes use the ones here.';
$string['guide_step5'] = 'Click <strong>Import selected quizzes</strong>. The import runs in the background: you are taken back to the start with a message saying when it should finish, and you can leave the page. Your import appears under <strong>Recent imports into this course</strong>, queued or running, with the time left.';
$string['guide_step5_alt'] = 'The confirmation message and the import listed as Queued';
$string['guide_step5_caption'] = 'Queued: it will start within a minute.';
$string['guide_step5_title'] = 'Import, and keep working';
$string['guide_step6'] = 'When the import finishes you get a notification (and an email, if your notification preferences allow it). Open <strong>Import quizzes</strong> again to see the results: each new quiz is linked, with how many questions it has and how many of them this course already had. The new quizzes are in the same section as in the other course; you can move, rename or edit them like any other quiz.';
$string['guide_step6_alt1'] = 'The notifications menu with Quiz import finished';
$string['guide_step6_alt2'] = 'Recent imports with the import Finished and links to the new quizzes';
$string['guide_step6_caption1'] = 'The notification.';
$string['guide_step6_caption2'] = 'The results, with links to the new quizzes.';
$string['guide_step6_title'] = 'Get notified, and check the results';
$string['guide_steps'] = 'Step by step';
$string['guidelink'] = 'Read the step-by-step guide';
$string['guidenew'] = 'New here?';
$string['importedquestions'] = 'Imported questions';
$string['importfrom'] = 'Import quizzes from {$a}';
$string['importheading'] = 'What comes with each quiz';
$string['importing_failed'] = '{$a->name}: not imported. {$a->error}';
$string['importing_quiz'] = '{$a->name}: {$a->questions} questions in {$a->categories} categories copied.';
$string['importquizzes'] = 'Import quizzes';
$string['importselected'] = 'Import selected quizzes';
$string['intro'] = 'Copy quizzes from another of your courses into this one, together with the questions they need. Nothing else from the other course is copied: no other activities, no students, no attempts or grades.';
$string['large'] = 'This is a large import: {$a} questions. Copying them can take several minutes, and every one of them is added to this course\'s question banks.';
$string['large_all'] = '"Whole categories" brings every question in each category the quiz uses, and in every subcategory its random questions draw from, however few questions the quiz itself uses. Choose "Only the questions the quiz uses" to bring fewer.';
$string['large_blocked'] = 'This import would bring {$a->questions} questions, more than the {$a->limit} your site allows. Untick some quizzes or ask a manager to import them.';
$string['message_done'] = 'Your quiz import into {$a->course} finished: {$a->questions} questions copied.';
$string['message_done_subject'] = 'Quiz import finished: {$a->course}';
$string['message_failed'] = 'Your quiz import into {$a->course} failed. Nothing was imported.';
$string['message_failed_subject'] = 'Quiz import failed: {$a->course}';
$string['messageprovider:importfinished'] = 'Quiz import finished';
$string['mode_all'] = 'Whole categories';
$string['mode_all_desc'] = 'Brings every question in each category the quizzes use, including questions they don\'t use. Example: a category with 20 questions arrives with all 20, even if the quiz uses only 2. Useful if you\'ll build more quizzes here from the same questions, but it can make the import much larger.';
$string['mode_all_short'] = 'Whole categories';
$string['mode_exact'] = 'Only the questions the quiz uses';
$string['mode_exact_desc'] = 'Brings each question the quizzes use, and nothing else from their categories. Example: if a category has 20 questions and the quiz uses 2, the quiz\'s category gets those 2. Keeps this course\'s question bank small.';
$string['mode_exact_short'] = 'Only the questions the quiz uses';
$string['mode_fixed'] = 'Your site administrator has set what comes with each quiz:';
$string['mode_help'] = 'In both options, a random question brings every question in its category (and its subcategories, when the quiz draws from them too), so the quiz still has questions to choose from at each attempt.';
$string['noquizzes'] = 'This course has no quizzes.';
$string['nosourcecourses'] = 'There are no other courses with quizzes that you can import from. You need to be able to back up a course (as an editing teacher can) to import from it.';
$string['pluginname'] = 'Quiz import';
$string['privacy:metadata'] = 'The Quiz import plugin stores no personal data. It copies quizzes and questions, never user data.';
$string['privacy:metadata:core_message'] = 'The plugin notifies the user who started an import when it finishes.';
$string['privacy:metadata:jobs'] = 'Each quiz import, run in the background, with who started it.';
$string['privacy:metadata:jobs:courseid'] = 'The course the quizzes were imported into.';
$string['privacy:metadata:jobs:sourcecourseid'] = 'The course the quizzes came from.';
$string['privacy:metadata:jobs:status'] = 'Whether the import is queued, running, finished or failed.';
$string['privacy:metadata:jobs:timecreated'] = 'When the import was started.';
$string['privacy:metadata:jobs:userid'] = 'The user who started the import.';
$string['queued'] = 'Your import of {$a->quizzes} quiz(zes), {$a->questions} questions, is queued. It should finish in {$a->time}. You can leave this page: you\'ll get a notification when it\'s done.';
$string['quizimport:choosemode'] = 'Choose what to bring when importing quizzes';
$string['quizimport:import'] = 'Import quizzes into a course';
$string['quizimport:importcopy'] = 'Import a quiz already in the course as a separate copy';
$string['quizimport:largeimport'] = 'Import more questions than the large-import limit';
$string['quizimport:renamecategory'] = 'Rename the category of imported questions';
$string['quizimport:wholecategories'] = 'Bring whole question categories when importing quizzes';
$string['quizresult'] = '{$a->questions} questions in {$a->categories} categories, {$a->reused} of them already in this course';
$string['quizresult_group'] = '{$a->questions} questions in "{$a->group}", {$a->reused} of them already there';
$string['quizresult_separate'] = '{$a->questions} questions in {$a->categories} categories, as a separate copy';
$string['quizsummary'] = 'In "{$a->section}" · {$a->fixedslots} fixed and {$a->randomslots} random questions, from {$a->categories} categories · Brings {$a->exactquestions} questions with "Only the questions the quiz uses", {$a->allquestions} with "Whole categories".';
$string['quizsummary_exact'] = 'In "{$a->section}" · {$a->fixedslots} fixed and {$a->randomslots} random questions, from {$a->categories} categories · Brings {$a->exactquestions} questions.';
$string['quizzes'] = 'Quizzes';
$string['quizzes_explain'] = 'Each quiz is copied with its settings (timing, attempts, grading, review options and feedback) and the questions it needs. Student attempts and grades are not copied. Questions already in this course are not copied again: the new quiz uses the ones here. You can move, rename or edit the copies like any other quiz.';
$string['quizzes_intro'] = 'Select the quiz or quizzes to bring to this course.';
$string['quizzes_legend'] = 'Under each quiz you can see the section it is in, its fixed questions (always the same ones) and random questions (drawn from a category at each attempt), how many categories those come from, and how many questions each option below would bring.';
$string['recentimports'] = 'Recent imports into this course';
$string['recentimports_intro'] = 'Imports into this course, newest first. Finished imports list the quizzes copied, with links to them.';
$string['refresh'] = 'Refresh';
$string['separatecategory'] = '{$a->name} (copy, {$a->date})';
$string['settings_chooseroles'] = 'Roles that can choose what to bring';
$string['settings_chooseroles_desc'] = 'People with one of these roles in the course (or above it) and the local/quizimport:choosemode capability can choose, on each import, between the questions the quizzes use and whole categories. Everyone else gets the default below. This only matters for people who can bring whole categories. Leave empty to rely on the capability alone. Site administrators always can.';
$string['settings_copyroles'] = 'Roles that can import separate copies';
$string['settings_copyroles_desc'] = 'People with one of these roles in the course (or above it) and the local/quizimport:importcopy capability can import a quiz that is already in the course again, as a separate copy with all its questions. Everyone else can\'t tick those quizzes. Leave empty to rely on the capability alone. Site administrators always can.';
$string['settings_defaultmode'] = 'What to bring by default';
$string['settings_defaultmode_desc'] = 'Which questions come with each quiz. Random questions always bring their whole category.';
$string['settings_enabled'] = 'Enable quiz import';
$string['settings_enabled_desc'] = 'Show "Import quizzes" in the course menu to the people allowed below.';
$string['settings_groupnaming'] = 'Name of each quiz\'s category';
$string['settings_groupnaming_desc'] = 'Each imported quiz\'s questions go into a category of their own, named in a box next to the quiz. This chooses what the box is filled in with: the quiz\'s name, or the numbered name below with the next free number. Teachers can change it.';
$string['settings_grouppattern'] = 'Numbered name';
$string['settings_grouppattern_desc'] = 'Used when the category has a numbered name. Write # where the number goes, for example "Week #", "Chapter #" or "Quiz #". The next free number is filled in.';
$string['settings_largeimport'] = 'Large import warning';
$string['settings_largeimport_desc'] = 'Warn teachers when an import would bring more than this many questions. People who can\'t make large imports can\'t go over it.';
$string['settings_largeroles'] = 'Roles that can make large imports';
$string['settings_largeroles_desc'] = 'People with one of these roles in the course (or above it) and the local/quizimport:largeimport capability can import more questions than the large-import warning below. For everyone else, that number is a limit. Leave empty to rely on the capability alone. Site administrators always can.';
$string['settings_renameroles'] = 'Roles that can rename the category';
$string['settings_renameroles_desc'] = 'People with one of these roles in the course (or above it) and the local/quizimport:renamecategory capability can change the name of each quiz\'s category. Everyone else gets the name proposed below. Leave empty to rely on the capability alone. Site administrators always can.';
$string['settings_roles'] = 'Roles that can import quizzes';
$string['settings_roles_desc'] = 'People with any of these roles in a course see "Import quizzes" there, and can import from the other courses where they have one of these roles, whatever the role\'s capabilities. If a role lacks Moodle\'s own backup and restore permissions, the copy runs as the main site administrator; the person who imports is still the one recorded and notified. Leave empty to use the capability local/quizimport:import instead. Site administrators always can.';
$string['settings_wholecategoryroles'] = 'Roles that can bring whole categories';
$string['settings_wholecategoryroles_desc'] = 'People with one of these roles in the course (or above it) and the local/quizimport:wholecategories capability can bring whole categories: every question in each category a quiz uses. Everyone else brings only the questions the quizzes use. Leave empty to rely on the capability alone. Site administrators always can.';
$string['sourcecourse'] = 'Import from';
$string['sourcecourse_desc'] = 'Pick the course that has the quizzes you want. On the next page you choose which of its quizzes to bring, and which of their questions come with them.';
$string['sourcecourse_help'] = 'Courses where you can back up content (as an editing teacher can) and that have at least one quiz.';
$string['status'] = 'Status';
$string['status_done'] = 'Finished';
$string['status_done_detail'] = '{$a->questions} questions copied.';
$string['status_failed'] = 'Failed';
$string['status_queued'] = 'Queued';
$string['status_queued_detail'] = '{$a->questions} questions in {$a->categories} categories. Should finish in {$a->time}.';
$string['status_running'] = 'Running';
$string['status_running_detail'] = '{$a->questions} questions in {$a->categories} categories. Should finish in {$a->time}.';
$string['submit_note'] = 'Nothing is copied until you click "Import selected quizzes".';
$string['summary'] = 'This import will bring up to {$a->questions} questions into {$a->categories} categories, one for each name below. Questions a category already has are not copied again.';
$string['summary_none'] = 'Choose one or more quizzes to see how many questions the import will bring.';
$string['task_importquizzes'] = 'Import quizzes';
$string['time_lessthanminute'] = 'less than a minute';
$string['time_minutes'] = 'about {$a} minutes';
$string['time_oneminute'] = 'about a minute';
$string['tour_already'] = 'This quiz is already here, perhaps under another name, so it is left unticked. Tick it only if you want a separate copy with its own questions.';
$string['tour_already_title'] = 'Already in this course';
$string['tour_bring'] = '"Only the questions the quiz uses" keeps your question bank small. "Whole categories" brings every question in those categories. Random questions always bring their whole category.';
$string['tour_bring_title'] = 'Choose which questions come';
$string['tour_description'] = 'A short tour of the page where teachers choose the quizzes to import.';
$string['tour_end'] = 'Got it';
$string['tour_guide'] = 'The step-by-step guide explains every option with pictures.';
$string['tour_guide_title'] = 'Need more help?';
$string['tour_import'] = 'Nothing is copied until you click here. The import then runs in the background, and you get a notification when it is done.';
$string['tour_import_title'] = 'Import';
$string['tour_name'] = 'Import quizzes';
$string['tour_quizzes'] = 'Tick each quiz you want to bring to this course. The grey line under a quiz shows how many questions it has and how many each option would bring.';
$string['tour_quizzes_title'] = 'Choose the quizzes';
$string['tour_total'] = 'This box shows how many questions the import brings and about how long it takes. Questions this course already has are not copied again.';
$string['tour_total_title'] = 'Check the total';
$string['warning_categorynotmapped'] = 'The category "{$a}" could not be placed in this course; its questions were not copied.';
$string['warning_xmlcopy'] = 'Some questions from the category "{$a}" could not be copied.';
$string['whattobring'] = 'What to bring';
$string['whattobring_intro'] = 'Choose which questions come with the quizzes. They are added to this course\'s question banks, in categories with the same names and structure as in the other course.';
$string['when'] = 'Started';
