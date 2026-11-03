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
 * The guided tour of the quiz selection page (db/tour.json), shipped as a Moodle user tour.
 *
 * @package    local_quizimport
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tour {

    /**
     * Install the tour, replacing the one an earlier version installed. Admins can then edit,
     * disable or reset it in Site administration > Appearance > User tours.
     */
    public static function install(): void {
        global $CFG;
        if (!file_exists($CFG->dirroot . '/admin/tool/usertours/version.php')) {
            return;
        }
        self::uninstall();
        $tour = \tool_usertours\manager::import_tour_from_json(file_get_contents(__DIR__ . '/../../db/tour.json'));
        set_config('tourid', $tour->get_id(), 'local_quizimport');
    }

    /**
     * Remove the tour this plugin installed.
     */
    public static function uninstall(): void {
        global $DB;
        $tourid = (int) get_config('local_quizimport', 'tourid');
        if ($tourid && $DB->record_exists('tool_usertours_tours', ['id' => $tourid])) {
            \tool_usertours\tour::instance($tourid)->remove();
        }
        unset_config('tourid', 'local_quizimport');
    }
}
