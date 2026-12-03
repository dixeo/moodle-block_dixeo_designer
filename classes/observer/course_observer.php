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

namespace block_dixeo_designer\observer;

use block_dixeo_designer\service\draft\repository as draft_repository;

/**
 * Keeps the designer draft records in step with course deletion.
 *
 * @package    block_dixeo_designer
 * @copyright  2026 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_observer {
    /**
     * Forget a deleted course, so a reused course id is never taken for a draft.
     *
     * @param \core\event\course_deleted $event Course deleted event.
     * @return void
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        (new draft_repository())->remove((int) $event->objectid);
    }
}
