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
use block_dixeo_designer\service\designer_course_creation_service;
use block_dixeo_designer\service\draft\repository as draft_repository;
use block_dixeo_designer\service\submission\file_service;
use local_dixeo\dto\operation_result;
use local_dixeo\external\service_factory;
use local_dixeo\service\image\policy;
use local_dixeo\service\job_service;
use local_dixeo\service\module_generation_service;
use local_dixeo\service\plugin_installation_service;

/**
 * Tests for designer_course_creation_service.
 *
 * @package    block_dixeo_designer
 * @category   test
 * @copyright  2026 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \block_dixeo_designer\service\designer_course_creation_service
 */
final class designer_course_creation_service_test extends advanced_testcase {
    /** @var module_generation_service|\PHPUnit\Framework\MockObject\MockObject|null */
    private $mockmodulegen;

    /** @var job_service|\PHPUnit\Framework\MockObject\MockObject|null */
    private $mockjobservice;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        $this->getDataGenerator()->get_plugin_generator('local_dixeo')->enable_dixeo();
        $this->setAdminUser();

        $this->mockmodulegen = $this->createMock(module_generation_service::class);
        $this->mockmodulegen->method('set_component')->willReturnSelf();
        $this->mockjobservice = $this->createMock(job_service::class);

        service_factory::set_test_module_generation_service($this->mockmodulegen);
        service_factory::set_test_job_service($this->mockjobservice);
    }

    protected function tearDown(): void {
        service_factory::reset();
        parent::tearDown();
    }

    public function test_finalize_draft_course_accepts_wrapped_course_structure_and_skips_pending_module_jobs(): void {
        $course = $this->getDataGenerator()->create_course([
            'idnumber' => designer_course_creation_service::IDNUMBER_DRAFT_PREFIX . 'legacy',
        ]);
        $userid = 2; // PHPUnit admin account id.

        $jobid = 'job-' . uniqid();

        $pending = operation_result::pending('module-op-1', 'processing', 10);
        $this->mockmodulegen->method('submit_fill_job_for_course')->willReturn($pending);
        $this->mockjobservice->method('wait_for_job')->willReturn($pending);

        $result = [
            'course_structure' => [
                'title' => 'My created course',
                'summary' => 'Summary',
                'format' => 'topics',
                'sections' => [
                    [
                        'title' => 'Section 1',
                        'summary' => '',
                        'modules' => [
                            [
                                'type' => 'page',
                                'title' => 'Module 1',
                                'summary' => 'M summary',
                                'instructions' => 'M instructions',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $service = new designer_course_creation_service();
        $created = $service->finalize_draft_course($course->id, $result, $userid, $jobid);

        $this->assertDebuggingCalled(null, DEBUG_DEVELOPER);

        global $DB;

        $this->assertSame('My created course', $created->fullname);
        $this->assertSame('', (string) $created->idnumber);
        $this->assertSame(1, (int) $DB->count_records('course_sections', ['course' => $course->id, 'section' => 1]));
        $this->assertSame(
            1,
            (int) $DB->count_records('user_lastaccess', ['courseid' => $course->id, 'userid' => $userid])
        );

        $cache = \cache::make('block_dixeo_designer', 'finalize_progress');
        $cached = $cache->get($jobid);
        $this->assertSame('done', $cached['phase']);
        $this->assertSame((int) $course->id, (int) $cached['courseid']);
    }

    public function test_finalize_draft_course_accepts_unwrapped_course_structure(): void {
        $course = $this->getDataGenerator()->create_course();
        $userid = 2; // PHPUnit admin account id.

        $jobid = 'job-' . uniqid();

        $pending = operation_result::pending('module-op-1', 'processing', 10);
        $this->mockmodulegen->method('submit_fill_job_for_course')->willReturn($pending);
        $this->mockjobservice->method('wait_for_job')->willReturn($pending);

        $result = [
            'title' => 'Unwrapped course title',
            'summary' => 'Summary',
            'format' => 'topics',
            'sections' => [
                [
                    'title' => 'Section 1',
                    'summary' => '',
                    'modules' => [
                        [
                            'type' => 'page',
                            'title' => 'Module 1',
                            'summary' => 'M summary',
                            'instructions' => 'M instructions',
                        ],
                    ],
                ],
            ],
        ];

        $service = new designer_course_creation_service();
        $created = $service->finalize_draft_course($course->id, $result, $userid, $jobid);

        $this->assertDebuggingCalled(null, DEBUG_DEVELOPER);

        global $DB;

        $this->assertSame('Unwrapped course title', $created->fullname);
        $this->assertSame(1, (int) $DB->count_records('course_sections', ['course' => $course->id, 'section' => 1]));

        $cache = \cache::make('block_dixeo_designer', 'finalize_progress');
        $cached = $cache->get($jobid);
        $this->assertSame('done', $cached['phase']);
    }

    public function test_finalize_draft_course_writes_course_and_section_names_as_plain_text(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $pending = operation_result::pending('module-op-1', 'processing', 10);
        $this->mockmodulegen->method('submit_fill_job_for_course')->willReturn($pending);
        $this->mockjobservice->method('wait_for_job')->willReturn($pending);

        $result = [
            'title' => '<b>Rivers</b><script>alert(1)</script>',
            'sections' => [
                [
                    'title' => '<i>Source</i> to sea',
                    'modules' => [
                        ['type' => 'page', 'title' => 'Module 1', 'instructions' => 'M instructions'],
                    ],
                ],
            ],
        ];

        $created = (new designer_course_creation_service())->finalize_draft_course($course->id, $result, 2, 'djobplain');
        $this->assertDebuggingCalled(null, DEBUG_DEVELOPER);

        $this->assertStringNotContainsString('<', $created->fullname);
        $this->assertStringStartsWith('Rivers', $created->fullname);
        $this->assertSame(
            'Source to sea',
            $DB->get_field('course_sections', 'name', ['course' => $course->id, 'section' => 1])
        );
    }

    public function test_finalize_draft_course_stores_summaries_as_escaped_text(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $pending = operation_result::pending('module-op-1', 'processing', 10);
        $this->mockmodulegen->method('submit_fill_job_for_course')->willReturn($pending);
        $this->mockjobservice->method('wait_for_job')->willReturn($pending);

        $summary = "<img src=x onerror=alert(1)><script>x</script>a < b\nline2";
        $result = [
            'title' => 'Rivers',
            'summary' => $summary,
            'sections' => [
                [
                    'title' => 'Source',
                    'summary' => $summary,
                    'modules' => [
                        ['type' => 'page', 'title' => 'Module 1', 'instructions' => 'M instructions'],
                    ],
                ],
            ],
        ];

        (new designer_course_creation_service())->finalize_draft_course($course->id, $result, 2, 'djobsummary');
        $this->assertDebuggingCalled(null, DEBUG_DEVELOPER);

        $stored = [
            $DB->get_field('course', 'summary', ['id' => $course->id]),
            $DB->get_field('course_sections', 'summary', ['course' => $course->id, 'section' => 1]),
        ];
        foreach ($stored as $html) {
            $this->assertStringNotContainsString('<img', $html);
            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
            $this->assertStringContainsString('a &lt; b', $html);
            $this->assertStringContainsString("<br>\nline2", $html);
        }
    }

    public function test_finalize_draft_course_stores_empty_or_non_string_summaries_as_empty(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course(['summary' => 'Old summary']);
        $pending = operation_result::pending('module-op-1', 'processing', 10);
        $this->mockmodulegen->method('submit_fill_job_for_course')->willReturn($pending);
        $this->mockjobservice->method('wait_for_job')->willReturn($pending);

        $result = [
            'title' => 'Rivers',
            'summary' => ['<b>not text</b>'],
            'sections' => [
                [
                    'title' => 'Source',
                    'summary' => "  \n ",
                    'modules' => [
                        ['type' => 'page', 'title' => 'Module 1', 'instructions' => 'M instructions'],
                    ],
                ],
            ],
        ];

        (new designer_course_creation_service())->finalize_draft_course($course->id, $result, 2, 'djobemptysummary');
        $this->assertDebuggingCalled(null, DEBUG_DEVELOPER);

        $this->assertSame('', $DB->get_field('course', 'summary', ['id' => $course->id]));
        $this->assertSame(
            '',
            $DB->get_field('course_sections', 'summary', ['course' => $course->id, 'section' => 1])
        );
    }

    public function test_finalize_draft_course_refuses_too_many_modules_before_any_fill_job(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course(['fullname' => 'Draft']);
        $this->mockmodulegen->expects($this->never())->method('submit_fill_job_for_course');
        $this->mockjobservice->expects($this->never())->method('wait_for_job');

        // Ten sections of 28 and one of 21: 301 modules, with no section over its own cap.
        $module = ['type' => 'page', 'title' => 'Module', 'instructions' => 'Explain the goals in depth.'];
        $sections = [];
        foreach (array_merge(array_fill(0, 10, 28), [21]) as $count) {
            $sections[] = ['title' => 'Section', 'modules' => array_fill(0, $count, $module)];
        }

        try {
            (new designer_course_creation_service())->finalize_draft_course(
                $course->id,
                ['title' => 'Rivers', 'sections' => $sections],
                2,
                'djobtoomany'
            );
            $this->fail('An oversized structure was finalized.');
        } catch (\moodle_exception $e) {
            $this->assertSame('designerstructurevalidate_failed', $e->errorcode);
            $this->assertStringContainsString(
                get_string(
                    'designerstructurevalidate_too_many_modules',
                    'local_dixeo',
                    \local_dixeo\service\designer_structure_finalize_validation_service::MAX_MODULES_TOTAL
                ),
                $e->getMessage()
            );
        }

        $this->assertSame('Draft', $DB->get_field('course', 'fullname', ['id' => $course->id]));
        $this->assertFalse(\cache::make('block_dixeo_designer', 'finalize_progress')->get('djobtoomany'));
    }

    public function test_finalize_draft_course_folds_accents_into_the_shortname(): void {
        $course = $this->getDataGenerator()->create_course();
        $pending = operation_result::pending('module-op-1', 'processing', 10);
        $this->mockmodulegen->method('submit_fill_job_for_course')->willReturn($pending);
        $this->mockjobservice->method('wait_for_job')->willReturn($pending);

        $title = 'Découvrir et maîtriser les activités';
        $result = [
            'title' => $title,
            'sections' => [
                [
                    'title' => 'Section 1',
                    'modules' => [
                        ['type' => 'page', 'title' => 'Module 1', 'instructions' => 'M instructions'],
                    ],
                ],
            ],
        ];

        $created = (new designer_course_creation_service())->finalize_draft_course($course->id, $result, 2, 'djobaccent');
        $this->assertDebuggingCalled(null, DEBUG_DEVELOPER);

        $this->assertSame($title, $created->fullname);
        $this->assertSame('decouvrir-et-maitriser-les-activites', $created->shortname);
    }

    public function test_finalize_reports_module_fill_outcomes_through_the_local_dixeo_hook(): void {
        $course = $this->getDataGenerator()->create_course([
            'idnumber' => designer_course_creation_service::IDNUMBER_DRAFT_PREFIX . 'hook',
        ]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $pending = operation_result::pending('module-op-1', 'processing', 10);
        $this->mockmodulegen->method('submit_fill_job_for_course')->willReturn($pending);
        $this->mockjobservice->method('wait_for_job')->willReturn($pending);

        $dispatched = [];
        $this->redirectHook(
            \local_dixeo\hook\module_fill_finished::class,
            static function (\local_dixeo\hook\module_fill_finished $hook) use (&$dispatched): void {
                $dispatched[] = $hook;
            }
        );

        $this->setUser($teacher);
        (new designer_course_creation_service())->finalize_draft_course((int) $course->id, [
            'course_structure' => [
                'title' => 'Hooked course',
                'summary' => '',
                'format' => 'topics',
                'sections' => [
                    [
                        'title' => 'Section 1',
                        'summary' => '',
                        'modules' => [
                            [
                                'type' => 'page',
                                'title' => 'Module 1',
                                'summary' => 'Module summary',
                                'instructions' => 'Module instructions',
                            ],
                        ],
                    ],
                ],
            ],
        ], (int) $teacher->id, 'job-' . uniqid());
        $this->resetDebugging();

        $this->assertCount(1, $dispatched);
        $hook = $dispatched[0];
        $this->assertSame((int) $course->id, $hook->courseid);
        $this->assertSame((int) $teacher->id, $hook->userid);
        $this->assertSame('page', $hook->modulename);
        $this->assertSame('Module instructions', $hook->instructions);
        $this->assertSame(1, $hook->sectionnumber);
        $this->assertSame('Module 1', $hook->displaytitle);
        $this->assertSame('Module summary', $hook->summary);
        $this->assertFalse($hook->success);
        $this->assertSame(0, $hook->cmid);
        $this->assertSame('module-op-1', $hook->filljobid);
        $this->assertFalse(property_exists($hook, 'errormessage'));
    }

    public function test_finalize_binds_the_fill_wait_to_the_course_and_current_user(): void {
        $course = $this->getDataGenerator()->create_course([
            'idnumber' => designer_course_creation_service::IDNUMBER_DRAFT_PREFIX . 'bound',
        ]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $filljobid = \core\uuid::generate();

        $pending = operation_result::pending($filljobid, 'processing', 10);
        $this->mockmodulegen->method('submit_fill_job_for_course')->willReturn($pending);
        $this->mockjobservice->expects($this->once())
            ->method('wait_for_job')
            ->with($filljobid, 'fill_module', (int) $course->id, (int) $teacher->id)
            ->willReturn($pending);

        $this->setUser($teacher);
        (new designer_course_creation_service())->finalize_draft_course(
            (int) $course->id,
            $this->single_module_structure('page'),
            (int) $teacher->id,
            'job-' . uniqid()
        );
        $this->resetDebugging();
    }

    public function test_finalize_creates_no_module_when_the_fill_result_has_another_type(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course([
            'idnumber' => designer_course_creation_service::IDNUMBER_DRAFT_PREFIX . 'mismatch',
        ]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $filljobid = \core\uuid::generate();

        $this->mockmodulegen->method('submit_fill_job_for_course')
            ->willReturn(operation_result::pending($filljobid, 'processing', 10));
        $pageresult = [
            'moduleType' => 'page',
            'creation' => [
                [
                    'action' => 'create_module',
                    'save_as' => 'module',
                    'fields' => [
                        'name' => ['source' => '$.name'],
                        'intro' => ['source' => '$.intro'],
                        'content' => ['source' => '$.content'],
                    ],
                ],
            ],
            'data' => [
                'name' => 'Generated page',
                'intro' => 'Intro',
                'content' => '<p>Body</p>',
            ],
        ];
        $this->mockjobservice->method('wait_for_job')->willReturn(operation_result::completed($filljobid, $pageresult));
        $this->mockjobservice->method('get_job_status')->willReturn(new \local_dixeo\dto\job_status(
            jobid: $filljobid,
            type: 'module',
            status: 'completed',
            progress: 100,
            createdat: time(),
            result: $pageresult
        ));

        $dispatched = [];
        $this->redirectHook(
            \local_dixeo\hook\module_fill_finished::class,
            static function (\local_dixeo\hook\module_fill_finished $hook) use (&$dispatched): void {
                $dispatched[] = $hook;
            }
        );

        $before = $DB->count_records('course_modules', ['course' => $course->id]);

        $this->setUser($teacher);
        (new designer_course_creation_service())->finalize_draft_course(
            (int) $course->id,
            $this->single_module_structure('quiz'),
            (int) $teacher->id,
            'job-' . uniqid()
        );
        $this->resetDebugging();

        $this->assertSame($before, $DB->count_records('course_modules', ['course' => $course->id]));
        $this->assertCount(1, $dispatched);
        $this->assertSame('quiz', $dispatched[0]->modulename);
        $this->assertFalse($dispatched[0]->success);
        $this->assertSame(0, $dispatched[0]->cmid);
    }

    public function test_finalize_rejects_over_long_module_instructions_before_any_fill_job(): void {
        $course = $this->getDataGenerator()->create_course([
            'idnumber' => designer_course_creation_service::IDNUMBER_DRAFT_PREFIX . 'toolong',
        ]);
        $userid = (int) get_admin()->id;
        $jobid = 'job-' . uniqid();

        $submissions = new \block_dixeo_designer\service\submission\service();
        $structures = new \block_dixeo_designer\service\structure\repository();
        $submissions->save_submission($jobid, $userid, 'Prompt', null);
        $submissions->set_draft_and_remote_job($submissions->get_submission($jobid), (int) $course->id, null);
        $structures->save_structure($jobid, $userid, '', $this->single_module_structure(
            'page',
            str_repeat('a', \local_dixeo\util\input_limits::MAX_INSTRUCTIONS_CHARS + 1)
        ));

        $this->mockmodulegen->expects($this->never())->method('submit_fill_job_for_course');

        $service = new \block_dixeo_designer\service\designer_service(
            $submissions,
            null,
            $structures,
            new designer_course_creation_service()
        );

        try {
            $service->finalize_course($jobid, $userid, true);
            $this->fail('An over-long module instruction must stop the finalize.');
        } catch (\moodle_exception $e) {
            $this->assertSame('designerstructurevalidate_failed', $e->errorcode);
            $expected = get_string(
                'designerstructurevalidate_fill_instructions_too_long',
                'local_dixeo',
                ['max' => \local_dixeo\util\input_limits::MAX_INSTRUCTIONS_CHARS]
            );
            $this->assertStringContainsString($expected, $e->getMessage());
        }
    }

    /**
     * A course structure with one section holding one module of the given type.
     *
     * @param string $type Dixeo module type.
     * @param string $instructions Module instructions.
     * @return array
     */
    private function single_module_structure(string $type, string $instructions = 'Module instructions'): array {
        return [
            'course_structure' => [
                'title' => 'Structured course',
                'summary' => '',
                'format' => 'topics',
                'sections' => [
                    [
                        'title' => 'Section 1',
                        'summary' => '',
                        'modules' => [
                            [
                                'type' => $type,
                                'title' => 'Module 1',
                                'summary' => 'Module summary',
                                'instructions' => $instructions,
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function test_finalize_draft_course_returns_null_when_course_missing(): void {
        $userid = 2;
        $jobid = 'job-' . uniqid();
        $missingid = 999999001;

        $result = [
            'title' => 'Ghost',
            'sections' => [],
        ];

        $service = new designer_course_creation_service();
        $created = $service->finalize_draft_course($missingid, $result, $userid, $jobid);

        $this->assertNull($created);
    }

    public function test_delete_draft_course_force_deletes_even_without_draft_prefix(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course([
            'idnumber' => '',
        ]);

        $service = new designer_course_creation_service();
        $this->assertTrue($service->delete_draft_course((int) $course->id, true));

        $this->assertFalse($DB->record_exists('course', ['id' => $course->id]));
    }

    public function test_delete_generated_content_modules_preserving_uploads_removes_other_modules_only(): void {
        global $DB;

        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $upload = $dg->create_module('resource', [
            'course' => $course->id,
            'section' => 0,
            'idnumber' => file_service::CM_IDNUMBER_DESIGNER_UPLOAD,
        ]);
        $page = $dg->create_module('page', [
            'course' => $course->id,
            'section' => 1,
        ]);

        $service = new designer_course_creation_service();
        $service->delete_generated_content_modules_preserving_uploads((int) $course->id);

        $this->assertTrue($DB->record_exists('course_modules', ['id' => $upload->cmid]));
        $this->assertFalse($DB->record_exists('course_modules', ['id' => $page->cmid]));
    }

    public function test_delete_draft_course_refuses_a_course_that_is_not_a_recorded_draft(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course([
            'idnumber' => designer_course_creation_service::IDNUMBER_DRAFT_PREFIX . 'evil',
        ]);

        $this->assertFalse((new designer_course_creation_service())->delete_draft_course((int) $course->id));
        $this->assertTrue($DB->record_exists('course', ['id' => $course->id]));
    }

    public function test_delete_draft_course_deletes_a_recorded_draft(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $drafts = new draft_repository();
        $drafts->add((int) $course->id);

        $this->assertTrue((new designer_course_creation_service($drafts))->delete_draft_course((int) $course->id));
        $this->assertFalse($DB->record_exists('course', ['id' => $course->id]));
        $this->assertFalse($drafts->exists((int) $course->id));
    }

    public function test_finalize_draft_course_removes_the_draft_record(): void {
        $course = $this->getDataGenerator()->create_course();
        $drafts = new draft_repository();
        $drafts->add((int) $course->id);
        $pending = operation_result::pending('module-op-1', 'processing', 10);
        $this->mockmodulegen->method('submit_fill_job_for_course')->willReturn($pending);
        $this->mockjobservice->method('wait_for_job')->willReturn($pending);

        $result = [
            'title' => 'Rivers',
            'sections' => [
                ['title' => 'Source', 'modules' => [
                    ['type' => 'page', 'title' => 'Module 1', 'instructions' => 'M instructions'],
                ]],
            ],
        ];
        (new designer_course_creation_service($drafts))->finalize_draft_course($course->id, $result, 2, 'djobdraftrow');
        $this->assertDebuggingCalled(null, DEBUG_DEVELOPER);

        $this->assertFalse($drafts->exists((int) $course->id));
    }

    public function test_restore_draft_course_metadata_after_cancel_records_a_fresh_draft(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $DB->insert_record('block_dixeo_designer_draft', (object) ['courseid' => $course->id, 'timecreated' => 1000]);
        $before = time();

        $service = new designer_course_creation_service();
        $this->assertTrue($service->restore_draft_course_metadata_after_cancel((int) $course->id));

        $this->assertSame(1, $DB->count_records('block_dixeo_designer_draft', ['courseid' => $course->id]));
        $this->assertGreaterThanOrEqual(
            $before,
            (int) $DB->get_field('block_dixeo_designer_draft', 'timecreated', ['courseid' => $course->id])
        );

        $DB->delete_records('block_dixeo_designer_draft', ['courseid' => $course->id]);
        $this->assertTrue($service->restore_draft_course_metadata_after_cancel((int) $course->id));
        $this->assertTrue((new draft_repository())->exists((int) $course->id));
    }

    public function test_restore_draft_course_metadata_after_cancel_sets_draft_like_fields(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course([
            'fullname' => 'Finalized title',
            'shortname' => 'fin-' . random_string(6),
            'idnumber' => '',
            'summary' => 'Was finalized',
        ]);

        $service = new designer_course_creation_service();
        $this->assertTrue($service->restore_draft_course_metadata_after_cancel((int) $course->id));

        $row = $DB->get_record('course', ['id' => $course->id], '*', MUST_EXIST);
        $this->assertStringStartsWith(designer_course_creation_service::IDNUMBER_DRAFT_PREFIX, (string) $row->idnumber);
        $this->assertSame(get_string('designer_draft_course_name', 'block_dixeo_designer'), $row->fullname);
        $this->assertSame('', (string) $row->summary);
    }

    public function test_relocate_designer_upload_resources_moves_tagged_modules_to_last_resources_section(): void {
        global $DB;

        $dg = $this->getDataGenerator();
        $course = $dg->create_course(['numsections' => 2]);
        $resource = $dg->create_module('resource', [
            'course' => $course->id,
            'section' => 1,
            'idnumber' => file_service::CM_IDNUMBER_DESIGNER_UPLOAD,
        ]);

        $service = new file_service();
        $service->relocate_designer_upload_resources_after_finalize((int) $course->id, 2);

        $cm = $DB->get_record('course_modules', ['id' => $resource->cmid], '*', MUST_EXIST);
        $sec = $DB->get_record('course_sections', ['id' => $cm->section], '*', MUST_EXIST);
        $this->assertSame(3, (int) $sec->section);
        $this->assertSame(get_string('resources', 'block_dixeo_designer'), $sec->name);

        $format = course_get_format($course->id);
        $this->assertGreaterThanOrEqual(3, $format->get_last_section_number());
    }

    public function test_relocate_designer_upload_resources_noop_when_no_tagged_modules(): void {
        global $DB;

        $dg = $this->getDataGenerator();
        $course = $dg->create_course(['numsections' => 1]);
        $dg->create_module('resource', [
            'course' => $course->id,
            'section' => 1,
            'idnumber' => 'other_id',
        ]);

        $service = new file_service();
        $service->relocate_designer_upload_resources_after_finalize((int) $course->id, 1);

        $resourcesname = get_string('resources', 'block_dixeo_designer');
        $this->assertSame(0, (int) $DB->count_records('course_sections', [
            'course' => $course->id,
            'name' => $resourcesname,
        ]));
    }

    public function test_relocate_designer_upload_resources_explicit_target_after_certificate_section(): void {
        global $DB;

        $dg = $this->getDataGenerator();
        $course = $dg->create_course(['numsections' => 2]);
        $resource = $dg->create_module('resource', [
            'course' => $course->id,
            'section' => 1,
            'idnumber' => file_service::CM_IDNUMBER_DESIGNER_UPLOAD,
        ]);

        $service = new file_service();
        // Two content sections; certificate took section 3; resources must use section 4.
        $service->relocate_designer_upload_resources_after_finalize((int) $course->id, 2, 4);

        $cm = $DB->get_record('course_modules', ['id' => $resource->cmid], '*', MUST_EXIST);
        $sec = $DB->get_record('course_sections', ['id' => $cm->section], '*', MUST_EXIST);
        $this->assertSame(4, (int) $sec->section);
    }

    public function test_apply_self_enrol_if_enabled_noop_when_block_setting_off(): void {
        global $DB;

        if (!enrol_is_enabled('self')) {
            $this->markTestSkipped('The enrol_self plugin is disabled.');
        }

        set_config('self_enrol_configure', 0, 'block_dixeo_designer');

        $course = $this->getDataGenerator()->create_course();
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'self'], '*', IGNORE_MISSING);
        $this->assertNotFalse($instance);

        $instance->status = ENROL_INSTANCE_DISABLED;
        $instance->password = '';
        $instance->timemodified = time();
        $DB->update_record('enrol', $instance);

        $service = new designer_course_creation_service();
        $m = new \ReflectionMethod($service, 'apply_self_enrol_if_enabled');
        $m->setAccessible(true);
        $m->invoke($service, (int) $course->id);

        $after = $DB->get_record('enrol', ['id' => $instance->id], '*', MUST_EXIST);
        $this->assertSame(ENROL_INSTANCE_DISABLED, (int) $after->status);
        $this->assertSame('', (string) $after->password);
    }

    public function test_apply_self_enrol_if_enabled_configures_when_block_setting_on(): void {
        global $DB;

        if (!enrol_is_enabled('self')) {
            $this->markTestSkipped('The enrol_self plugin is disabled.');
        }

        set_config('self_enrol_configure', 1, 'block_dixeo_designer');
        set_config('self_enrol_generate_key', 1, 'block_dixeo_designer');

        $course = $this->getDataGenerator()->create_course();
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'self'], '*', IGNORE_MISSING);
        $this->assertNotFalse($instance);

        $instance->status = ENROL_INSTANCE_DISABLED;
        $instance->password = '';
        $instance->timemodified = time();
        $DB->update_record('enrol', $instance);

        $service = new designer_course_creation_service();
        $m = new \ReflectionMethod($service, 'apply_self_enrol_if_enabled');
        $m->setAccessible(true);
        $m->invoke($service, (int) $course->id);

        $after = $DB->get_record('enrol', ['id' => $instance->id], '*', MUST_EXIST);
        $this->assertSame(ENROL_INSTANCE_ENABLED, (int) $after->status);
        $this->assertNotSame('', trim((string) $after->password));
    }

    /**
     * Section image jobs are queued for dixeo and tiles when that format is the site default.
     */
    public function test_section_images_after_finalize_allowed_for_dixeo_and_tiles(): void {
        $course = $this->getDataGenerator()->create_course();
        $courseid = (int) $course->id;
        $service = new designer_course_creation_service();
        $method = new \ReflectionMethod($service, 'section_images_after_finalize_allowed');
        $method->setAccessible(true);

        $this->enable_section_image_generation();

        set_config('format', 'topics', 'moodlecourse');
        $this->assertFalse($method->invoke($service, $courseid));

        $this->set_course_format($courseid, 'dixeo');
        set_config('format', 'dixeo', 'moodlecourse');
        $this->assertSame(
            plugin_installation_service::is_component_installed('format_dixeo'),
            $method->invoke($service, $courseid)
        );

        $this->set_course_format($courseid, 'tiles');
        set_config('format', 'tiles', 'moodlecourse');
        set_config('allowphototiles', 1, 'format_tiles');
        $tilesinstalled = plugin_installation_service::is_component_installed('format_tiles');
        $this->assertSame($tilesinstalled, $method->invoke($service, $courseid));

        set_config('allowphototiles', 0, 'format_tiles');
        $this->assertFalse($method->invoke($service, $courseid));

        set_config('allowphototiles', 1, 'format_tiles');
        set_config('format', 'dixeo', 'moodlecourse');
        $this->assertFalse($method->invoke($service, $courseid));
    }

    /**
     * A user who may not create courses in the Dixeo category gets no draft course.
     */
    public function test_create_draft_course_requires_course_create_in_the_category(): void {
        global $DB;

        $name = get_string('default_categoryname', 'block_dixeo_designer');
        $category = $this->getDataGenerator()->create_category(['name' => $name]);
        $user = $this->create_designer_user();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'coursecreator']);
        role_assign($roleid, $user->id, \context_system::instance()->id);
        $prohibit = $this->getDataGenerator()->create_role();
        assign_capability('moodle/course:create', CAP_PROHIBIT, $prohibit, \context_coursecat::instance($category->id)->id);
        role_assign($prohibit, $user->id, \context_coursecat::instance($category->id)->id);
        $this->setUser($user);
        $coursesbefore = $DB->count_records('course');

        try {
            (new designer_course_creation_service())->create_draft_course((int) $user->id);
            $this->fail('A draft course was created without moodle/course:create.');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $this->assertSame($coursesbefore, $DB->count_records('course'));
    }

    /**
     * A missing Dixeo category is not created for a user who may not manage categories.
     */
    public function test_create_draft_course_does_not_create_the_category_without_category_manage(): void {
        global $DB;

        $user = $this->create_designer_user();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'coursecreator']);
        role_assign($roleid, $user->id, \context_system::instance()->id);
        $this->setUser($user);
        $name = get_string('default_categoryname', 'block_dixeo_designer');
        $coursesbefore = $DB->count_records('course');

        try {
            (new designer_course_creation_service())->create_draft_course((int) $user->id);
            $this->fail('The Dixeo category was created without moodle/category:manage.');
        } catch (\moodle_exception $e) {
            $this->assertSame('categorymissing', $e->errorcode);
        }
        $this->assertFalse($DB->record_exists('course_categories', ['name' => $name, 'parent' => 0]));
        $this->assertSame($coursesbefore, $DB->count_records('course'));

        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category(['name' => $name]);
        $this->setUser($user);
        $course = (new designer_course_creation_service())->create_draft_course((int) $user->id);
        $this->assertSame((int) $category->id, (int) $course->category);
    }

    /**
     * Create a user who holds local/dixeo:create at system level.
     *
     * @return \stdClass
     */
    private function create_designer_user(): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('local/dixeo:create', CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $user->id, \context_system::instance()->id);
        return $user;
    }

    /**
     * Enable local_dixeo section image generation for this test.
     */
    private function enable_section_image_generation(): void {
        set_config('image_generation_section_mode', policy::MODE_GENERATE, 'local_dixeo');
    }

    /**
     * Set course.format without requiring the format plugin to be installed.
     *
     * @param int $courseid
     * @param string $format
     */
    private function set_course_format(int $courseid, string $format): void {
        global $DB;
        $DB->set_field('course', 'format', $format, ['id' => $courseid]);
    }
}
