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

namespace block_dixeo_designer\service\draft;

/**
 * Courses the designer created as drafts, which the hourly cleanup may delete.
 *
 * A row is the only thing that marks a course as a designer draft; the course ID number is a display hint.
 *
 * @package    block_dixeo_designer
 * @copyright  2026 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class repository {
    /** @var string Table name. */
    private const TABLE = 'block_dixeo_designer_draft';

    /**
     * Record a course as a designer draft, or restart the age of an existing draft.
     *
     * @param int $courseid Course id.
     * @return void
     */
    public function add(int $courseid): void {
        global $DB;

        $existing = $DB->get_field(self::TABLE, 'id', ['courseid' => $courseid]);
        if ($existing) {
            $DB->set_field(self::TABLE, 'timecreated', time(), ['id' => $existing]);
            return;
        }
        $DB->insert_record(self::TABLE, (object) ['courseid' => $courseid, 'timecreated' => time()]);
    }

    /**
     * Stop treating a course as a designer draft.
     *
     * @param int $courseid Course id.
     * @return void
     */
    public function remove(int $courseid): void {
        global $DB;

        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * Whether the designer created this course as a draft that is not finalized yet.
     *
     * @param int $courseid Course id.
     * @return bool
     */
    public function exists(int $courseid): bool {
        global $DB;

        return $DB->record_exists(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * Ids of draft courses recorded before a time.
     *
     * @param int $timestamp Unix time.
     * @return int[]
     */
    public function get_courseids_created_before(int $timestamp): array {
        global $DB;

        return array_map(
            'intval',
            $DB->get_fieldset_select(self::TABLE, 'courseid', 'timecreated < :before', ['before' => $timestamp])
        );
    }

    /**
     * Keep only the given course ids that are designer drafts.
     *
     * @param int[] $courseids Candidate course ids.
     * @return int[]
     */
    public function filter_draft_courseids(array $courseids): array {
        global $DB;

        if ($courseids === []) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_values(array_unique(array_map('intval', $courseids))));
        return array_map('intval', $DB->get_fieldset_select(self::TABLE, 'courseid', "courseid $insql", $params));
    }

    /**
     * Delete rows whose course no longer exists.
     *
     * @return int Number of rows deleted.
     */
    public function delete_orphans(): int {
        global $DB;

        $ids = $DB->get_fieldset_sql(
            "SELECT d.id
               FROM {" . self::TABLE . "} d
              WHERE NOT EXISTS (SELECT 1 FROM {course} c WHERE c.id = d.courseid)"
        );
        if (!$ids) {
            return 0;
        }
        [$insql, $params] = $DB->get_in_or_equal($ids);
        $DB->delete_records_select(self::TABLE, "id $insql", $params);
        return count($ids);
    }
}
