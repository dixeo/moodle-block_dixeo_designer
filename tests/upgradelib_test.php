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

namespace block_dixeo_designer;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/blocks/dixeo_designer/db/upgradelib.php');

/**
 * Tests for the designer upgrade helpers.
 *
 * @package    block_dixeo_designer
 * @category   test
 * @copyright  2026 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::block_dixeo_designer_backfill_draft_courses
 */
final class upgradelib_test extends \advanced_testcase {
    public function test_backfill_records_only_submission_linked_draft_courses(): void {
        global $DB;

        $this->resetAfterTest();
        $startdate = time() - 5400;
        $linked = $this->getDataGenerator()->create_course(['idnumber' => 'dixeo_draft_20261201_100000',
            'startdate' => $startdate]);
        $nosubmission = $this->getDataGenerator()->create_course(['idnumber' => 'dixeo_draft_20261201_100001']);
        $finished = $this->getDataGenerator()->create_course(['idnumber' => 'dixeo_draft_20261201_100002']);
        $wildcard = $this->getDataGenerator()->create_course(['idnumber' => 'dixeoXdraftX1']);
        $this->insert_submission((int) $linked->id, 'generating_structure');
        $this->insert_submission((int) $finished->id, 'course_created');
        $this->insert_submission((int) $wildcard->id, 'draft');

        $this->assertSame(1, block_dixeo_designer_backfill_draft_courses());

        $rows = $DB->get_records('block_dixeo_designer_draft');
        $this->assertCount(1, $rows);
        $row = reset($rows);
        $this->assertSame((int) $linked->id, (int) $row->courseid);
        $this->assertSame($startdate, (int) $row->timecreated);
        foreach ([$nosubmission, $finished, $wildcard] as $course) {
            $this->assertFalse($DB->record_exists('block_dixeo_designer_draft', ['courseid' => $course->id]));
        }

        $this->assertSame(0, block_dixeo_designer_backfill_draft_courses());
        $this->assertSame(1, $DB->count_records('block_dixeo_designer_draft'));
    }

    /**
     * Insert a designer submission bound to a course.
     *
     * @param int $courseid Course id.
     * @param string $status Submission status.
     * @return void
     */
    private function insert_submission(int $courseid, string $status): void {
        global $DB;

        $DB->insert_record('block_dixeo_designer_submission', (object) [
            'jobid' => 'd' . bin2hex(random_bytes(16)),
            'userid' => $this->getDataGenerator()->create_user()->id,
            'status' => $status,
            'courseid' => $courseid,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }
}
