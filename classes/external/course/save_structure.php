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
 * External API for saving course design structure.
 *
 * @package    block_dixeo_designer
 * @author     Josemaria Bolanos <admin@mako.digital>
 * @copyright  2026 Dixeo (contact@dixeo.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_dixeo_designer\external\course;

use local_dixeo\service\course_structure_sanitiser;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use block_dixeo_designer\local\dixeo_capability;
use block_dixeo_designer\local\generated_image;
use block_dixeo_designer\local\input_limits;
use local_dixeo\service\image\policy;

/**
 * External API class for saving course design structure.
 *
 * @package    block_dixeo_designer
 * @copyright  2026 Dixeo (contact@dixeo.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class save_structure extends external_api {
    /**
     * Web service parameter definitions.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'job_id' => new external_value(PARAM_TEXT, 'Job ID', VALUE_REQUIRED),
            'structure' => new external_value(PARAM_RAW, 'JSON structure', VALUE_REQUIRED),
            'sesskey' => new external_value(PARAM_RAW, 'Session key', VALUE_REQUIRED),
            'retry_image' => new external_value(
                PARAM_BOOL,
                'Start the course image again when no image job is running',
                VALUE_DEFAULT,
                false
            ),
        ]);
    }

    /**
     * Save structure (single row per job; upsert).
     * Used when persisting the editor JSON (e.g. before finalize, or when landing from the generator).
     *
     * @param string $jobid The job identifier
     * @param string $structure JSON structure data
     * @param string $sesskey Session key
     * @param bool $retryimage Start the course image again for an existing structure with no image job running
     * @return array Save result
     */
    public static function execute(
        string $jobid,
        string $structure,
        string $sesskey,
        bool $retryimage = false
    ): array {
        global $DB, $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'job_id' => $jobid,
            'structure' => $structure,
            'sesskey' => $sesskey,
            'retry_image' => $retryimage,
        ]);

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/dixeo:create', $context);
        require_sesskey();
        \block_dixeo_designer\local\job_id::require_valid($params['job_id']);
        dixeo_capability::require_designer_enabled_for_job($params['job_id']);

        $decoded = input_limits::decode_structure($params['structure']);

        // A structure belongs to the submission of the same job: only its owner (or a site administrator) saves it.
        $submission = (new \block_dixeo_designer\service\submission\service())->get_submission($params['job_id']);
        if (!$submission || ((int) $submission->userid !== (int) $USER->id && !is_siteadmin())) {
            throw new \moodle_exception('nopermissions', 'error');
        }
        $ownerid = (int) $submission->userid;

        $existing = $DB->get_record('block_dixeo_designer_structure', ['jobid' => $params['job_id']], '*', IGNORE_MISSING);
        if ($existing && (int) $existing->userid !== $ownerid) {
            throw new \moodle_exception('nopermissions', 'error');
        }

        // The course image may only reference the owner's own generated image, and module
        // types must be plain identifiers because the designer builds icon URLs from them.
        $sanitised = course_structure_sanitiser::sanitise(
            $decoded,
            static fn(string $url): bool => generated_image::get_owned_file($url, $ownerid) !== null
        );
        $structurejson = $sanitised === $decoded ? $params['structure'] : json_encode($sanitised);

        if ($existing) {
            $DB->set_field('block_dixeo_designer_structure', 'structure', $structurejson, ['id' => $existing->id]);
            $DB->set_field('block_dixeo_designer_structure', 'timecreated', time(), ['id' => $existing->id]);

            // A retry never replaces a running image job, so a repeated request buys at most one image.
            if (
                $params['retry_image']
                    && empty($existing->imagejobid)
                    && !empty($submission->courseid)
                    && policy::is_enabled(
                        policy::ENTITY_COURSE,
                        policy::ACTION_GENERATE,
                        dixeo_capability::image_policy_context_for_job($params['job_id'])
                    )
            ) {
                $service = \block_dixeo_designer\service\designer_service_factory::get_designer_service();
                $service->start_structure_image_generation($params['job_id'], $ownerid);
            }
            return ['success' => true];
        }

        // No record yet (e.g. designer opened before any structure saved); insert one.
        $DB->insert_record('block_dixeo_designer_structure', (object) [
            'jobid' => $params['job_id'],
            'userid' => $ownerid,
            'description' => '',
            'structure' => $structurejson,
            'timecreated' => time(),
        ]);

        if (
            policy::is_enabled(
                policy::ENTITY_COURSE,
                policy::ACTION_GENERATE,
                dixeo_capability::image_policy_context_for_job($params['job_id'])
            )
        ) {
            $service = \block_dixeo_designer\service\designer_service_factory::get_designer_service();
            $service->start_structure_image_generation($params['job_id'], $ownerid);
        }

        return ['success' => true];
    }

    /**
     * Web service return value definitions.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Success status'),
        ]);
    }
}
