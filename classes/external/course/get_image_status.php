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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace block_dixeo_designer\external\course;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Poll image generation/edit status for a structure.
 *
 * @package    block_dixeo_designer
 * @copyright  2026 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_image_status extends external_api {
    /**
     * Parameter definitions for get_image_status.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'job_id' => new external_value(PARAM_TEXT, 'Job id', VALUE_REQUIRED),
            'sesskey' => new external_value(PARAM_RAW, 'Session key', VALUE_REQUIRED),
        ]);
    }

    /**
     * Poll image generation/edit status for a structure.
     *
     * Starts the first course image when none exists and the user has accepted the current Dixeo Terms of Use.
     *
     * @param string $jobid Job identifier.
     * @param string $sesskey Session key.
     * @return array
     */
    public static function execute(
        string $jobid,
        string $sesskey
    ): array {
        global $USER;
        self::validate_parameters(self::execute_parameters(), [
            'job_id' => $jobid,
            'sesskey' => $sesskey,
        ]);

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/dixeo:create', $context);
        require_sesskey();
        \block_dixeo_designer\local\job_id::require_valid($jobid);
        // Reads the image status, so it works without the current Terms of Use. The first image starts only once they are accepted.
        \block_dixeo_designer\local\dixeo_capability::require_designer_enabled_for_job($jobid, false);

        $service = \block_dixeo_designer\service\designer_service_factory::get_designer_service();
        $status = $service->get_structure_image_status($jobid, (int) $USER->id);

        return [
            'status' => (string) $status['status'],
            'completed' => (bool) $status['completed'],
            'failed' => (bool) $status['failed'],
            'image' => $status['image'],
            'error' => $status['error'],
            'imagecredithtml' => (string) ($status['imagecredithtml'] ?? ''),
        ];
    }

    /**
     * Return structure for get_image_status response.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_TEXT, 'Image status'),
            'completed' => new external_value(PARAM_BOOL, 'Whether image is ready'),
            'failed' => new external_value(PARAM_BOOL, 'Whether image job failed'),
            'image' => new external_value(PARAM_RAW, 'Current image URL', VALUE_OPTIONAL, null, NULL_ALLOWED),
            'error' => new external_value(PARAM_TEXT, 'Error message', VALUE_OPTIONAL, null, NULL_ALLOWED),
            'imagecredithtml' => new external_value(
                PARAM_RAW,
                'Credit caption of a searched image, escaped HTML composed by local_dixeo',
                VALUE_OPTIONAL,
                ''
            ),
        ]);
    }
}
