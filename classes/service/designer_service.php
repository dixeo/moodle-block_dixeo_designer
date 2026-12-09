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

namespace block_dixeo_designer\service;

use block_dixeo_designer\event\draft_cancelled;
use block_dixeo_designer\event\course_finalized;
use block_dixeo_designer\event\generation_started;
use block_dixeo_designer\cancellation\cancellation_context;
use block_dixeo_designer\cancellation\cancellation_policy_resolver;
use block_dixeo_designer\local\dixeo_capability;
use block_dixeo_designer\local\generated_image;
use block_dixeo_designer\service\cache\prepare_progress_cache;
use block_dixeo_designer\service\remote\dixeo_remote_adapter;
use local_dixeo\external\response_factory;
use local_dixeo\repository\image\job_repository;
use local_dixeo\service\image\failure_message;
use local_dixeo\service\image\job_orchestrator;
use local_dixeo\service\image\policy;
use local_dixeo\service\image_generation_service;
use local_dixeo\service\image\poll\manager as poll_manager;
use local_dixeo\service\image\structure\structure_target;
use local_dixeo\service\image\structure\writer;
use block_dixeo_designer\service\structure\repository as structure_repository;
use block_dixeo_designer\service\submission\file_service as submission_file_service;
use block_dixeo_designer\service\submission\service as submission_service;
use block_dixeo_designer\workflow_constants;

