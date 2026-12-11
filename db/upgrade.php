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
 * Upgrade steps for the Quiz Import plugin.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_quizimport_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026110302) {
        // Imports run in the background: one row per import.
        $table = new xmldb_table('local_quizimport_jobs');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sourcecourseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('mode', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('cmids', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('questions', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('categories', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('estimate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('status', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'queued');
        $table->add_field('results', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timestarted', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('timefinished', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('status', XMLDB_INDEX_NOTUNIQUE, ['status']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026110302, 'local', 'quizimport');
    }

    if ($oldversion < 2026110303) {
        // Separate copies of quizzes already in the course, and running as another user for
        // role-based access.
        $table = new xmldb_table('local_quizimport_jobs');
        $field = new xmldb_field('separate', XMLDB_TYPE_TEXT, null, null, null, null, null, 'cmids');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('runasid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'separate');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026110303, 'local', 'quizimport');
    }

    if ($oldversion < 2026110304) {
        // The guided tour of the quiz selection page.
        \local_quizimport\local\tour::install();
        upgrade_plugin_savepoint(true, 2026110304, 'local', 'quizimport');
    }

    if ($oldversion < 2026110305) {
        // Tours match the page URL with & escaped; reinstall with a pattern that matches.
        \local_quizimport\local\tour::install();
        upgrade_plugin_savepoint(true, 2026110305, 'local', 'quizimport');
    }

    if ($oldversion < 2026110306) {
        // With "Whole categories", each quiz's categories go inside a new, named category.
        $table = new xmldb_table('local_quizimport_jobs');
        $field = new xmldb_field('groupnames', XMLDB_TYPE_TEXT, null, null, null, null, null, 'runasid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026110306, 'local', 'quizimport');
    }

    if ($oldversion < 2026121000) {
        // The setting "Teachers choose what to bring" is now the permission local/quizimport:choosemode.
        unset_config('allowteacherchoice', 'local_quizimport');
        upgrade_plugin_savepoint(true, 2026121000, 'local', 'quizimport');
    }

    if ($oldversion < 2026121001) {
        // The checkbox that gave whole categories to the import roles is now a list of roles.
        unset_config('rolewholecategories', 'local_quizimport');
        upgrade_plugin_savepoint(true, 2026121001, 'local', 'quizimport');
    }

    if ($oldversion < 2026121002) {
        // Who can import, and use each feature, is now set only in the role definitions.
        foreach (['roles', 'wholecategoryroles', 'chooseroles', 'renameroles', 'copyroles', 'largeroles'] as $name) {
            unset_config($name, 'local_quizimport');
        }
        upgrade_plugin_savepoint(true, 2026121002, 'local', 'quizimport');
    }

    return true;
}
