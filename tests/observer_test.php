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

use block_dixeo_designer\service\draft\repository as draft_repository;

/**
 * Tests for the designer course observer.
 *
 * @package    block_dixeo_designer
 * @category   test
 * @copyright  2026 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_dixeo_designer\observer\course_observer
 */
final class observer_test extends \advanced_testcase {
    public function test_deleting_a_course_removes_its_draft_record(): void {
        $this->resetAfterTest();

        $drafts = new draft_repository();
        $draft = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $drafts->add((int) $draft->id);
        $drafts->add((int) $other->id);

        delete_course($draft, false);

        $this->assertFalse($drafts->exists((int) $draft->id));
        $this->assertTrue($drafts->exists((int) $other->id));
    }
}
