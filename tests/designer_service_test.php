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

namespace block_dixeo_designer;

defined('MOODLE_INTERNAL') || die();

global $CFG;

use advanced_testcase;
use block_dixeo_designer\service\designer_service;
use block_dixeo_designer\service\designer_course_creation_service;
use local_dixeo\dto\operation_result;
use local_dixeo\repository\image\job_repository;
use local_dixeo\service\image\policy;
use local_dixeo\service\image\structure\structure_target;
use local_dixeo\service\image_generation_service;

/**
 * Tests for designer_service finalization behavior.
 *
 * @package    block_dixeo_designer
 * @category   test
 * @copyright  2026 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_dixeo_designer\service\designer_service
 */
final class designer_service_test extends advanced_testcase {
    /** @var \stdClass */
    private $user;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        $this->user = $this->getDataGenerator()->create_user();
        $this->setUser($this->user);
    }

    public function test_prepare_generation_requires_description_or_uploaded_files(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;

        $submissions = new \block_dixeo_designer\service\submission\service();
        $files = new \block_dixeo_designer\service\submission\file_service();
        $structures = new \block_dixeo_designer\service\structure\repository();
        $coursecreation = $this->createMock(designer_course_creation_service::class);
        $coursecreation->expects($this->never())->method('create_draft_course');

        $service = new designer_service($submissions, $files, $structures, $coursecreation);

        try {
            $service->prepare_generation($jobid, $userid, '   ', null);
            $this->fail('Expected moodle_exception when neither description nor files are provided.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidinput', $e->errorcode);
        }

        $this->assertNull($submissions->get_submission($jobid));
    }

    /**
     * A peer must not cancel another user's remote jobs via prepare_generation (SEC-003).
     */
    public function test_prepare_generation_denies_peer_before_remote_job_cancel(): void {
        $owner = $this->getDataGenerator()->create_user();
        $peer = $this->getDataGenerator()->create_user();
        $jobid = 'job-' . uniqid();
        $remotejobid = 'remote-peer-guard';

        $submissions = new \block_dixeo_designer\service\submission\service();
        $course = $this->getDataGenerator()->create_course();
        $sub = $submissions->save_submission(
            $jobid,
            (int) $owner->id,
            'Owner description for structure generation',
            null
        );
        $submissions->set_draft_and_remote_job($sub, (int) $course->id, $remotejobid);

        $mockjobservice = $this->createMock(\local_dixeo\service\job_service::class);
        $mockjobservice->expects($this->never())->method('cancel_job');

        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);
        $mockcoursecreation->expects($this->never())->method('create_draft_course');

        $service = new designer_service(
            $submissions,
            null,
            null,
            $mockcoursecreation,
            null,
            $mockjobservice
        );

        $this->setUser($peer);
        try {
            $service->prepare_generation($jobid, (int) $peer->id, 'Peer attempt to regenerate', null);
            $this->fail('Expected moodle_exception when a peer reuses another user job id.');
        } catch (\moodle_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        $unchanged = $submissions->get_submission($jobid);
        $this->assertNotNull($unchanged);
        $this->assertSame($remotejobid, $unchanged->remotejobid);
    }

    /**
     * Regeneration must not call hub cancel without draft course + owner binding (R2).
     */
    public function test_prepare_generation_skips_hub_cancel_without_draft_course(): void {
        $jobid = 'job-' . uniqid();
        $userid = (int) $this->user->id;
        $remotejobid = 'remote-no-course';

        $submissions = new \block_dixeo_designer\service\submission\service();
        $submission = $submissions->save_submission($jobid, $userid, 'Existing prompt', null);
        $submissions->mark_status(
            $submission,
            workflow_constants::SUBMISSION_STATUS_GENERATING_STRUCTURE,
            $remotejobid
        );

        $mockjobservice = $this->createMock(\local_dixeo\service\job_service::class);
        $mockjobservice->expects($this->never())->method('cancel_job');

        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);
        $mockcoursecreation->method('create_draft_course')->with($userid)->willReturn((object) ['id' => 99]);
        $mockcoursecreation->expects($this->once())->method('enable_draft_file_sync')->with(99, $userid);

        $service = new designer_service(
            $submissions,
            new \block_dixeo_designer\service\submission\file_service(),
            new \block_dixeo_designer\service\structure\repository(),
            $mockcoursecreation,
            null,
            $mockjobservice
        );

        $result = $service->prepare_generation($jobid, $userid, 'Regenerate with new prompt', null);

        $this->assertFalse($result->noop ?? true);
        $this->assertSame(99, (int) $result->courseid);
    }

    /**
     * Quick finalize cancels the running cover job; its local row must not lock the replacement job.
     */
    public function test_quick_finalize_replaces_tracked_course_overview_image_job(): void {
        $jobid = 'job-' . uniqid();
        $userid = (int) $this->user->id;
        $draftcourse = $this->getDataGenerator()->create_course();
        $coursetarget = structure_target::course_overview((int) $draftcourse->id);

        set_config('image_generation_enabled', 1, 'local_dixeo');
        set_config('image_generation_course_mode', policy::MODE_GENERATE, 'local_dixeo');

        job_repository::upsert($coursetarget, 'image-old', $userid);

        $mockstructures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $mockstructures->method('get_by_jobid')
            ->with($jobid)
            ->willReturn((object) [
                'jobid' => $jobid,
                'imagejobid' => 'image-old',
                'imagestatus' => 'pending',
                'structure' => '{}',
            ]);
        $mockstructures->expects($this->once())
            ->method('set_image_state')
            ->with($jobid, 'image-new', 'pending', null);

        $mockimages = $this->createMock(image_generation_service::class);
        $mockimages->expects($this->once())
            ->method('submit_course_image_job')
            ->willReturn(new operation_result(false, 'image-new', null, null, 'pending'));

        $service = new designer_service(
            $this->createMock(\block_dixeo_designer\service\submission\service::class),
            $this->createMock(\block_dixeo_designer\service\submission\file_service::class),
            $mockstructures,
            $this->createMock(designer_course_creation_service::class)
        );

        $imageservice = new \ReflectionProperty(designer_service::class, 'imageservice');
        $imageservice->setAccessible(true);
        $imageservice->setValue($service, $mockimages);

        $queue = new \ReflectionMethod($service, 'queue_finalize_course_image_tracking');
        $queue->setAccessible(true);
        $queue->invoke($service, $jobid, $userid, (int) $draftcourse->id, 'quick', []);

        $tracked = job_repository::get_active_job($coursetarget);
        $this->assertNotNull($tracked);
        $this->assertSame('image-new', $tracked->jobid);
        $this->assertSame(job_repository::STATUS_PENDING, $tracked->status);
    }

    public function test_finalize_course_deletes_submission_after_success_when_createcourse_true(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;
        $draftcourse = $this->getDataGenerator()->create_course();

        $submission = (object) [
            'userid' => $userid,
            'courseid' => $draftcourse->id,
            'remotejobid' => 'remote-1',
            'prompt' => 'Prompt',
        ];

        $structurejson = json_encode([
            'course_structure' => [
                'title' => 'Course title',
                'sections' => [],
            ],
        ]);

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->method('get_submission')
            ->with($jobid)
            ->willReturn($submission);

        $mocksubmissions->expects($this->once())
            ->method('attach_course')
            ->with($this->identicalTo($submission), 77);

        $mocksubmissions->expects($this->once())
            ->method('delete_submission')
            ->with($jobid, $userid)
            ->willReturn(true);

        $mockfiles = $this->createMock(\block_dixeo_designer\service\submission\file_service::class);
        $mockstructures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $mockstructures->method('get_latest_structure')
            ->with($jobid)
            ->willReturn($structurejson);
        $mockstructures->expects($this->once())
            ->method('delete_by_jobid')
            ->with($jobid);

        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);

        $expectedresult = json_decode($structurejson, true);
        $expectedresult = is_array($expectedresult) ? $expectedresult : [];

        $mockcoursecreation->expects($this->once())
            ->method('finalize_draft_course')
            ->with((int) $draftcourse->id, $expectedresult, $userid, $jobid)
            ->willReturn((object) ['id' => 77]);

        $mockfilesync = $this->createMock(\local_dixeo\service\file_sync_service::class);
        $mockfilesync->expects($this->once())
            ->method('apply_new_course_default')
            ->with(77, $userid);

        $service = new designer_service(
            $mocksubmissions,
            $mockfiles,
            $mockstructures,
            $mockcoursecreation,
            null,
            null,
            $mockfilesync
        );

        $course = $service->finalize_course($jobid, $userid, true);

        $this->assertNotNull($course);
        $this->assertSame(77, (int) $course->id);
    }

    public function test_finalize_course_does_not_delete_submission_when_createcourse_false(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;

        $submission = (object) [
            'userid' => $userid,
            'courseid' => 123,
            'remotejobid' => 'remote-1',
            'prompt' => 'Prompt',
        ];

        $structurejson = json_encode([
            'course_structure' => [
                'title' => 'Course title',
                'sections' => [],
            ],
        ]);

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->method('get_submission')
            ->with($jobid)
            ->willReturn($submission);
        $mocksubmissions->expects($this->never())->method('attach_course');
        $mocksubmissions->expects($this->never())->method('delete_submission');

        $mockfiles = $this->createMock(\block_dixeo_designer\service\submission\file_service::class);
        $mockstructures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $mockstructures->method('get_latest_structure')
            ->with($jobid)
            ->willReturn($structurejson);
        $mockstructures->expects($this->never())->method('delete_by_jobid');

        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);
        $mockcoursecreation->expects($this->never())->method('finalize_draft_course');

        $service = new designer_service($mocksubmissions, $mockfiles, $mockstructures, $mockcoursecreation);

        $course = $service->finalize_course($jobid, $userid, false);

        $this->assertNull($course);
    }

    public function test_finalize_course_does_not_delete_submission_when_course_finalization_fails(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;
        $draftcourse = $this->getDataGenerator()->create_course();

        $submission = (object) [
            'userid' => $userid,
            'courseid' => $draftcourse->id,
            'remotejobid' => 'remote-1',
            'prompt' => 'Prompt',
        ];

        $structurejson = json_encode([
            'course_structure' => [
                'title' => 'Course title',
                'sections' => [],
            ],
        ]);

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->method('get_submission')
            ->with($jobid)
            ->willReturn($submission);

        $mocksubmissions->expects($this->never())->method('attach_course');
        $mocksubmissions->expects($this->never())->method('delete_submission');

        $mockfiles = $this->createMock(\block_dixeo_designer\service\submission\file_service::class);
        $mockstructures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $mockstructures->method('get_latest_structure')
            ->with($jobid)
            ->willReturn($structurejson);
        $mockstructures->expects($this->never())->method('delete_by_jobid');

        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);
        $mockcoursecreation->expects($this->once())
            ->method('finalize_draft_course')
            ->willReturn((object) []);

        $mockfilesync = $this->createMock(\local_dixeo\service\file_sync_service::class);
        $mockfilesync->expects($this->never())->method('apply_new_course_default');

        $service = new designer_service(
            $mocksubmissions,
            $mockfiles,
            $mockstructures,
            $mockcoursecreation,
            null,
            null,
            $mockfilesync
        );

        $course = $service->finalize_course($jobid, $userid, true);

        $this->assertNull($course);
    }

    public function test_finalize_course_self_heal_recreates_draft_and_runs_sync_preflight_before_fill(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;
        $submission = (object) [
            'id' => 999,
            'userid' => $userid,
            'courseid' => null,
            'remotejobid' => 'remote-1',
            'prompt' => 'Prompt',
        ];
        $structurejson = json_encode([
            'course_structure' => [
                'title' => 'Course title',
                'sections' => [],
            ],
        ]);

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->expects($this->exactly(2))
            ->method('get_submission')
            ->with($jobid)
            ->willReturn($submission);
        $mocksubmissions->expects($this->once())
            ->method('set_draft_and_remote_job')
            ->with($this->identicalTo($submission), 555, 'remote-1');
        $mocksubmissions->expects($this->once())
            ->method('attach_course')
            ->with($this->identicalTo($submission), 77);
        $mocksubmissions->expects($this->once())
            ->method('delete_submission')
            ->with($jobid, $userid)
            ->willReturn(true);

        $mockfiles = $this->createMock(\block_dixeo_designer\service\submission\file_service::class);
        $mockfiles->expects($this->once())
            ->method('copy_files_to_course_resources')
            ->with(999, 555, $userid);
        $mockfiles->expects($this->once())
            ->method('get_files')
            ->with(999)
            ->willReturn([]);

        $mockstructures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $mockstructures->method('get_latest_structure')
            ->with($jobid)
            ->willReturn($structurejson);
        $mockstructures->expects($this->once())
            ->method('delete_by_jobid')
            ->with($jobid);

        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);
        $mockcoursecreation->expects($this->once())
            ->method('create_draft_course')
            ->with($userid)
            ->willReturn((object) ['id' => 555]);
        $expectedresult = json_decode($structurejson, true);
        $expectedresult = is_array($expectedresult) ? $expectedresult : [];
        $mockcoursecreation->expects($this->once())
            ->method('enable_draft_file_sync_and_wait')
            ->with(555, $userid);
        $mockcoursecreation->expects($this->once())
            ->method('finalize_draft_course')
            ->with(555, $expectedresult, $userid, $jobid)
            ->willReturn((object) ['id' => 77]);

        $mockremoteapi = $this->createMock(\block_dixeo_designer\service\remote\dixeo_remote_adapter::class);
        $mockremoteapi->expects($this->once())
            ->method('sync_files_to_remote')
            ->with($jobid, [], 555);

        $mockfilesync = $this->createMock(\local_dixeo\service\file_sync_service::class);
        $mockfilesync->expects($this->once())
            ->method('apply_new_course_default')
            ->with(77, $userid);

        $service = new designer_service(
            $mocksubmissions,
            $mockfiles,
            $mockstructures,
            $mockcoursecreation,
            $mockremoteapi,
            null,
            $mockfilesync
        );

        $course = $service->finalize_course($jobid, $userid, true);
        $this->assertNotNull($course);
        $this->assertSame(77, (int) $course->id);
    }

    public function test_submit_structure_generation_appends_default_prompt_when_instructions_too_short(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;

        $submission = (object) [
            'userid' => $userid,
            'courseid' => 55,
            'templateid' => null,
            'prompt' => 'short',
            'status' => workflow_constants::SUBMISSION_STATUS_SYNCING_FILES,
            'remotejobid' => null,
        ];

        $expecteddefaultprompt = get_string('designer_default_file_prompt', 'block_dixeo_designer');
        $expectedinstructions = trim($submission->prompt . ' ' . $expecteddefaultprompt);

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->method('get_submission')
            ->with($jobid)
            ->willReturn($submission);

        $mocksubmissions->expects($this->once())
            ->method('set_draft_and_remote_job')
            ->with($this->identicalTo($submission), 55, 'remote-uuid');

        $mocksubmissions->expects($this->once())
            ->method('mark_status')
            ->with($this->identicalTo($submission), workflow_constants::SUBMISSION_STATUS_GENERATING_STRUCTURE);

        $mockfiles = $this->createMock(\block_dixeo_designer\service\submission\file_service::class);
        $mockstructures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);

        $mockremoteapi = $this->createMock(\block_dixeo_designer\service\remote\dixeo_remote_adapter::class);
        $mockremoteapi->expects($this->once())
            ->method('submit_course_structure_generation')
            ->with($expectedinstructions, null, 55)
            ->willReturn((object) ['jobid' => 'remote-uuid']);

        $service = new designer_service($mocksubmissions, $mockfiles, $mockstructures, $mockcoursecreation, $mockremoteapi);

        $result = $service->submit_structure_generation($jobid, $userid);

        $this->assertSame('remote-uuid', $result->remotejobid);
        $this->assertSame(55, (int) $result->courseid);
    }

    // Cancellation tests: desired rollback behaviour (DB + remote jobs).

    public function test_cancel_draft_returns_false_when_submission_missing(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->method('get_submission')->with($jobid)->willReturn(null);

        $service = new designer_service($mocksubmissions, null, null, null, null, null, null);
        $this->assertFalse($service->cancel_draft($jobid, $userid));
    }

    public function test_cancel_draft_returns_false_when_wrong_user(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;
        $submission = (object) [
            'userid' => $userid + 1,
            'courseid' => 10,
            'remotejobid' => null,
            'status' => workflow_constants::SUBMISSION_STATUS_SYNCING_FILES,
        ];

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->method('get_submission')->with($jobid)->willReturn($submission);
        $mocksubmissions->expects($this->never())->method('delete_submission');

        $service = new designer_service($mocksubmissions, null, null, null, null, null, null);
        $this->assertFalse($service->cancel_draft($jobid, $userid));
    }

    /**
     * Cancel during file upload: keep submission payload, clear draft course/remote job, reset to draft.
     */
    public function test_cancel_draft_during_file_upload_deletes_draft_clears_submission_purges_files(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;
        $courseid = 42;
        $submission = (object) [
            'userid' => $userid,
            'courseid' => $courseid,
            'remotejobid' => null,
            'status' => workflow_constants::SUBMISSION_STATUS_SYNCING_FILES,
        ];

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->method('get_submission')->with($jobid)->willReturn($submission);
        $mocksubmissions->expects($this->never())->method('delete_submission');
        $mocksubmissions->expects($this->once())
            ->method('mark_status')
            ->with($this->callback(function ($sub) {
                return (int) ($sub->courseid ?? 0) === 0 && ($sub->remotejobid ?? null) === null;
            }), workflow_constants::SUBMISSION_STATUS_DRAFT);

        $mockstructures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $mockstructures->method('get_latest_structure')->with($jobid)->willReturn(null);
        $mockstructures->expects($this->once())->method('delete_by_jobid')->with($jobid);

        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);
        $mockcoursecreation->expects($this->once())
            ->method('delete_draft_course')
            ->with($courseid);

        $mockfilesync = $this->createMock(\local_dixeo\service\file_sync_service::class);
        $mockfilesync->expects($this->once())->method('purge_course_files')->with($courseid, $userid);
        $mockfilesync->expects($this->never())->method('disable_sync');

        $service = new designer_service(
            $mocksubmissions,
            null,
            $mockstructures,
            $mockcoursecreation,
            null,
            null,
            $mockfilesync
        );

        $this->assertTrue($service->cancel_draft($jobid, $userid));
    }

    /**
     * Cancel during structure generation (no saved structure): keep submission payload and reset to draft.
     */
    public function test_cancel_draft_during_structure_generation_cancels_remote_job_and_purges_files(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;
        $courseid = 100;
        $remotejobid = 'remote-structure-uuid';
        $submission = (object) [
            'userid' => $userid,
            'courseid' => $courseid,
            'remotejobid' => $remotejobid,
            'status' => workflow_constants::SUBMISSION_STATUS_GENERATING_STRUCTURE,
        ];

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->method('get_submission')->with($jobid)->willReturn($submission);
        $mocksubmissions->expects($this->never())->method('delete_submission');
        $mocksubmissions->expects($this->once())
            ->method('mark_status')
            ->with($this->callback(function ($sub) {
                return (int) ($sub->courseid ?? 0) === 0 && ($sub->remotejobid ?? null) === null;
            }), workflow_constants::SUBMISSION_STATUS_DRAFT);

        $mockstructures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $mockstructures->method('get_latest_structure')->with($jobid)->willReturn(null);
        $mockstructures->expects($this->once())->method('delete_by_jobid')->with($jobid);

        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);
        $mockcoursecreation->expects($this->once())->method('delete_draft_course')->with($courseid);

        $mockjobservice = $this->createMock(\local_dixeo\service\job_service::class);
        $mockjobservice->expects($this->once())->method('cancel_job')->with($remotejobid, $courseid, $userid)->willReturn([]);

        $mockfilesync = $this->createMock(\local_dixeo\service\file_sync_service::class);
        $mockfilesync->expects($this->once())->method('purge_course_files')->with($courseid, $userid);
        $mockfilesync->expects($this->never())->method('disable_sync');

        $service = new designer_service(
            $mocksubmissions,
            null,
            $mockstructures,
            $mockcoursecreation,
            null,
            $mockjobservice,
            $mockfilesync
        );

        $this->assertTrue($service->cancel_draft($jobid, $userid));
    }

    /**
     * Cancel during content generation (normal, not quick): structure already saved.
     * Two-step resume: strip generated modules, restore draft metadata, disable_sync without removing vector files.
     */
    public function test_cancel_draft_during_content_generation_structure_exists_content_only_rollback(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;
        $courseid = 200;
        $remotejobid = 'remote-structure-uuid';
        $submission = (object) [
            'userid' => $userid,
            'courseid' => $courseid,
            'remotejobid' => $remotejobid,
            'status' => workflow_constants::SUBMISSION_STATUS_GENERATING_STRUCTURE,
        ];
        $savedstructure = json_encode(['course_structure' => ['title' => 'Test', 'sections' => []]]);

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->method('get_submission')->with($jobid)->willReturn($submission);
        $mocksubmissions->expects($this->never())->method('delete_submission');

        $mockstructures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $mockstructures->method('get_latest_structure')->with($jobid)->willReturn($savedstructure);
        $mockstructures->expects($this->never())->method('delete_by_jobid');

        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);
        $mockcoursecreation->expects($this->once())
            ->method('delete_generated_content_modules_preserving_uploads')
            ->with($courseid);
        $mockcoursecreation->expects($this->once())
            ->method('restore_draft_course_metadata_after_cancel')
            ->with($courseid);

        $mockjobservice = $this->createMock(\local_dixeo\service\job_service::class);
        $mockjobservice->expects($this->once())->method('cancel_job')->with($remotejobid, $courseid, $userid)->willReturn([]);

        $mockfilesync = $this->createMock(\local_dixeo\service\file_sync_service::class);
        $mockfilesync->expects($this->once())->method('disable_sync')->with($courseid, $userid, false);

        $service = new designer_service(
            $mocksubmissions,
            null,
            $mockstructures,
            $mockcoursecreation,
            null,
            $mockjobservice,
            $mockfilesync
        );

        $this->assertTrue($service->cancel_draft($jobid, $userid));
    }

    /**
     * Cancel during finalize (module fill in progress): current_fill_jobid in cache is cancelled first.
     */
    public function test_cancel_draft_during_content_fill_cancels_fill_job_then_structure_job(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;
        $courseid = 201;
        $remotejobid = 'remote-structure-uuid';
        $filljobid = 'remote-fill-module-uuid';
        $submission = (object) [
            'userid' => $userid,
            'courseid' => $courseid,
            'remotejobid' => $remotejobid,
            'status' => workflow_constants::SUBMISSION_STATUS_GENERATING_STRUCTURE,
        ];
        $savedstructure = json_encode(['course_structure' => ['title' => 'Test', 'sections' => []]]);

        $cache = \cache::make('block_dixeo_designer', 'finalize_progress');
        $cache->set($jobid, [
            'phase' => workflow_constants::FINALIZE_PHASE_GENERATING_CONTENT,
            'section_index' => 1,
            'section_total' => 2,
            'current_fill_jobid' => $filljobid,
            'active_jobids' => [$filljobid, 'remote-extra-uuid'],
        ]);

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->method('get_submission')->with($jobid)->willReturn($submission);
        $mocksubmissions->expects($this->never())->method('delete_submission');

        $mockstructures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $mockstructures->method('get_latest_structure')->with($jobid)->willReturn($savedstructure);
        $mockstructures->expects($this->never())->method('delete_by_jobid');

        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);
        $mockcoursecreation->expects($this->once())
            ->method('delete_generated_content_modules_preserving_uploads')
            ->with($courseid);
        $mockcoursecreation->expects($this->once())
            ->method('restore_draft_course_metadata_after_cancel')
            ->with($courseid);

        $expectedcancelids = [$filljobid, $remotejobid, 'remote-extra-uuid'];
        $cancelledids = [];
        $mockjobservice = $this->createMock(\local_dixeo\service\job_service::class);
        $mockjobservice->expects($this->exactly(3))
            ->method('cancel_job')
            ->willReturnCallback(function (string $jobidtocancel, ?int $courseidarg, ?int $useridarg) use (&$cancelledids): array {
                $cancelledids[] = [$jobidtocancel, $courseidarg, $useridarg];
                return [];
            });

        $mockfilesync = $this->createMock(\local_dixeo\service\file_sync_service::class);
        $mockfilesync->expects($this->once())->method('disable_sync')->with($courseid, $userid, false);

        $service = new designer_service(
            $mocksubmissions,
            null,
            $mockstructures,
            $mockcoursecreation,
            null,
            $mockjobservice,
            $mockfilesync
        );

        $this->assertTrue($service->cancel_draft($jobid, $userid));
        $ownerid = (int) $userid;
        $this->assertSame([
            [$expectedcancelids[0], $courseid, $ownerid],
            [$expectedcancelids[1], $courseid, $ownerid],
            [$expectedcancelids[2], $courseid, $ownerid],
        ], $cancelledids);

        $progress = $cache->get($jobid);
        $this->assertIsArray($progress);
        $this->assertTrue(!empty($progress['cancelled']));
    }

    /**
     * Cancel during finalizing structure: same as content generation — keep progress for resume.
     */
    public function test_cancel_draft_during_finalizing_structure_content_only_rollback(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;
        $courseid = 300;
        $remotejobid = 'remote-finalize-uuid';
        $submission = (object) [
            'userid' => $userid,
            'courseid' => $courseid,
            'remotejobid' => $remotejobid,
            'status' => workflow_constants::SUBMISSION_STATUS_GENERATING_STRUCTURE,
        ];
        $savedstructure = json_encode(['course_structure' => ['title' => 'Final', 'sections' => []]]);

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->method('get_submission')->with($jobid)->willReturn($submission);
        $mocksubmissions->expects($this->never())->method('delete_submission');

        $mockstructures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $mockstructures->method('get_latest_structure')->with($jobid)->willReturn($savedstructure);
        $mockstructures->expects($this->never())->method('delete_by_jobid');

        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);
        $mockcoursecreation->expects($this->once())
            ->method('delete_generated_content_modules_preserving_uploads')
            ->with($courseid);
        $mockcoursecreation->expects($this->once())
            ->method('restore_draft_course_metadata_after_cancel')
            ->with($courseid);

        $mockjobservice = $this->createMock(\local_dixeo\service\job_service::class);
        $mockjobservice->expects($this->once())->method('cancel_job')->with($remotejobid, $courseid, $userid)->willReturn([]);

        $mockfilesync = $this->createMock(\local_dixeo\service\file_sync_service::class);
        $mockfilesync->expects($this->once())->method('disable_sync')->with($courseid, $userid, false);

        $service = new designer_service(
            $mocksubmissions,
            null,
            $mockstructures,
            $mockcoursecreation,
            null,
            $mockjobservice,
            $mockfilesync
        );

        $this->assertTrue($service->cancel_draft($jobid, $userid));
    }

    /**
     * Cancel with no structure: keep submission payload but reset to draft; remove draft course and remote job.
     */
    public function test_cancel_draft_no_structure_full_rollback_purges_files(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;
        $courseid = 50;
        $remotejobid = 'remote-any';
        $submission = (object) [
            'userid' => $userid,
            'courseid' => $courseid,
            'remotejobid' => $remotejobid,
            'status' => workflow_constants::SUBMISSION_STATUS_GENERATING_STRUCTURE,
        ];

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->method('get_submission')->with($jobid)->willReturn($submission);
        $mocksubmissions->expects($this->never())->method('delete_submission');
        $mocksubmissions->expects($this->once())
            ->method('mark_status')
            ->with($this->callback(function ($sub) {
                return (int) ($sub->courseid ?? 0) === 0 && ($sub->remotejobid ?? null) === null;
            }), workflow_constants::SUBMISSION_STATUS_DRAFT);

        $mockstructures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $mockstructures->method('get_latest_structure')->with($jobid)->willReturn(null);
        $mockstructures->expects($this->once())->method('delete_by_jobid')->with($jobid);

        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);
        $mockcoursecreation->expects($this->once())->method('delete_draft_course')->with($courseid);

        $mockjobservice = $this->createMock(\local_dixeo\service\job_service::class);
        $mockjobservice->expects($this->once())->method('cancel_job')->with($remotejobid, $courseid, $userid)->willReturn([]);

        $mockfilesync = $this->createMock(\local_dixeo\service\file_sync_service::class);
        $mockfilesync->expects($this->once())->method('purge_course_files')->with($courseid, $userid);
        $mockfilesync->expects($this->never())->method('disable_sync');

        $service = new designer_service(
            $mocksubmissions,
            null,
            $mockstructures,
            $mockcoursecreation,
            null,
            $mockjobservice,
            $mockfilesync
        );

        $this->assertTrue($service->cancel_draft($jobid, $userid));
    }

    /**
     * Cancel that deletes the draft course purges its Dixeo files while the course still exists.
     */
    public function test_cancel_draft_purges_files_before_deleting_draft_course(): void {
        $jobid = 'job-' . uniqid();
        $userid = (int) $this->user->id;
        $courseid = 51;
        $submission = (object) [
            'userid' => $userid,
            'courseid' => $courseid,
            'remotejobid' => null,
            'status' => workflow_constants::SUBMISSION_STATUS_SYNCING_FILES,
        ];

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->method('get_submission')->with($jobid)->willReturn($submission);

        $mockstructures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $mockstructures->method('get_latest_structure')->with($jobid)->willReturn(null);

        $calls = [];
        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);
        $mockcoursecreation->expects($this->once())
            ->method('delete_draft_course')
            ->with($courseid, true)
            ->willReturnCallback(function () use (&$calls): bool {
                $calls[] = 'delete';
                return true;
            });

        $mockfilesync = $this->createMock(\local_dixeo\service\file_sync_service::class);
        $mockfilesync->expects($this->once())
            ->method('purge_course_files')
            ->with($courseid, $userid)
            ->willReturnCallback(function () use (&$calls): void {
                $calls[] = 'purge';
            });
        $mockfilesync->expects($this->never())->method('disable_sync');

        $service = new designer_service(
            $mocksubmissions,
            null,
            $mockstructures,
            $mockcoursecreation,
            null,
            null,
            $mockfilesync
        );

        $this->assertTrue($service->cancel_draft($jobid, $userid));
        $this->assertSame(['purge', 'delete'], $calls);
        $this->assertSame([], \core\task\manager::get_adhoc_tasks(\block_dixeo_designer\task\erase_remote_data::class));
    }

    /**
     * A failing purge still deletes the draft course and hands the files to the erasure task.
     */
    public function test_cancel_draft_failed_purge_deletes_course_and_queues_remote_erasure(): void {
        \local_dixeo\privacy\remote_state::record_transfer();

        $jobid = 'job-' . uniqid();
        $userid = (int) $this->user->id;
        $courseid = 52;
        $submission = (object) [
            'userid' => $userid,
            'courseid' => $courseid,
            'remotejobid' => null,
            'status' => workflow_constants::SUBMISSION_STATUS_SYNCING_FILES,
        ];

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->method('get_submission')->with($jobid)->willReturn($submission);

        $mockstructures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $mockstructures->method('get_latest_structure')->with($jobid)->willReturn(null);

        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);
        $mockcoursecreation->expects($this->once())->method('delete_draft_course')->with($courseid, true);

        $mockfilesync = $this->createMock(\local_dixeo\service\file_sync_service::class);
        $mockfilesync->expects($this->once())
            ->method('purge_course_files')
            ->with($courseid, $userid)
            ->willThrowException(new \local_dixeo\api\exception\api_exception('server_error', 'Remote store unavailable', 503));
        $mockfilesync->expects($this->never())->method('disable_sync');

        $service = new designer_service(
            $mocksubmissions,
            null,
            $mockstructures,
            $mockcoursecreation,
            null,
            null,
            $mockfilesync
        );

        $this->assertTrue($service->cancel_draft($jobid, $userid));
        $this->assertDebuggingCalled(
            'cancel_draft: remote file deletion failed, queued for retry: API Error: Remote store unavailable',
            DEBUG_DEVELOPER
        );

        $tasks = \core\task\manager::get_adhoc_tasks(\block_dixeo_designer\task\erase_remote_data::class);
        $this->assertCount(1, $tasks);
        $data = reset($tasks)->get_custom_data();
        $this->assertSame([$courseid], $data->courseids);
        $this->assertSame([], $data->jobids);
    }

    /**
     * Integration-style: cancel during file upload keeps submission payload and resets state to draft.
     */
    public function test_cancel_draft_during_upload_db_state_after_rollback(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;

        $submissions = new \block_dixeo_designer\service\submission\service();
        $structures = new \block_dixeo_designer\service\structure\repository();
        $submissions->save_submission($jobid, $userid, 'Prompt', null);
        $sub = $submissions->get_submission($jobid);
        $course = $this->getDataGenerator()->create_course();
        $submissions->set_draft_and_remote_job($sub, $course->id, 'remote-1');
        $submissions->mark_status($sub, workflow_constants::SUBMISSION_STATUS_SYNCING_FILES);

        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);
        $mockcoursecreation->expects($this->once())->method('delete_draft_course')->with($course->id);

        $mockfilesync = $this->createMock(\local_dixeo\service\file_sync_service::class);
        $mockfilesync->expects($this->once())->method('purge_course_files')->with($course->id, $userid);
        $mockfilesync->expects($this->never())->method('disable_sync');

        $service = new designer_service(
            $submissions,
            null,
            $structures,
            $mockcoursecreation,
            null,
            null,
            $mockfilesync
        );

        $this->assertTrue($service->cancel_draft($jobid, $userid));

        $after = $submissions->get_submission($jobid);
        $this->assertNotNull($after);
        $this->assertNull($after->courseid);
        $this->assertNull($after->remotejobid);
        $this->assertSame(workflow_constants::SUBMISSION_STATUS_DRAFT, (string) $after->status);
    }

    /**
     * Integration-style: cancel during content generation (structure exists) preserves resume state.
     */
    public function test_cancel_draft_during_content_generation_structure_remains_in_db(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;

        $submissions = new \block_dixeo_designer\service\submission\service();
        $structures = new \block_dixeo_designer\service\structure\repository();
        $submissions->save_submission($jobid, $userid, 'Prompt', null);
        $sub = $submissions->get_submission($jobid);
        $course = $this->getDataGenerator()->create_course();
        $submissions->set_draft_and_remote_job($sub, $course->id, 'remote-2');

        $structure = ['course_structure' => ['title' => 'Kept', 'sections' => []]];
        $structures->save_structure($jobid, $userid, '', $structure);

        // Real course service: two-step resume strips generated modules and restores draft metadata (course kept).
        $coursecreation = new designer_course_creation_service();

        $mockjobservice = $this->createMock(\local_dixeo\service\job_service::class);
        $mockjobservice->expects($this->once())->method('cancel_job')->with('remote-2', (int) $course->id, $userid)->willReturn([]);

        $mockfilesync = $this->createMock(\local_dixeo\service\file_sync_service::class);
        $mockfilesync->expects($this->once())->method('disable_sync')->with($course->id, $userid, false);

        $service = new designer_service(
            $submissions,
            null,
            $structures,
            $coursecreation,
            null,
            $mockjobservice,
            $mockfilesync
        );

        $this->assertTrue($service->cancel_draft($jobid, $userid));

        $after = $submissions->get_submission($jobid);
        $this->assertNotNull($after);
        // Late cancel with saved structure: submission returns to draft; course id kept for prepare_generation reuse.
        $this->assertSame((int) $course->id, (int) $after->courseid);
        $this->assertNull($after->remotejobid);
        $this->assertSame(workflow_constants::SUBMISSION_STATUS_DRAFT, (string) $after->status);

        $json = $structures->get_latest_structure($jobid);
        $this->assertNotNull($json);
        $decoded = json_decode($json, true);
        $this->assertSame('Kept', $decoded['course_structure']['title'] ?? null);

        global $DB;
        $this->assertTrue($DB->record_exists('course', ['id' => (int) $course->id]));
    }

    public function test_cancel_draft_footer_hard_reset_purges_files_and_deletes_structure_even_when_saved(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;
        $courseid = 301;
        $remotejobid = 'remote-footer-uuid';
        $submission = (object) [
            'userid' => $userid,
            'courseid' => $courseid,
            'remotejobid' => $remotejobid,
            'status' => workflow_constants::SUBMISSION_STATUS_GENERATING_STRUCTURE,
        ];
        $savedstructure = json_encode(['course_structure' => ['title' => 'Final', 'sections' => []]]);

        $mocksubmissions = $this->createMock(\block_dixeo_designer\service\submission\service::class);
        $mocksubmissions->method('get_submission')->with($jobid)->willReturn($submission);
        $mocksubmissions->expects($this->never())->method('delete_submission');
        $mocksubmissions->expects($this->once())
            ->method('mark_status')
            ->with($this->callback(function ($sub) {
                return (int) ($sub->courseid ?? 0) === 0 && ($sub->remotejobid ?? null) === null;
            }), workflow_constants::SUBMISSION_STATUS_DRAFT);

        $mockstructures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $mockstructures->method('get_latest_structure')->with($jobid)->willReturn($savedstructure);
        $mockstructures->expects($this->once())->method('delete_by_jobid')->with($jobid);

        $mockcoursecreation = $this->createMock(designer_course_creation_service::class);
        $mockcoursecreation->expects($this->once())->method('delete_draft_course')->with($courseid);

        $mockjobservice = $this->createMock(\local_dixeo\service\job_service::class);
        $mockjobservice->expects($this->once())->method('cancel_job')->with($remotejobid, $courseid, $userid)->willReturn([]);

        $mockfilesync = $this->createMock(\local_dixeo\service\file_sync_service::class);
        $mockfilesync->expects($this->once())->method('purge_course_files')->with($courseid, $userid);
        $mockfilesync->expects($this->never())->method('disable_sync');

        $service = new designer_service(
            $mocksubmissions,
            null,
            $mockstructures,
            $mockcoursecreation,
            null,
            $mockjobservice,
            $mockfilesync
        );

        $this->assertTrue($service->cancel_draft($jobid, $userid, true));
    }

    /**
     * Quick generation cancel on designer.php should keep the draft course and structure for reuse,
     * while resetting submission status/remote job and finalize counters.
     */
    public function test_cancel_draft_generation_mode_quick_hard_resets_everything(): void {
        $jobid = 'job-' . uniqid();
        $userid = $this->user->id;

        $submissions = new \block_dixeo_designer\service\submission\service();
        $structures = new \block_dixeo_designer\service\structure\repository();
        $coursecreation = $this->getMockBuilder(designer_course_creation_service::class)
            ->onlyMethods(['delete_draft_course'])
            ->getMock();

        // Force real course creation so we can assert modules/sections are removed.
        $realcoursecreation = new designer_course_creation_service();

        $submissions->save_submission($jobid, $userid, 'Prompt', null);
        $sub = $submissions->get_submission($jobid);

        $course = $this->getDataGenerator()->create_course(['idnumber' => '']);
        $submissions->set_draft_and_remote_job($sub, $course->id, 'remote-structure-uuid');
        $submissions->mark_status($sub, workflow_constants::SUBMISSION_STATUS_GENERATING_STRUCTURE);

        // Create at least one structure row so hasstructure is true.
        $structures->save_structure($jobid, $userid, '', [
            'course_structure' => [
                'title' => 'Quick Reset',
                'sections' => [],
            ],
        ]);

        // Seed finalize cache generation mode to simulate quick flow.
        $cache = \cache::make('block_dixeo_designer', 'finalize_progress');
        $cache->set($jobid, ['generation_mode' => 'quick', 'phase' => 'generating_content']);

        $mockjobservice = null;
        $mockfilesync = null;

        $service = new designer_service(
            $submissions,
            null,
            $structures,
            $realcoursecreation,
            null,
            $mockjobservice,
            $mockfilesync
        );

        $this->assertTrue($service->cancel_draft($jobid, $userid, false));

        global $DB;
        $after = $submissions->get_submission($jobid);
        $this->assertNotNull($after);
        $this->assertSame((int) $course->id, (int) $after->courseid);
        $this->assertNull($after->remotejobid);
        $this->assertSame(workflow_constants::SUBMISSION_STATUS_DRAFT, (string) $after->status);
        $this->assertNotNull($structures->get_latest_structure($jobid));
        $this->assertTrue($DB->record_exists('course', ['id' => (int) $course->id]));

        $finalize = $cache->get($jobid);
        $this->assertSame('', $finalize['phase'] ?? null);
        $this->assertSame(0, (int) ($finalize['module_total'] ?? 0));
    }

    /**
     * A refused image job is stored as its code and shown in the current language.
     */
    public function test_failed_image_status_returns_the_translated_reason(): void {
        if (!class_exists(\local_dixeo\service\image\failure_message::class)) {
            $this->markTestSkipped('local_dixeo does not provide image failure messages.');
        }

        $jobid = 'job-' . uniqid();
        $userid = (int) $this->user->id;

        $submissions = new \block_dixeo_designer\service\submission\service();
        $structures = new \block_dixeo_designer\service\structure\repository();
        $submissions->save_submission($jobid, $userid, 'Prompt', null);
        $structures->save_structure($jobid, $userid, '', [
            'course_structure' => [
                'title' => 'Course',
                'sections' => [],
            ],
        ]);
        $structures->set_image_state($jobid, 'remote-image-job', 'processing', null);

        $providerdetail = 'The request was rejected by the AI content safety filter.';
        $failed = new \local_dixeo\dto\job_status(
            jobid: 'remote-image-job',
            type: 'image_generate',
            status: \local_dixeo\dto\job_status::STATUS_FAILED,
            progress: 100,
            createdat: time(),
            errorcode: \local_dixeo\service\image\failure_message::CODE_CONTENT_REJECTED,
            errormessage: $providerdetail,
        );

        $jobs = $this->getMockBuilder(\local_dixeo\service\job_service::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get_job_status'])
            ->getMock();
        $jobs->expects($this->once())
            ->method('get_job_status')
            ->willReturn($failed);

        $service = new designer_service(
            $submissions,
            new \block_dixeo_designer\service\submission\file_service(),
            $structures,
            $this->createMock(designer_course_creation_service::class),
            null,
            $jobs
        );

        $expected = get_string('error:content_rejected', 'local_dixeo');
        $status = $service->get_structure_image_status($jobid, $userid);
        $this->assertTrue($status['failed']);
        $this->assertSame($expected, $status['error']);
        $this->assertNotSame($providerdetail, $status['error']);

        $row = $structures->get_by_jobid($jobid);
        $this->assertSame('failed', $row->imagestatus);
        $this->assertSame(
            \local_dixeo\service\image\failure_message::CODE_CONTENT_REJECTED,
            $row->imageerror
        );
        $this->assertNull($row->imagejobid);

        $again = $service->get_structure_image_status($jobid, $userid);
        $this->assertSame($expected, $again['error']);
    }

    /**
     * Stored image states that a status read must return without buying a new image.
     *
     * @return array<string, array{0: string}>
     */
    public static function stopped_image_status_provider(): array {
        return [
            'failed' => ['failed'],
            'cancelled' => ['cancelled'],
            'completed without an image' => ['completed'],
        ];
    }

    /**
     * A status read starts no image once one was requested, whatever its outcome.
     *
     * @dataProvider stopped_image_status_provider
     * @param string $stored Stored image status.
     */
    public function test_image_status_read_does_not_restart_a_stopped_image(string $stored): void {
        $jobid = 'job-' . uniqid();
        $this->structure_ready_for_course_image($jobid);
        $structures = new \block_dixeo_designer\service\structure\repository();
        $structures->set_image_state($jobid, null, $stored, null);

        $status = $this->service_with_image_submits(0)->get_structure_image_status($jobid, (int) $this->user->id);

        $this->assertSame($stored, $status['status']);
        $this->assertNull($status['image']);
        $this->assertSame($stored === 'failed', $status['failed']);
        $row = $structures->get_by_jobid($jobid);
        $this->assertNull($row->imagejobid);
        $this->assertSame($stored, $row->imagestatus);
    }

    /**
     * The same fixture with no image state starts exactly one image, so the refusals above come from the stored state.
     */
    public function test_image_status_read_starts_the_first_image_of_a_new_structure(): void {
        $jobid = 'job-' . uniqid();
        $this->structure_ready_for_course_image($jobid);

        $status = $this->service_with_image_submits(1)->get_structure_image_status($jobid, (int) $this->user->id);

        $this->assertSame('pending', $status['status']);
        $row = (new \block_dixeo_designer\service\structure\repository())->get_by_jobid($jobid);
        $this->assertSame('remote-image-1', $row->imagejobid);
        $this->assertSame('pending', $row->imagestatus);
    }

    /**
     * Regenerating a structure whose image failed clears the image state, so the next read starts one image.
     */
    public function test_regeneration_resets_a_failed_image_so_the_next_read_starts_one(): void {
        $jobid = 'job-' . uniqid();
        $userid = (int) $this->user->id;
        $course = $this->structure_ready_for_course_image($jobid);
        $structures = new \block_dixeo_designer\service\structure\repository();
        $structures->set_image_state($jobid, null, 'failed', 'image_failed');

        $coursecreation = $this->createMock(designer_course_creation_service::class);
        $coursecreation->method('create_draft_course')->with($userid)->willReturn($course);

        $service = new designer_service(
            new \block_dixeo_designer\service\submission\service(),
            new \block_dixeo_designer\service\submission\file_service(),
            $structures,
            $coursecreation,
            null,
            $this->image_job_service(1)
        );
        $service->prepare_generation($jobid, $userid, 'Regenerate with a new prompt', null);

        $row = $structures->get_by_jobid($jobid);
        $this->assertNull($row->imagejobid);
        $this->assertNull($row->imagestatus);
        $this->assertNull($row->imageerror);

        $this->assertSame('pending', $service->get_structure_image_status($jobid, $userid)['status']);
        $this->assertSame('remote-image-1', $structures->get_by_jobid($jobid)->imagejobid);
    }

    /**
     * Store a structure without an image for a job bound to a draft course, with course images on and consent off.
     *
     * @param string $jobid Designer job id.
     * @return \stdClass Draft course.
     */
    private function structure_ready_for_course_image(string $jobid): \stdClass {
        global $DB;

        $this->getDataGenerator()->get_plugin_generator('local_dixeo')->set_consent_enabled(false);
        $course = $this->getDataGenerator()->create_course();
        $submissions = new \block_dixeo_designer\service\submission\service();
        $submission = $submissions->save_submission($jobid, (int) $this->user->id, 'Prompt', null);
        $DB->set_field('block_dixeo_designer_submission', 'courseid', $course->id, ['id' => $submission->id]);
        (new \block_dixeo_designer\service\structure\repository())->save_structure(
            $jobid,
            (int) $this->user->id,
            '',
            ['course_structure' => ['title' => 'Rivers', 'sections' => []]]
        );

        $actor = $this->user;
        $this->setAdminUser();
        $config = \local_dixeo\external\service_factory::get_settings_config();
        $config->set('local_dixeo', 'image_generation_enabled', \context_system::instance(), '1');
        $config->set('local_dixeo', 'image_generation_course_mode', \context_system::instance(), policy::MODE_GENERATE);
        $this->setUser($actor);

        return $course;
    }

    /**
     * Designer service whose image submissions go to a job service mock expecting a fixed number of submits.
     *
     * @param int $submits Expected image submissions.
     * @return designer_service
     */
    private function service_with_image_submits(int $submits): designer_service {
        return new designer_service(null, null, null, null, null, $this->image_job_service($submits));
    }

    /**
     * Job service mock that accepts a fixed number of image submissions.
     *
     * @param int $submits Expected image submissions.
     * @return \local_dixeo\service\job_service
     */
    private function image_job_service(int $submits): \local_dixeo\service\job_service {
        $jobservice = $this->createMock(\local_dixeo\service\job_service::class);
        $jobservice->expects($this->exactly($submits))->method('submit_job')
            ->willReturn(operation_result::pending('remote-image-1', 'pending', 0));
        $jobservice->expects($this->never())->method('get_job_status');
        return $jobservice;
    }

    /**
     * A finalize that creates the course refuses while another request holds the job lock, and leaves its progress alone.
     */
    public function test_finalize_course_refuses_while_the_job_lock_is_held(): void {
        $jobid = 'job-' . uniqid();
        $userid = (int) $this->user->id;
        $this->use_db_record_locks();
        (new \block_dixeo_designer\service\submission\service())->save_submission($jobid, $userid, 'Prompt', null);
        $progress = [
            'owner_userid' => $userid,
            'cancelled' => true,
            'phase' => workflow_constants::FINALIZE_PHASE_GENERATING_CONTENT,
            'module_index' => 3,
            'module_total' => 9,
        ];
        $cache = \cache::make('block_dixeo_designer', 'finalize_progress');
        $cache->set($jobid, $progress);

        $service = $this->service_without_remote_work();
        $held = \core\lock\lock_config::get_lock_factory('block_dixeo_designer')->get_lock('job_' . $jobid, 0);
        $this->assertNotFalse($held);
        try {
            $service->finalize_course($jobid, $userid, true, 'quick');
            $this->fail('A second finalize ran while the first held the job lock.');
        } catch (\moodle_exception $e) {
            $this->assertSame('designer_error_job_in_progress', $e->errorcode);
        } finally {
            $held->release();
        }

        $this->assertSame($progress, $cache->get($jobid));
    }

    /**
     * A structure job submission refuses while another request holds the job lock.
     */
    public function test_submit_structure_generation_refuses_while_the_job_lock_is_held(): void {
        global $DB;

        $jobid = 'job-' . uniqid();
        $userid = (int) $this->user->id;
        $this->use_db_record_locks();
        $course = $this->getDataGenerator()->create_course();
        $submission = (new \block_dixeo_designer\service\submission\service())
            ->save_submission($jobid, $userid, 'A prompt long enough for the structure job', null);
        $DB->update_record('block_dixeo_designer_submission', (object) [
            'id' => $submission->id,
            'courseid' => $course->id,
            'status' => workflow_constants::SUBMISSION_STATUS_SYNCING_FILES,
        ]);

        $service = $this->service_without_remote_work();
        $held = \core\lock\lock_config::get_lock_factory('block_dixeo_designer')->get_lock('job_' . $jobid, 0);
        $this->assertNotFalse($held);
        try {
            $service->submit_structure_generation($jobid, $userid);
            $this->fail('A second structure job was submitted while the first held the job lock.');
        } catch (\moodle_exception $e) {
            $this->assertSame('designer_error_job_in_progress', $e->errorcode);
        } finally {
            $held->release();
        }

        $this->assertSame(
            workflow_constants::SUBMISSION_STATUS_SYNCING_FILES,
            $DB->get_field('block_dixeo_designer_submission', 'status', ['id' => $submission->id])
        );
    }

    /**
     * A finalize that fails releases the job lock, so the next request can take it.
     */
    public function test_finalize_course_releases_the_job_lock_after_a_failure(): void {
        $jobid = 'job-' . uniqid();
        $userid = (int) $this->user->id;
        $this->use_db_record_locks();
        (new \block_dixeo_designer\service\submission\service())->save_submission($jobid, $userid, 'Prompt', null);
        $sections = array_fill(
            0,
            \local_dixeo\service\designer_structure_finalize_validation_service::MAX_SECTIONS + 1,
            ['title' => 'Section', 'modules' => []]
        );
        (new \block_dixeo_designer\service\structure\repository())->save_structure(
            $jobid,
            $userid,
            '',
            ['course_structure' => ['title' => 'Rivers', 'sections' => $sections]]
        );

        try {
            $this->service_without_remote_work()->finalize_course($jobid, $userid, true, 'quick');
            $this->fail('An oversized structure was finalized.');
        } catch (\moodle_exception $e) {
            $this->assertSame('designerstructurevalidate_failed', $e->errorcode);
        }

        $lock = \core\lock\lock_config::get_lock_factory('block_dixeo_designer')->get_lock('job_' . $jobid, 0);
        $this->assertNotFalse($lock);
        $lock->release();
    }

    /**
     * Use database row locks, which refuse a second lock on the same key within one PHP process.
     */
    private function use_db_record_locks(): void {
        global $CFG;

        $CFG->lock_factory = '\\core\\lock\\db_record_lock_factory';
    }

    /**
     * Designer service with real repositories whose remote, course and job collaborators must never be called.
     *
     * @return designer_service
     */
    private function service_without_remote_work(): designer_service {
        $remote = $this->createMock(\block_dixeo_designer\service\remote\dixeo_remote_adapter::class);
        $remote->expects($this->never())->method($this->anything());
        $coursecreation = $this->createMock(designer_course_creation_service::class);
        $coursecreation->expects($this->never())->method($this->anything());
        $jobs = $this->createMock(\local_dixeo\service\job_service::class);
        $jobs->expects($this->never())->method($this->anything());

        return new designer_service(
            new \block_dixeo_designer\service\submission\service(),
            new \block_dixeo_designer\service\submission\file_service(),
            new \block_dixeo_designer\service\structure\repository(),
            $coursecreation,
            $remote,
            $jobs
        );
    }
}
