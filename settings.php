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
 * Site settings for the Quiz Import plugin.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_quizimport\local\importer;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/lib.php');

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_quizimport', get_string('pluginname', 'local_quizimport'));
    $ADMIN->add('localplugins', $settings);

    if ($ADMIN->fulltree) {
        // Access: who sees Quiz import, and who can use each of its features.
        $settings->add(new admin_setting_heading(
            'local_quizimport/accessheading',
            get_string('accessheading', 'local_quizimport'),
            get_string('accessheading_desc', 'local_quizimport')
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_quizimport/enabled',
            get_string('settings_enabled', 'local_quizimport'),
            get_string('settings_enabled_desc', 'local_quizimport'),
            1
        ));
        $settings->add(new admin_setting_pickroles(
            'local_quizimport/roles',
            get_string('settings_roles', 'local_quizimport'),
            get_string('settings_roles_desc', 'local_quizimport'),
            ['editingteacher', 'manager']
        ));
        // One list of roles per feature, together with the feature's capability (see
        // local_quizimport_permissions()). Empty: the capability alone decides.
        foreach (local_quizimport_feature_settings() as $setting => $default) {
            $settings->add(new admin_setting_pickroles(
                'local_quizimport/' . $setting,
                get_string('settings_' . $setting, 'local_quizimport'),
                get_string('settings_' . $setting . '_desc', 'local_quizimport'),
                $default
            ));
        }

        // What comes with each quiz.
        $settings->add(new admin_setting_heading(
            'local_quizimport/importheading',
            get_string('importheading', 'local_quizimport'),
            ''
        ));
        $settings->add(new admin_setting_configselect(
            'local_quizimport/defaultmode',
            get_string('settings_defaultmode', 'local_quizimport'),
            get_string('settings_defaultmode_desc', 'local_quizimport'),
            importer::MODE_EXACT,
            [
                importer::MODE_EXACT => get_string('mode_exact', 'local_quizimport'),
                importer::MODE_ALL => get_string('mode_all', 'local_quizimport'),
            ]
        ));
        $settings->add(new admin_setting_configtext(
            'local_quizimport/largeimport',
            get_string('settings_largeimport', 'local_quizimport'),
            get_string('settings_largeimport_desc', 'local_quizimport'),
            300,
            PARAM_INT
        ));

        // The category each quiz's questions go into.
        $settings->add(new admin_setting_heading(
            'local_quizimport/categoryheading',
            get_string('categoryheading', 'local_quizimport'),
            ''
        ));
        $settings->add(new admin_setting_configselect(
            'local_quizimport/groupnaming',
            get_string('settings_groupnaming', 'local_quizimport'),
            get_string('settings_groupnaming_desc', 'local_quizimport'),
            importer::GROUP_QUIZNAME,
            [
                importer::GROUP_QUIZNAME => get_string('groupnaming_quizname', 'local_quizimport'),
                importer::GROUP_PATTERN => get_string('groupnaming_pattern', 'local_quizimport'),
            ]
        ));
        $settings->add(new admin_setting_configtext(
            'local_quizimport/grouppattern',
            get_string('settings_grouppattern', 'local_quizimport'),
            get_string('settings_grouppattern_desc', 'local_quizimport'),
            get_string('grouppattern_default', 'local_quizimport'),
            PARAM_TEXT
        ));
        $settings->hide_if('local_quizimport/grouppattern', 'local_quizimport/groupnaming', 'neq',
            importer::GROUP_PATTERN);
    }
}