/**
 * Designer workflow: start generation, poll status, finalize or cancel.
 *
 * Uses block repositories/services and local_dixeo API only (no persistence interface).
 *
 * @package    block_dixeo_designer
 * @copyright  2026 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class designer_service {
    /** @var submission_service */
    private submission_service $submissions;

    /** @var submission_file_service */
    private submission_file_service $files;

    /** @var structure_repository */
    private structure_repository $structures;

    /** @var designer_course_creation_service */
    private designer_course_creation_service $coursecreation;

    /** @var dixeo_remote_adapter */
    private dixeo_remote_adapter $remoteapi;

    /** @var \local_dixeo\service\job_service|null */
    private $jobservice;

    /** @var \local_dixeo\service\file_sync_service|null */
    private $filesyncservice;

    /** @var image_generation_service|null */
    private ?image_generation_service $imageservice = null;

    /**
     * Constructor with optional dependencies for unit tests and workflow orchestration.
     *
     * @param submission_service|null $submissions
     * @param submission_file_service|null $files
     * @param structure_repository|null $structures
     * @param designer_course_creation_service|null $coursecreation
     * @param dixeo_remote_adapter|null $remoteapi Remote structure-generation API adapter.
     * @param \local_dixeo\service\job_service|null $jobservice
     * @param \local_dixeo\service\file_sync_service|null $filesyncservice
     */
    public function __construct(
        ?submission_service $submissions = null,
        ?submission_file_service $files = null,
        ?structure_repository $structures = null,
        ?designer_course_creation_service $coursecreation = null,
        ?dixeo_remote_adapter $remoteapi = null,
        ?\local_dixeo\service\job_service $jobservice = null,
        ?\local_dixeo\service\file_sync_service $filesyncservice = null
    ) {
        $this->submissions = $submissions ?? new submission_service();
        $this->files = $files ?? new submission_file_service();
        $this->structures = $structures ?? new structure_repository();
        $this->coursecreation = $coursecreation ?? new designer_course_creation_service();
        $this->remoteapi = $remoteapi ?? new dixeo_remote_adapter();
        $this->jobservice = $jobservice;
        $this->filesyncservice = $filesyncservice;
    }

    /**
     * Prepare generation: create draft course, copy submission files into it, and trigger async file sync.
     * Remote structure generation is submitted only after file sync has started so the client can poll progress.
     *
     * @param string $jobid
     * @param int $userid
     * @param string $description
     * @param string|null $templateid
     * @return object { courseid: int, noop?: bool }
     */
    public function prepare_generation(string $jobid, int $userid, string $description, ?string $templateid): object {
        $existing = $this->submissions->get_submission($jobid);
        $this->require_submission_owner_or_siteadmin($existing, $userid);

        $this->cancel_existing_jobs_for_regeneration($jobid);

        $trimmeddescription = trim($description);
        $existinghasfiles = $existing
            && (int) $existing->userid === (int) $userid
            && !empty($existing->id)
            && count($this->files->get_files((int) $existing->id)) > 0;
        if ($trimmeddescription === '' && !$existinghasfiles) {
            throw new \moodle_exception('invalidinput', 'block_dixeo_designer');
        }

        $existingcourseid = ($existing && (int) $existing->userid === (int) $userid && !empty($existing->courseid))
            ? (int) $existing->courseid
            : null;

        $oldprompt = $existing->prompt ?? null;
        $oldtemplateid = $existing->templateid ?? null;

        $submission = $this->submissions->save_submission($jobid, $userid, $trimmeddescription, $templateid);
        $this->submissions->begin_sync_phase($submission);

        $newprompt = $submission->prompt ?? null;
        $newtemplateid = $submission->templateid ?? null;

        // Compute a deterministic manifest hash of the submission files.
        // Used to decide if we can reuse the existing draft course/vector store
        // without forcing a re-copy + re-sync.
        $submissionfiles = $this->files->get_files((int) $submission->id);
        $submissionfileshash = $this->compute_file_manifest_hash($submissionfiles);

        prepare_progress_cache::purge($jobid);

        if ($existingcourseid !== null) {
            global $DB;
            if (!$DB->record_exists('course', ['id' => $existingcourseid])) {
                // Corrupted/missing draft course reference: force clean draft recreation.
                $existingcourseid = null;
            }
        }

        if ($existingcourseid !== null) {
            $courseairepo = new \local_dixeo\repository\course_ai_repository();
            $courseai = $courseairepo->get_by_courseid($existingcourseid);

            $storedfilehash = $courseai->filehash ?? null;
            $filemanifestunchanged = $storedfilehash !== null && hash_equals((string) $storedfilehash, $submissionfileshash);

            $syncstatus = $courseai->syncstatus ?? null;
            $filesyncready = in_array((string) $syncstatus, ['synchronized', 'none'], true);

            // Reuse the existing draft course when the vector-store input is unchanged.
            if ($filemanifestunchanged && $filesyncready) {
                $this->submissions->set_draft_course_pending_sync($submission, $existingcourseid);

                $prompttemplateunchanged = ($oldprompt === $newprompt) && ($oldtemplateid === $newtemplateid);
                $structureexists = $this->structures->get_latest_structure($jobid) !== null;

                // Fast-path: identical prompt/template/files + structure already saved => no remote calls.
                if ($prompttemplateunchanged && $structureexists) {
                    $this->submissions->mark_status($submission, workflow_constants::SUBMISSION_STATUS_NOOP_GENERATION);
                    return (object) [
                        'courseid' => (int) $existingcourseid,
                        'noop' => true,
                    ];
                }

                return $this->complete_generation_start($submission, $userid, (int) $existingcourseid, $jobid);
            }
        }

        // Fallback to the current behavior (new draft course) when we cannot safely reuse.
        prepare_progress_cache::begin($jobid, !empty($submissionfiles), count($submissionfiles));

        $course = $this->coursecreation->create_draft_course($userid);
        $this->submissions->set_draft_course_pending_sync($submission, (int) $course->id);

        try {
            // Allow concurrent get_filesync_status polls while files are copied and trigger_sync runs.
            \core\session\manager::write_close();

            $this->files->copy_files_to_course_resources(
                (int) $submission->id,
                (int) $course->id,
                $userid,
                function (int $copied, int $total) use ($jobid): void {
                    prepare_progress_cache::set_copied($jobid, $copied);
                }
            );
            $this->coursecreation->enable_draft_file_sync((int) $course->id, $userid);
            prepare_progress_cache::purge($jobid);

            return $this->complete_generation_start($submission, $userid, (int) $course->id, $jobid);
        } catch (\Throwable $e) {
            prepare_progress_cache::purge($jobid);
            $this->coursecreation->delete_draft_course((int) $course->id);
            $this->submissions->clear_course($submission);
            throw $e;
        }
    }

    /**
     * Poll file sync status for the draft course associated with this job.
     *
     * @param string $jobid
     * @param int $userid
     * @return object { status, progresspercent, filestotal, filescompleted, errormessage, lastsynccompleted,
     *                  hassubmissionfiles, moodleprepareactive, moodlepreparepercent }
     */
    public function get_filesync_status(string $jobid, int $userid): object {
        $submission = $this->submissions->get_submission($jobid);
        if (!$submission || (int) $submission->userid !== $userid) {
            return $this->filesync_status_empty(false);
        }

        $hasfiles = $this->submission_has_source_files((int) $submission->id);
        $prep = prepare_progress_cache::get($jobid);

        if (($submission->status ?? '') !== workflow_constants::SUBMISSION_STATUS_SYNCING_FILES) {
            return $this->filesync_status_preparing($hasfiles, $prep);
        }

        if ($prep && !empty($prep['active'])) {
            return $this->filesync_status_preparing($hasfiles, $prep);
        }

        if (empty($submission->courseid)) {
            return $this->filesync_status_preparing($hasfiles, $prep);
        }

        $remote = $this->remoteapi->get_file_sync_progress((int) $submission->courseid);
        return $this->filesync_status_merge_prepare_fields($hasfiles, $prep, $remote);
    }

    /**
     * Whether the submission has uploaded source files.
     *
     * @param int $submissionid
     * @return bool
     */
    private function submission_has_source_files(int $submissionid): bool {
        return count($this->files->get_files($submissionid)) > 0;
    }

    /**
     * Build an empty file-sync status object before a draft course exists.
     *
     * @param bool $hasfiles
     * @return object
     */
    private function filesync_status_empty(bool $hasfiles): object {
        return (object) [
            'status' => 'preparing',
            'progresspercent' => null,
            'filestotal' => null,
            'filescompleted' => null,
            'uploadbytes' => null,
            'uploadbytestotal' => null,
            'errormessage' => null,
            'lastsynccompleted' => null,
            'hassubmissionfiles' => $hasfiles,
            'moodleprepareactive' => false,
            'moodlepreparepercent' => null,
        ];
    }

    /**
     * Build file-sync status while Moodle is still preparing the draft course.
     *
     * @param bool $hasfiles
     * @param array|null $prep
     * @return object
     */
    private function filesync_status_preparing(bool $hasfiles, ?array $prep): object {
        [$moodleactive, $moodlepct] = $this->filesync_moodle_prepare_state($hasfiles, $prep);
        return (object) [
            'status' => 'preparing',
            'progresspercent' => null,
            'filestotal' => null,
            'filescompleted' => null,
            'uploadbytes' => null,
            'uploadbytestotal' => null,
            'errormessage' => null,
            'lastsynccompleted' => null,
            'hassubmissionfiles' => $hasfiles,
            'moodleprepareactive' => $moodleactive,
            'moodlepreparepercent' => $moodlepct,
        ];
    }

    /**
     * Merge remote file-sync fields with Moodle prepare progress.
     *
     * @param bool $hasfiles
     * @param array|null $prep
     * @param object $remote
     * @return object
     */
    private function filesync_status_merge_prepare_fields(bool $hasfiles, ?array $prep, object $remote): object {
        [$moodleactive, $moodlepct] = $this->filesync_moodle_prepare_state($hasfiles, $prep);
        $remote->hassubmissionfiles = $hasfiles;
        $remote->moodleprepareactive = $moodleactive;
        $remote->moodlepreparepercent = $moodlepct;
        return $remote;
    }

    /**
     * Moodle copy phase: active while cache says files remain to be copied into the draft course.
     *
     * @param bool $hasfiles
     * @param array|null $prep
     * @return array{0:bool,1:float|null} [active, percent 0–100 or null]
     */
    private function filesync_moodle_prepare_state(bool $hasfiles, ?array $prep): array {
        if (!$hasfiles || !$prep || empty($prep['active'])) {
            return [false, null];
        }
        $total = (int) ($prep['moodle_total'] ?? 0);
        $copied = (int) ($prep['moodle_copied'] ?? 0);
        if ($total <= 0 || $copied >= $total) {
            return [false, null];
        }
        return [true, 100.0 * $copied / $total];
    }

    /**
     * Submit the remote structure generation job after file sync has started/completed.
     *
     * @param string $jobid
     * @param int $userid
     * @return object { remotejobid: string, courseid: int }
     */
    public function submit_structure_generation(string $jobid, int $userid): object {
        $submission = $this->submissions->get_submission($jobid);
        if (!$submission || (int) $submission->userid !== $userid || empty($submission->courseid)) {
            throw new \moodle_exception('invalidinput', 'block_dixeo_designer');
        }

        $lock = $this->acquire_job_lock($jobid);
        try {
            return $this->submit_structure_generation_locked($jobid, $userid);
        } finally {
            $lock->release();
        }
    }

    /**
     * Submit the remote structure job while the per-job lock is held, from a fresh read of the submission.
     *
     * @param string $jobid
     * @param int $userid
     * @return object { remotejobid: string, courseid: int }
     */
    private function submit_structure_generation_locked(string $jobid, int $userid): object {
        $submission = $this->submissions->get_submission($jobid);
        if (!$submission || (int) $submission->userid !== $userid || empty($submission->courseid)) {
            throw new \moodle_exception('invalidinput', 'block_dixeo_designer');
        }

        // No-op regenerate fast-path:
        // If prepare_generation detected identical submission inputs, skip any remote
        // structure job submission and let get_structure_status return the saved structure.
        if (!empty($submission->status) && $submission->status === workflow_constants::SUBMISSION_STATUS_NOOP_GENERATION) {
            $this->submissions->mark_status($submission, workflow_constants::SUBMISSION_STATUS_NOOP_COMPLETED);
            return (object) [
                'remotejobid' => '',
                'courseid' => (int) $submission->courseid,
            ];
        }

        if (($submission->status ?? '') !== workflow_constants::SUBMISSION_STATUS_SYNCING_FILES) {
            throw new \moodle_exception('invalidinput', 'block_dixeo_designer');
        }

        $instructions = trim((string) ($submission->prompt ?? ''));
        if ($instructions === '') {
            $instructions = get_string('designer_default_file_prompt', 'block_dixeo_designer');
        }
        if (\core_text::strlen($instructions) < workflow_constants::MIN_INSTRUCTIONS_LEN) {
            // The remote API requires instructions >= 20 characters.
            // If the user-provided prompt/description is too short, fall back to
            // the default file-based prompt to avoid remote validation errors.
            $defaultprompt = get_string('designer_default_file_prompt', 'block_dixeo_designer');
            $instructions = trim($instructions . ' ' . $defaultprompt);
        }

        $op = $this->remoteapi->submit_course_structure_generation(
            $instructions,
            $submission->templateid ?? null,
            (int) $submission->courseid
        );

        $this->submissions->set_draft_and_remote_job($submission, (int) $submission->courseid, $op->jobid);
        $this->submissions->mark_status($submission, workflow_constants::SUBMISSION_STATUS_GENERATING_STRUCTURE);

        return (object) [
            'remotejobid' => $op->jobid,
            'courseid' => (int) $submission->courseid,
        ];
    }

    /**
     * Get the status of the remote structure generation job.
     *
     * @param string $jobid
     * @param int $userid
     * @return object { status, progress, completed, failed, result, error }
     */
    public function get_structure_status(string $jobid, int $userid): object {
        $submission = $this->submissions->get_submission($jobid);
        if (
            $submission
            && (int) $submission->userid === $userid
            && ($submission->status ?? '') === workflow_constants::SUBMISSION_STATUS_NOOP_COMPLETED
        ) {
            $structurejson = $this->structures->get_latest_structure($jobid);
            if ($structurejson !== null) {
                $decoded = json_decode($structurejson, true);
                $result = is_array($decoded) ? $decoded : null;

                return (object) [
                    'status' => 'completed',
                    'progress' => 100,
                    'completed' => true,
                    'failed' => false,
                    'result' => $result,
                    'error' => null,
                ];
            }
        }

        if (!$submission || (int) $submission->userid !== $userid || empty($submission->remotejobid)) {
            return (object) [
                'status' => 'unknown',
                'progress' => 0,
                'completed' => false,
                'failed' => false,
                'result' => null,
                'error' => null,
            ];
        }

        if (!empty($submission->courseid)) {
            dixeo_capability::require_generate_for_course((int) $submission->courseid);
        }

        $jobstatus = $this->remoteapi->get_job_status(
            $submission->remotejobid,
            (int) $submission->courseid,
            $userid
        );
        $result = $jobstatus->result;
        if (is_string($result)) {
            $decoded = json_decode($result, true);
            $result = is_array($decoded) ? $decoded : null;
        }

        // Provider error text never reaches the browser: a failed job reports a local_dixeo string.
        $error = null;
        if ($jobstatus->is_failed()) {
            $client = response_factory::client_job_status($jobstatus);
            $error = $client['error']['detail'] ?? get_string('error:unexpected', 'local_dixeo');
        }

        return (object) [
            'status' => $jobstatus->status,
            'progress' => $jobstatus->progress,
            'completed' => $jobstatus->is_completed(),
            'failed' => $jobstatus->is_failed(),
            'result' => $jobstatus->is_completed() ? $result : null,
            'error' => $error,
        ];
    }

    /**
     * Finalize the draft course after structure is ready.
     *
     * @param string $jobid
     * @param int $userid
     * @param bool $createcourse
     * @param string $finalizemode
     * @return \stdClass|null
     */
    public function finalize_course(string $jobid, int $userid, bool $createcourse, string $finalizemode = ''): ?\stdClass {
        $submission = $this->submissions->get_submission($jobid);
        if (!$submission || (int) $submission->userid !== $userid) {
            return null;
        }

        if (!$createcourse) {
            return $this->finalize_course_run($submission, $jobid, $userid, false, $finalizemode);
        }

        // Taken before the progress reset, so a second request cannot reset a running finalize or clear its cancel flag.
        $lock = $this->acquire_job_lock($jobid);
        try {
            return $this->finalize_course_run($submission, $jobid, $userid, true, $finalizemode);
        } finally {
            $lock->release();
        }
    }

    /**
     * Take the per-job lock for a paid start, or stop when another request holds it.
     *
     * @param string $jobid Designer job id.
     * @return \core\lock\lock
     * @throws \moodle_exception designer_error_job_in_progress
     */
    private function acquire_job_lock(string $jobid): \core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('block_dixeo_designer')->get_lock('job_' . $jobid, 0);
        if (!$lock) {
            throw new \moodle_exception('designer_error_job_in_progress', 'block_dixeo_designer');
        }
        return $lock;
    }

    /**
     * Body of {@see finalize_course()} after the owner check; holds the per-job lock when it creates the course.
     *
     * @param \stdClass $submission Submission owned by the acting user.
     * @param string $jobid
     * @param int $userid
     * @param bool $createcourse
     * @param string $finalizemode
     * @return \stdClass|null
     */
    private function finalize_course_run(
        \stdClass $submission,
        string $jobid,
        int $userid,
        bool $createcourse,
        string $finalizemode
    ): ?\stdClass {
        if ($createcourse && $finalizemode !== '') {
            $cache = \cache::make('block_dixeo_designer', 'finalize_progress');
            $existing = $cache->get($jobid);
            $merged = is_array($existing) ? array_merge($existing, [
                'generation_mode' => $finalizemode,
                'owner_userid' => $userid,
                'cancelled' => false,
                'phase' => '',
                'section_index' => 0,
                'section_total' => 0,
                'module_index' => 0,
                'module_total' => 0,
                'courseid' => 0,
                'coursename' => '',
                'current_fill_jobid' => '',
                'active_jobids' => [],
            ]) : [
                'generation_mode' => $finalizemode,
                'owner_userid' => $userid,
                'cancelled' => false,
                'phase' => '',
                'section_index' => 0,
                'section_total' => 0,
                'module_index' => 0,
                'module_total' => 0,
                'courseid' => 0,
                'coursename' => '',
                'current_fill_jobid' => '',
                'active_jobids' => [],
            ];
            $cache->set($jobid, $merged);
        }

        // The structure a course is built from must belong to the submission owner.
        $structurerow = $this->structures->get_by_jobid($jobid);
        if ($structurerow && (int) $structurerow->userid !== (int) $submission->userid) {
            throw new \moodle_exception('nopermissions', 'error');
        }

        $structurejson = $this->structures->get_latest_structure($jobid);
        if ($structurejson !== null) {
            $result = json_decode($structurejson, true);
            $result = is_array($result) ? $result : [];
        } else {
            $cache = \cache::make('block_dixeo_designer', 'finalize_progress');
            $progress = $cache->get($jobid);
            if (is_array($progress) && !empty($progress['cancelled'])) {
                return null;
            }
            if (!empty($submission->courseid)) {
                dixeo_capability::require_generate_for_course((int) $submission->courseid);
            }
            $jobstatus = $this->remoteapi->get_job_status(
                $submission->remotejobid,
                (int) $submission->courseid,
                $userid
            );
            if (!$jobstatus->is_completed() || empty($jobstatus->result)) {
                return null;
            }
            $result = $jobstatus->result;
            if (is_string($result)) {
                $decoded = json_decode($result, true);
                $result = is_array($decoded) ? $decoded : [];
            }
            $this->structures->save_structure($jobid, $userid, $submission->prompt ?? '', $result);
        }

        if ($createcourse) {
            $structurevalidator = new \local_dixeo\service\designer_structure_finalize_validation_service();
            $structurevalidationerrors = $structurevalidator->validate($result);
            if ($structurevalidationerrors !== []) {
                throw new \moodle_exception(
                    'designerstructurevalidate_failed',
                    'local_dixeo',
                    '',
                    (object) ['details' => implode("\n\n", $structurevalidationerrors)]
                );
            }
        }

        if (!$createcourse) {
            return null;
        }

        // Re-fetch: user may have cancelled; submission state may have changed concurrently.
        global $DB;
        $submission = $this->submissions->get_submission($jobid);
        if (!$submission || (int) $submission->userid !== $userid) {
            return null;
        }

        $draftcourseid = !empty($submission->courseid) ? (int) $submission->courseid : 0;
        $draftcourseexists = $draftcourseid > 0 && $DB->record_exists('course', ['id' => $draftcourseid]);

        // Self-heal: when structure exists but draft is missing/corrupted, recreate draft and continue.
        if (!$draftcourseexists) {
            $draftcourse = $this->coursecreation->create_draft_course($userid);
            $draftcourseid = (int) $draftcourse->id;
            $this->submissions->set_draft_and_remote_job($submission, $draftcourseid, $submission->remotejobid ?? null);

            // Self-heal preflight must recreate the same prerequisites as generation:
            // copy uploaded files into course resources, wait for sync readiness,
            // then sync files to remote vector store before module filling.
            $this->files->copy_files_to_course_resources((int) $submission->id, $draftcourseid, $userid);
            $this->coursecreation->enable_draft_file_sync_and_wait($draftcourseid, $userid);
            $this->sync_submission_files_to_remote((int) $submission->id, $jobid, $draftcourseid);
        }

        $this->queue_finalize_course_image_tracking($jobid, $userid, $draftcourseid, $finalizemode, $result);

        $course = $this->coursecreation->finalize_draft_course(
            $draftcourseid,
            $result,
            $userid,
            $jobid
        );

        // Defensive guard: if course finalization did not produce a course,
        // do not attach/delete the submission.
        if (!$course || empty($course->id)) {
            return null;
        }

        // Defensive safeguard: finalized courses must never keep the draft idnumber marker.
        if (strpos((string) ($course->idnumber ?? ''), designer_course_creation_service::IDNUMBER_DRAFT_PREFIX) === 0) {
            $DB->set_field('course', 'idnumber', '', ['id' => (int) $course->id]);
            $course->idnumber = '';
        }

        // Generation keeps Dixeo and File Sync on so source files are indexed. The finished course
        // then follows the new-course defaults: Off pauses sync without deleting indexed files, and
        // a course that ends with Dixeo on gets its Dixeo blocks.
        try {
            (new \local_dixeo\service\course_dixeo_service())->finish_generation(
                \context_course::instance((int) $course->id),
                $userid
            );
        } catch (\Throwable $e) {
            debugging(
                'finalize_course: failed to apply the new-course defaults: ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
        }

        $this->submissions->attach_course($submission, (int) $course->id);

        course_finalized::create_from_submission($submission, $userid, (int) $course->id, $jobid)->trigger();

        // After a successful generation, delete the submission so revisiting
        // the designer with the same id results in a clean designer.
        $this->submissions->delete_submission($jobid, $userid);
        $this->structures->delete_by_jobid($jobid);

        return $course;
    }

    /**
     * Cancel the current draft workflow and clean submission state.
     *
     * Policy is resolved via {@see cancellation_policy_resolver} from context (saved structure,
     * footer/hard delete, quick mode). Execution order: cancel remote jobs, file sync (purge the
     * Dixeo files of a draft course that is about to be deleted, otherwise disable sync), course
     * cleanup (delete course, or strip generated modules and restore draft metadata), structure
     * rows, submission row or draft reset. See docs/cancellation-decision-matrix.yml.
     * The finalize-progress cache keeps a cancelled flag so in-flight finalize
     * requests can observe cancellation and stop safely.
     *
     * @param string $jobid
     * @param int $userid
     * @param bool $deletestructure Force deleting saved structure versions.
     * @return bool
     */
    public function cancel_draft(string $jobid, int $userid, bool $deletestructure = false): bool {
        $submission = $this->submissions->get_submission($jobid);
        if (!$submission || (int) $submission->userid !== $userid) {
            return false;
        }

        $courseid = !empty($submission->courseid) ? (int) $submission->courseid : null;
        $remotejobid = !empty($submission->remotejobid) ? $submission->remotejobid : null;
        $structurerec = $this->structures->get_by_jobid($jobid);
        $lateststructure = $this->structures->get_latest_structure($jobid);
        $hasstructure = $structurerec !== null
            || ($lateststructure !== null && $lateststructure !== '');

        $cache = \cache::make('block_dixeo_designer', 'finalize_progress');
        $progressdata = $cache->get($jobid);
        $generationmode = is_array($progressdata) && !empty($progressdata['generation_mode'])
            ? (string) $progressdata['generation_mode']
            : '';
        $currentfilljobid = null;
        $trackedjobids = [];
        if (is_array($progressdata) && !empty($progressdata['current_fill_jobid'])) {
            $currentfilljobid = $progressdata['current_fill_jobid'];
        }
        if (is_array($progressdata) && !empty($progressdata['active_jobids']) && is_array($progressdata['active_jobids'])) {
            $trackedjobids = $progressdata['active_jobids'];
        }

        $jobstocancel = [];
        if ($currentfilljobid !== null && $currentfilljobid !== '') {
            $jobstocancel[] = $currentfilljobid;
        }
        if ($remotejobid !== null && $remotejobid !== '') {
            $jobstocancel[] = $remotejobid;
        }
        if ($structurerec && !empty($structurerec->imagejobid)) {
            $jobstocancel[] = (string) $structurerec->imagejobid;
        }
        foreach ($trackedjobids as $trackedjobid) {
            if (is_string($trackedjobid) && $trackedjobid !== '') {
                $jobstocancel[] = $trackedjobid;
            }
        }
        $jobstocancel = array_values(array_unique($jobstocancel));

        $ctx = new cancellation_context($hasstructure, $deletestructure, $generationmode);
        $plan = cancellation_policy_resolver::resolve($ctx);

        $mergedprogress = array_merge(is_array($progressdata) ? $progressdata : [], ['cancelled' => true]);
        // Always reset finalize counters on cancel to avoid stale "module X/Y" from a previous run.
        $mergedprogress['phase'] = '';
        $mergedprogress['section_index'] = 0;
        $mergedprogress['section_total'] = 0;
        $mergedprogress['module_index'] = 0;
        $mergedprogress['module_total'] = 0;
        $mergedprogress['courseid'] = 0;
        $mergedprogress['coursename'] = '';
        $mergedprogress['current_fill_jobid'] = '';
        $mergedprogress['active_jobids'] = [];
        $cache->set($jobid, $mergedprogress);

        if (!empty($jobstocancel) && $this->jobservice !== null) {
            foreach ($jobstocancel as $jobidtocancel) {
                $this->cancel_hub_job($jobidtocancel, $courseid, $userid);
            }
        }

        if ($structurerec) {
            $this->structures->set_image_state($jobid, null, 'cancelled', null);
        }

        if ($courseid !== null) {
            poll_manager::delete_queued(structure_target::course_overview($courseid));
        }

        // The file step runs while the course still exists, so a course that is about to be
        // deleted never leaves its source files at Dixeo.
        if ($courseid !== null) {
            if ($plan->deletedraftcourse && $plan->removefilesondisablesync) {
                $this->purge_draft_course_files($courseid, $userid);
            } else if ($plan->disablefilesync && $this->filesyncservice !== null) {
                try {
                    $this->filesyncservice->disable_sync($courseid, $userid, $plan->removefilesondisablesync);
                } catch (\Throwable $e) {
                    debugging('cancel_draft: failed to disable file sync: ' . $e->getMessage(), DEBUG_DEVELOPER);
                }
            }
        }

        if ($plan->deletedraftcourse && $courseid !== null) {
            $this->coursecreation->delete_draft_course($courseid, true);
        } else if ($plan->deletegeneratedmodulesonly && $courseid !== null) {
            $this->coursecreation->delete_generated_content_modules_preserving_uploads($courseid);
            if ($plan->restoredraftcoursemetadata) {
                $this->coursecreation->restore_draft_course_metadata_after_cancel($courseid);
            }
        }

        if ($plan->deletestructurerows) {
            $this->structures->delete_by_jobid($jobid);
        }
        if ($plan->deletesubmissionrow) {
            $this->submissions->delete_submission($jobid, $userid);
        } else if ($plan->resetsubmissiontodraft) {
            if ($plan->deletedraftcourse) {
                $submission->courseid = null;
            }
            $submission->remotejobid = null;
            $this->submissions->mark_status($submission, workflow_constants::SUBMISSION_STATUS_DRAFT);
        }

        draft_cancelled::create_from_submission($submission, $userid, $deletestructure, $jobid)->trigger();

        return true;
    }

    /**
     * Delete the Dixeo files of a draft course before the course itself is deleted.
     *
     * The purge is synchronous. When it fails, or when no file sync service is available, the
     * deletion is handed to the {@see \block_dixeo_designer\task\erase_remote_data} task, which
     * works for a deleted course and owns retry and alerting. Failures are logged for developers
     * only and never stop the cancel.
     *
     * @param int $courseid Draft course id.
     * @param int $userid Acting user id.
     * @return void
     */
    private function purge_draft_course_files(int $courseid, int $userid): void {
        if ($this->filesyncservice !== null) {
            try {
                $this->filesyncservice->purge_course_files($courseid, $userid);
                return;
            } catch (\Throwable $e) {
                debugging('cancel_draft: remote file deletion failed, queued for retry: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }

        try {
            \block_dixeo_designer\task\erase_remote_data::queue($userid, [], [$courseid]);
        } catch (\Throwable $e) {
            debugging('cancel_draft: failed to queue the remote file deletion: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Record generation start and return the prepare_generation result object.
     *
     * @param \stdClass $submission Submission row.
     * @param int $userid Acting user id.
     * @param int $draftcourseid Draft course id.
     * @param string $jobid Designer submission job id.
     * @return object { courseid: int, noop: false }
     */
    private function complete_generation_start(\stdClass $submission, int $userid, int $draftcourseid, string $jobid): object {
        generation_started::create_from_submission($submission, $userid, $draftcourseid, $jobid)->trigger();

        return (object) [
            'courseid' => $draftcourseid,
            'noop' => false,
        ];
    }

    /**
     * Push local uploaded files into the remote vector store so structure generation can use the same inputs.
     *
     * @param int $submissionid
     * @param string $jobid
     * @param int $courseid
     * @return void
     */
    private function sync_submission_files_to_remote(int $submissionid, string $jobid, int $courseid): void {
        $files = $this->files->get_files($submissionid);
        $this->remoteapi->sync_files_to_remote($jobid, $files, $courseid);
    }

    /**
     * Compute SHA-256 hash of the submission files manifest.
     * Mirrors local_dixeo file_sync_service::compute_file_manifest_hash().
     *
     * @param \stored_file[] $files
     * @return string
     */
    private function compute_file_manifest_hash(array $files): string {
        $entries = [];

        foreach ($files as $file) {
            $entries[] = $file->get_contenthash() . '|' . $file->get_filename();
        }

        sort($entries);

        return hash('sha256', implode("\n", $entries));
    }

    /**
     * Start async image generation for the stored structure/job.
     *
     * @param string $jobid
     * @param int $userid
     * @return array{started: bool, status: string, image: ?string, error: ?string}
     */
    public function start_structure_image_generation(string $jobid, int $userid): array {
        $submission = $this->submissions->get_submission($jobid);
        if (!$submission || (int) $submission->userid !== $userid || empty($submission->courseid)) {
            throw new \moodle_exception('invalidinput', 'block_dixeo_designer');
        }
        $structure = $this->structures->get_by_jobid($jobid);
        if (!$structure) {
            throw new \moodle_exception('structurenotfound', 'block_dixeo_designer');
        }

        policy::assert_enabled(
            policy::ENTITY_COURSE,
            policy::ACTION_GENERATE,
            \context_course::instance((int) $submission->courseid)
        );
        $this->cancel_image_job_if_running(
            $structure->imagejobid ?? null,
            (int) $submission->courseid,
            $userid
        );

        $decoded = json_decode((string) $structure->structure, true);
        [$payloadtitle, $payloadsummary] = is_array($decoded)
            ? $this->resolve_image_payload_from_structure_result($decoded)
            : [null, null];

        $operation = $this->get_image_service()->submit_course_image_job(
            (int) $submission->courseid,
            image_generation_service::DEFAULT_SIZE,
            image_generation_service::DEFAULT_QUALITY,
            $payloadtitle,
            $payloadsummary
        );
        $this->structures->set_image_state($jobid, (string) $operation->jobid, 'pending', null);
        $coursetarget = structure_target::course_overview((int) $submission->courseid);
        poll_manager::delete_queued($coursetarget);
        job_orchestrator::submit_and_queue($coursetarget, (string) $operation->jobid, $userid);

        return [
            'started' => true,
            'status' => 'pending',
            'image' => $this->extract_structure_image($structure->structure),
            'error' => null,
        ];
    }

    /**
     * Start the first course image of a structure, unless the user has not accepted the current Dixeo Terms of Use.
     *
     * Status reads call this, so they keep working after the terms are withdrawn.
     *
     * @param string $jobid Designer job id.
     * @param int $userid Structure owner.
     * @return bool True when a generation was started.
     */
    public function auto_start_structure_image(string $jobid, int $userid): bool {
        try {
            $this->start_structure_image_generation($jobid, $userid);
            return true;
        } catch (\local_dixeo\exception\consent_required_exception $e) {
            return false;
        }
    }

    /**
     * Start async image edit job using current structure image as base.
     *
     * @param string $jobid
     * @param int $userid
     * @param string $instructions
     * @return array{started: bool, status: string, image: ?string, error: ?string}
     */
    public function start_structure_image_edit(string $jobid, int $userid, string $instructions): array {
        $instructions = trim($instructions);
        if ($instructions === '') {
            throw new \moodle_exception('invalidinput', 'block_dixeo_designer');
        }
        $submission = $this->submissions->get_submission($jobid);
        if (!$submission || (int) $submission->userid !== $userid || empty($submission->courseid)) {
            throw new \moodle_exception('invalidinput', 'block_dixeo_designer');
        }
        $structure = $this->structures->get_by_jobid($jobid);
        if (!$structure) {
            throw new \moodle_exception('structurenotfound', 'block_dixeo_designer');
        }

        policy::assert_enabled(
            policy::ENTITY_COURSE,
            policy::ACTION_EDIT,
            \context_course::instance((int) $submission->courseid)
        );

        $currentimage = $this->extract_structure_image($structure->structure);
        $currentfile = $currentimage ? generated_image::get_owned_file($currentimage, $userid) : null;
        if (!$currentfile) {
            throw new \moodle_exception('invalidinput', 'block_dixeo_designer');
        }
        $this->cancel_image_job_if_running(
            $structure->imagejobid ?? null,
            (int) $submission->courseid,
            $userid
        );

        $imagesbase64 = [base64_encode($currentfile->get_content())];

        $operation = $this->get_image_service()->submit_course_image_edit_job(
            (int) $submission->courseid,
            $imagesbase64,
            $instructions,
            image_generation_service::DEFAULT_SIZE,
            image_generation_service::DEFAULT_QUALITY
        );
        $this->structures->set_image_state($jobid, (string) $operation->jobid, 'pending', null);
        $coursetarget = structure_target::course_overview((int) $submission->courseid);
        poll_manager::delete_queued($coursetarget);
        job_orchestrator::submit_and_queue($coursetarget, (string) $operation->jobid, $userid);

        return [
            'started' => true,
            'status' => 'pending',
            'image' => $currentimage,
            'error' => null,
        ];
    }

    /**
     * Poll image generation/edit status and persist final image URL when complete.
     *
     * @param string $jobid
     * @param int $userid
     * @return array{status: string, completed: bool, failed: bool, image: ?string, error: ?string}
     */
    public function get_structure_image_status(string $jobid, int $userid): array {
        $submission = $this->submissions->get_submission($jobid);
        if (!$submission || (int) $submission->userid !== $userid) {
            throw new \moodle_exception('invalidinput', 'block_dixeo_designer');
        }
        $structure = $this->structures->get_by_jobid($jobid);
        if (!$structure) {
            throw new \moodle_exception('structurenotfound', 'block_dixeo_designer');
        }

        $image = $this->extract_structure_image($structure->structure);
        $status = (string) ($structure->imagestatus ?? '');
        $imagejobid = (string) ($structure->imagejobid ?? '');

        if ($imagejobid === '') {
            // A read starts only the first image of a newly generated structure, which has no image state yet.
            // Failed, cancelled and completed states are returned as stored; restarting is an explicit write.
            if (
                $status === '' && !$image && !empty($submission->courseid)
                    && policy::is_enabled(
                        policy::ENTITY_COURSE,
                        policy::ACTION_GENERATE,
                        \context_course::instance((int) $submission->courseid)
                    )
                    && $this->auto_start_structure_image($jobid, $userid)
            ) {
                return [
                    'status' => 'pending',
                    'completed' => false,
                    'failed' => false,
                    'image' => null,
                    'error' => null,
                ];
            }
            return [
                'status' => $status !== '' ? $status : ($image ? 'completed' : 'idle'),
                'completed' => (bool) $image,
                'failed' => $status === 'failed',
                'image' => $image,
                'error' => self::present_image_error(
                    isset($structure->imageerror) ? (string) $structure->imageerror : null
                ),
            ];
        }

        $jobstatus = $this->get_job_service()->get_job_status(
            $imagejobid,
            (int) $submission->courseid,
            $userid
        );
        if ($jobstatus->is_completed()) {
            $imageurl = $this->persist_generated_image($jobid, (array) ($jobstatus->result ?? []), (int) $userid);
            $this->structures->set_image_state($jobid, null, 'completed', null);
            return [
                'status' => 'completed',
                'completed' => true,
                'failed' => false,
                'image' => $imageurl,
                'error' => null,
            ];
        }

        if ($jobstatus->is_failed()) {
            $stored = self::image_failure_for_storage($jobstatus);
            $this->structures->set_image_state($jobid, null, 'failed', $stored);
            return [
                'status' => 'failed',
                'completed' => false,
                'failed' => true,
                'image' => $image,
                'error' => self::present_image_error($stored),
            ];
        }

        $mappedstatus = $jobstatus->is_processing() ? 'processing' : 'pending';
        $this->structures->set_image_state($jobid, $imagejobid, $mappedstatus, null);
        return [
            'status' => $mappedstatus,
            'completed' => false,
            'failed' => false,
            'image' => $image,
            'error' => null,
        ];
    }

    /**
     * Choose what to store for a failed course image job: the known API code, never the provider sentence.
     *
     * @param \local_dixeo\dto\job_status $jobstatus Failed image job.
     * @return string
     */
    private static function image_failure_for_storage(\local_dixeo\dto\job_status $jobstatus): string {
        return failure_message::for_storage($jobstatus->errorcode);
    }

    /**
     * Translate a stored image failure code for the current user.
     *
     * An empty value stays empty so a structure with no image error does not
     * show the generic failure sentence.
     *
     * @param string|null $stored Code or sentence saved on the structure.
     * @return string|null
     */
    private static function present_image_error(?string $stored): ?string {
        if ($stored === null || $stored === '') {
            return null;
        }

        return failure_message::for_display($stored);
    }

    /**
     * Ensure the acting user owns the submission or is a site administrator.
     *
     * @param \stdClass|null $submission Existing submission row, if any.
     * @param int $userid Acting user id.
     * @return void
     */
    private function require_submission_owner_or_siteadmin(?\stdClass $submission, int $userid): void {
        if ($submission && (int) $submission->userid !== $userid && !is_siteadmin()) {
            throw new \moodle_exception('nopermissions', 'error');
        }
    }

    /**
     * Best-effort cancellation of stale jobs when user starts regeneration.
     *
     * @param string $jobid
     * @return void
     */
    private function cancel_existing_jobs_for_regeneration(string $jobid): void {
        $submission = $this->submissions->get_submission($jobid);
        if ($submission && !empty($submission->remotejobid) && $this->jobservice !== null) {
            $this->cancel_hub_job(
                (string) $submission->remotejobid,
                !empty($submission->courseid) ? (int) $submission->courseid : null,
                (int) $submission->userid
            );
        }

        $structure = $this->structures->get_by_jobid($jobid);
        if ($structure) {
            if (!empty($structure->imagejobid)) {
                $courseid = ($submission && !empty($submission->courseid)) ? (int) $submission->courseid : null;
                $ownerid = $submission ? (int) $submission->userid : 0;
                $this->cancel_image_job_if_running((string) $structure->imagejobid, $courseid, $ownerid);
            }
            // The regenerated structure gets its first image on the next status read, like a new one.
            $this->structures->set_image_state($jobid, null, null, null);
        }

        if ($submission && !empty($submission->courseid)) {
            poll_manager::delete_queued(structure_target::course_overview((int) $submission->courseid));
        }
    }

    /**
     * Queue background polling for course image jobs across finalize (structure row is removed after success).
     *
     * @param string $jobid
     * @param int $userid
     * @param int $draftcourseid
     * @param string $finalizemode
     * @param array $structureresult Structure payload (same shape as finalize_course $result);
     *                              used for quick-mode image title/summary overrides.
     * @return void
     */
    private function queue_finalize_course_image_tracking(
        string $jobid,
        int $userid,
        int $draftcourseid,
        string $finalizemode,
        array $structureresult = []
    ): void {
        if ($draftcourseid < 1) {
            return;
        }

        $struct = $this->structures->get_by_jobid($jobid);
        $mode = trim($finalizemode);

        if ($mode === 'quick') {
            if (
                !policy::is_enabled(
                    policy::ENTITY_COURSE,
                    policy::ACTION_GENERATE,
                    \context_course::instance($draftcourseid)
                )
            ) {
                return;
            }
            $coursetarget = structure_target::course_overview($draftcourseid);
            if ($struct && !empty($struct->imagejobid)) {
                $this->cancel_image_job_if_running((string) $struct->imagejobid, $draftcourseid, $userid);
            }
            try {
                // The cancelled job keeps its local row, which would lock the target for the new cover job.
                $previousjob = job_repository::get_active_job($coursetarget);
                if ($previousjob) {
                    job_repository::delete_job((int) $previousjob->id);
                }
                [$payloadtitle, $payloadsummary] = $this->resolve_image_payload_from_structure_result($structureresult);
                $operation = $this->get_image_service()->submit_course_image_job(
                    $draftcourseid,
                    image_generation_service::DEFAULT_SIZE,
                    image_generation_service::DEFAULT_QUALITY,
                    $payloadtitle,
                    $payloadsummary
                );
                $imagejobid = (string) $operation->jobid;
                if ($struct) {
                    $this->structures->set_image_state($jobid, $imagejobid, 'pending', null);
                }
                job_orchestrator::submit_and_queue($coursetarget, $imagejobid, $userid);
            } catch (\Throwable $e) {
                debugging('designer_service: quick finalize image submit failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
            return;
        }

        if (!$struct) {
            return;
        }

        $imagejobid = trim((string) ($struct->imagejobid ?? ''));
        $status = (string) ($struct->imagestatus ?? '');

        // In-flight remote image job: poll until complete; the adhoc task applies bytes from the API result.
        if ($imagejobid !== '' && !in_array($status, ['completed', 'failed', 'cancelled'], true)) {
            $coursetarget = structure_target::course_overview($draftcourseid);
            job_orchestrator::submit_and_queue($coursetarget, $imagejobid, $userid);
            return;
        }

        // Two-step flow: after the UI persists the JPEG to pluginfile, imagejobid is empty but the
        // structure holds the URL — copy those bytes onto the draft course overview.
        $structureimage = $this->extract_structure_image($struct->structure);
        if ($structureimage === null || $structureimage === '') {
            return;
        }
        try {
            $this->try_apply_designer_saved_image_to_course($draftcourseid, $structureimage, $userid);
        } catch (\Throwable $e) {
            debugging('designer_service: apply persisted structure image to course failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Best-effort cancel of a running structure image job.
     *
     * @param string|null $imagejobid Remote image job UUID.
     * @param int|null $courseid Draft course id when known.
     * @param int $userid Submission owner id.
     * @return void
     */
    private function cancel_image_job_if_running(?string $imagejobid, ?int $courseid, int $userid): void {
        $this->cancel_hub_job((string) ($imagejobid ?? ''), $courseid, $userid);
    }

    /**
     * Cancel a remote Dixeo job with course and owner binding when available.
     *
     * @param string $remotejobid Remote job UUID.
     * @param int|null $courseid Draft course id.
     * @param int $userid Acting user id (submission owner).
     * @return void
     */
    private function cancel_hub_job(string $remotejobid, ?int $courseid, int $userid): void {
        if ($remotejobid === '' || $this->jobservice === null) {
            return;
        }
        if ($courseid === null || $courseid <= 0 || $userid <= 0) {
            return;
        }
        try {
            $this->jobservice->cancel_job($remotejobid, $courseid, $userid);
        } catch (\Throwable $e) {
            debugging('cancel_hub_job failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Resolve the shared Dixeo job service.
     *
     * @return \local_dixeo\service\job_service
     */
    private function get_job_service(): \local_dixeo\service\job_service {
        if ($this->jobservice instanceof \local_dixeo\service\job_service) {
            return $this->jobservice;
        }
        return \local_dixeo\external\service_factory::get_job_service();
    }

    /**
     * Resolve the course image generation service.
     *
     * @return image_generation_service
     */
    private function get_image_service(): image_generation_service {
        if ($this->imageservice === null) {
            $this->imageservice = new image_generation_service(
                $this->get_job_service(),
                null,
                null,
                'block_dixeo_designer'
            );
        }
        return $this->imageservice;
    }

    /**
     * Title and summary for image API from designer structure (aligned with finalize_draft_course mapping).
     *
     * When the inner payload is missing or invalid, returns [null, null] so the image service uses DB fields.
     *
     * @param array $result Decoded structure root (may include course_structure).
     * @return array{0: ?string, 1: ?string} Override title and summary; null pair means use course row.
     */
    private function resolve_image_payload_from_structure_result(array $result): array {
        $data = $result['course_structure'] ?? $result;
        if (!is_array($data)) {
            return [null, null];
        }

        $title = isset($data['title']) && is_string($data['title']) ? trim($data['title']) : '';
        if ($title === '') {
            $title = get_string('blocktitle', 'block_dixeo_designer');
        }

        $summary = $data['summary'] ?? '';
        $summary = is_string($summary) ? $summary : '';

        return [$title, $summary];
    }

    /**
     * Extract the course image URL from saved structure JSON.
     *
     * @param string $structurejson
     * @return string|null
     */
    private function extract_structure_image(string $structurejson): ?string {
        $decoded = json_decode($structurejson, true);
        if (!is_array($decoded)) {
            return null;
        }
        if (!empty($decoded['course_structure']['image']) && is_string($decoded['course_structure']['image'])) {
            return $decoded['course_structure']['image'];
        }
        if (!empty($decoded['image']) && is_string($decoded['image'])) {
            return $decoded['image'];
        }
        return null;
    }

    /**
     * Copy the owner's designer-generated image onto the course overview file area.
     *
     * Any URL that is not the owner's generated image is ignored.
     *
     * @param int $courseid
     * @param string $imageurl
     * @param int $userid Submission owner.
     * @return void
     */
    private function try_apply_designer_saved_image_to_course(int $courseid, string $imageurl, int $userid): void {
        $file = generated_image::get_owned_file($imageurl, $userid);
        if (!$file) {
            return;
        }
        $binary = $file->get_content();
        if ($binary === '') {
            return;
        }
        writer::apply_image_binary_to_course_overview($courseid, $binary, $userid);
    }

    /**
     * Persist generated base64 image and return pluginfile URL.
     *
     * @param string $jobid
     * @param array $result
     * @param int $userid
     * @return string
     */
    private function persist_generated_image(string $jobid, array $result, int $userid): string {
        $binary = \local_dixeo\service\image\result_helper::extract_image_binary_from_result($result);
        if ($binary === '') {
            throw new \moodle_exception('designer_image_generate_unavailable', 'block_dixeo_designer');
        }

        $context = \context_system::instance();
        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'block_dixeo_designer', 'generated_images', $userid);
        // Unique filename so the pluginfile URL changes each generation (avoids stale browser cache).
        $safejob = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $jobid);
        $filename = sprintf(
            'course-image-%s-%d-%03d.jpg',
            $safejob,
            time(),
            random_int(0, 999)
        );
        $file = $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'block_dixeo_designer',
            'filearea' => 'generated_images',
            'itemid' => $userid,
            'filepath' => '/',
            'filename' => $filename,
        ], $binary);

        $url = \moodle_url::make_pluginfile_url(
            $context->id,
            'block_dixeo_designer',
            'generated_images',
            $userid,
            '/',
            $filename
        )->out(false);

        $this->structures->set_structure_image($jobid, $url);

        return $url;
    }
}
