<?php
// This file is part of Moodle - http://moodle.org/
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
 * Upgrade helpers for block_dixeo_designer.
 *
 * @package    block_dixeo_designer
 * @copyright  2026 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Record existing designer draft courses in block_dixeo_designer_draft.
 *
 * A course qualifies only when its ID number carries the draft marker and an unfinished designer
 * submission references it, so a course whose ID number was set by hand is never adopted. The draft
 * keeps its course start date as its age. Courses that already have a row are skipped.
 *
 * @return int Number of rows inserted.
 */
function block_dixeo_designer_backfill_draft_courses(): int {
    global $DB;

    $like = $DB->sql_like('c.idnumber', ':prefix', true, true, false, '\\');
    $rs = $DB->get_recordset_sql(
        "SELECT c.id, c.startdate
           FROM {course} c
      LEFT JOIN {block_dixeo_designer_draft} d ON d.courseid = c.id
          WHERE d.id IS NULL
            AND c.id <> :siteid
            AND {$like}
            AND EXISTS (
                SELECT 1
                  FROM {block_dixeo_designer_submission} s
                 WHERE s.courseid = c.id
                   AND s.status <> :finished
            )",
        [
            'siteid' => SITEID,
            'prefix' => $DB->sql_like_escape('dixeo_draft_') . '%',
            'finished' => 'course_created',
        ]
    );

    $rows = [];
    foreach ($rs as $course) {
        $rows[] = ['courseid' => (int) $course->id, 'timecreated' => (int) $course->startdate];
    }
    $rs->close();

    if ($rows) {
        $DB->insert_records('block_dixeo_designer_draft', $rows);
    }
    return count($rows);
}
