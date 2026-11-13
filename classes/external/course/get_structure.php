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

/**
 * External API for retrieving course design structure.
 *
 * @package    block_dixeo_designer
 * @author     Josemaria Bolanos <admin@mako.digital>
 * @copyright  2026 Dixeo (contact@dixeo.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_dixeo_designer\external\course;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use block_dixeo_designer\local\dixeo_capability;
use block_dixeo_designer\local\generated_image;
use local_dixeo\service\image\failure_message;
use local_dixeo\service\image\policy;

/**
 * External API class for retrieving course design structure.
 *
 * @package    block_dixeo_designer
 * @copyright  2026 Dixeo (contact@dixeo.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_structure extends external_api {
    /**
     * Course image policy flags for the designer UI (local_dixeo settings).
     *
     * @param string $jobid Designer job id; its draft course decides the policy when it exists.
     * @return array{image_can_generate: bool, image_can_edit: bool}
     */
    private static function course_image_policy_flags(string $jobid): array {
        $context = dixeo_capability::image_policy_context_for_job($jobid);
        return [
            'image_can_generate' => policy::is_enabled(
                policy::ENTITY_COURSE,
                policy::ACTION_GENERATE,
                $context
            ),
            'image_can_edit' => policy::is_enabled(
                policy::ENTITY_COURSE,
                policy::ACTION_EDIT,
                $context
            ),
        ];
    }

    /**
     * Web service parameter definitions.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'job_id' => new external_value(PARAM_TEXT, 'Job ID', VALUE_REQUIRED),
            'sesskey' => new external_value(PARAM_RAW, 'Session key', VALUE_REQUIRED),
        ]);
    }

    /**
     * Get the persisted structure by job ID (single row per job).
     *
     * Starts the first course image when none exists and the user has accepted the current Dixeo Terms of Use.
     *
     * @param string $jobid The job identifier
     * @param string $sesskey Session key
     * @return array Structure data
     */
    public static function execute(string $jobid, string $sesskey): array {
        global $DB, $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'job_id' => $jobid,
            'sesskey' => $sesskey,
        ]);

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/dixeo:create', $context);
        require_sesskey();
        \block_dixeo_designer\local\job_id::require_valid($params['job_id']);
        // Reading the structure works without the current Terms of Use. The first image starts only once they are accepted.
        dixeo_capability::require_designer_enabled_for_job($params['job_id'], false);

        $structure = $DB->get_record('block_dixeo_designer_structure', ['jobid' => $params['job_id']], '*', IGNORE_MISSING);
        if (!$structure) {
            // No DB record yet (e.g. user just arrived from generator after structure generation).
            // Fall back to completed job result from the API and persist it.
            $service = \block_dixeo_designer\service\designer_service_factory::get_designer_service();
            $status = $service->get_structure_status($params['job_id'], (int) $USER->id);
            if (!$status->completed || $status->result === null) {
                throw new \moodle_exception('structurenotfound', 'block_dixeo_designer');
            }
            $result = $status->result;
            if (is_string($result)) {
                $decoded = json_decode($result, true);
                $result = is_array($decoded) ? $decoded : ['course_structure' => ['title' => '', 'sections' => []]];
            }
            $structures = new \block_dixeo_designer\service\structure\repository();
            $structures->save_structure($params['job_id'], (int) $USER->id, '', $result);
            $flags = self::course_image_policy_flags($params['job_id']);
            $imagestatus = 'idle';
            if ($flags['image_can_generate'] && $service->auto_start_structure_image($params['job_id'], (int) $USER->id)) {
                $imagestatus = 'pending';
            }
            $structurejson = json_encode($result);
            return array_merge([
                'structure' => $structurejson,
                'job_id' => $params['job_id'],
                'image_status' => $imagestatus,
                'image_error' => null,
                'imagecredithtml' => '',
            ], $flags);
        }

        // Check user owns this structure (or is a site administrator).
        if ($structure->userid != $USER->id && !is_siteadmin()) {
            throw new \moodle_exception('nopermissions', 'error');
        }

        return array_merge([
            'structure' => $structure->structure,
            'job_id' => $structure->jobid,
            'image_status' => $structure->imagestatus ?? '',
            'image_error' => self::image_error_for_client(
                isset($structure->imageerror) ? (string) $structure->imageerror : null
            ),
            'imagecredithtml' => self::image_credit_for_client($structure),
        ], self::course_image_policy_flags($params['job_id']));
    }

    /**
     * Credit caption of the structure's image.
     *
     * @param \stdClass $structure Structure row.
     * @return string Escaped HTML composed by local_dixeo, or an empty string.
     */
    private static function image_credit_for_client(\stdClass $structure): string {
        $decoded = json_decode((string) $structure->structure, true);
        $image = is_array($decoded) ? ($decoded['course_structure']['image'] ?? $decoded['image'] ?? '') : '';
        $submission = (new \block_dixeo_designer\service\submission\service())->get_submission((string) $structure->jobid);
        return is_string($image) && $submission
            ? generated_image::credit_html($image, (int) $structure->userid, (int) $submission->courseid)
            : '';
    }

    /**
     * Translate a stored image failure code for the current user.
     *
     * A stored sentence is returned unchanged when the image failure mapper
     * is not available.
     *
     * @param string|null $stored Code or sentence saved on the structure.
     * @return string|null
     */
    private static function image_error_for_client(?string $stored): ?string {
        if ($stored === null || $stored === '') {
            return null;
        }
        if (!class_exists(failure_message::class)) {
            return $stored;
        }

        return failure_message::for_display($stored);
    }

    /**
     * Web service return value definitions.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'structure' => new external_value(PARAM_RAW, 'JSON structure'),
            'job_id' => new external_value(PARAM_TEXT, 'Job ID'),
            'image_status' => new external_value(PARAM_TEXT, 'Image generation status', VALUE_OPTIONAL, ''),
            'image_error' => new external_value(PARAM_TEXT, 'Image generation error', VALUE_OPTIONAL, null, NULL_ALLOWED),
            'imagecredithtml' => new external_value(
                PARAM_RAW,
                'Credit caption of a searched image, escaped HTML composed by local_dixeo',
                VALUE_OPTIONAL,
                ''
            ),
            'image_can_generate' => new external_value(
                PARAM_BOOL,
                'Whether course image generation is allowed',
                VALUE_OPTIONAL,
                false
            ),
            'image_can_edit' => new external_value(
                PARAM_BOOL,
                'Whether course image edit/regenerate is allowed',
                VALUE_OPTIONAL,
                false
            ),
        ]);
    }
}
