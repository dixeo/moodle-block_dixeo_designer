<?php
// This file is part of Moodle - https://moodle.org/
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

use block_dixeo_designer\external\course\get_structure;
use block_dixeo_designer\local\generated_image;
use block_dixeo_designer\service\designer_course_creation_service;
use block_dixeo_designer\service\designer_service;
use local_dixeo\dto\job_binding_metadata;
use local_dixeo\dto\job_status;
use local_dixeo\dto\operation_result;
use local_dixeo\repository\image\credit_repository;
use local_dixeo\service\image\failure_message;
use local_dixeo\service\image\policy;
use local_dixeo\service\image\search\attribution;
use local_dixeo\service\image\structure\structure_target;
use local_dixeo\service\image\structure\writer;
use local_dixeo\service\image_credit_service;
use local_dixeo\service\image_generation_service;

/**
 * Course images from the image search in the Course Designer.
 *
 * @package    block_dixeo_designer
 * @category   test
 * @copyright  2026 Dixeo
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_dixeo_designer\service\designer_service
 */
final class designer_image_search_test extends \advanced_testcase {
    /** @var \stdClass User. */
    private \stdClass $user;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->user = $this->getDataGenerator()->create_user();
        $this->setUser($this->user);
        set_config('image_generation_enabled', 1, 'local_dixeo');
        set_config('image_generation_course_mode', policy::MODE_GENERATE, 'local_dixeo');
    }

    /**
     * Finalizing asks local_dixeo to fulfil the course image by the image source.
     */
    public function test_the_fulfilment_method_is_called(): void {
        $jobid = 'job-' . uniqid();
        $course = $this->getDataGenerator()->create_course();
        $structures = $this->createMock(\block_dixeo_designer\service\structure\repository::class);
        $structures->method('get_by_jobid')->willReturn((object) ['jobid' => $jobid, 'imagejobid' => '', 'structure' => '{}']);
        $images = $this->createMock(image_generation_service::class);
        $images->expects($this->once())->method('submit_course_image_fulfilment')
            ->with((int) $course->id)
            ->willReturn(new operation_result(false, 'image-1', null, null, 'pending'));
        $images->expects($this->never())->method('submit_course_image_job');
        $service = $this->service($structures, null, $images);

        $queue = new \ReflectionMethod($service, 'queue_finalize_course_image_tracking');
        $queue->setAccessible(true);
        $queue->invoke($service, $jobid, (int) $this->user->id, (int) $course->id, 'quick', []);
    }

    /**
     * An empty search gives the no-result state and the course image is unchanged.
     */
    public function test_empty_result_gives_the_no_result_state(): void {
        [$jobid, $structures] = $this->structure_with_image_job();
        $before = $structures->get_by_jobid($jobid)->structure;

        $status = $this->service($structures, $this->jobs(['source' => 'none', 'keywords' => ['x']]))
            ->get_structure_image_status($jobid, (int) $this->user->id);

        $this->assertTrue($status['failed']);
        $this->assertSame(get_string('error:image_search_no_result', 'local_dixeo'), $status['error']);
        $row = $structures->get_by_jobid($jobid);
        $this->assertSame(failure_message::CODE_NO_RESULT, $row->imageerror);
        $this->assertSame($before, $row->structure);
    }

    /**
     * A searched image records its credit, which the course overview copy also resolves; the
     * preview context carries the caption, escaped.
     */
    public function test_searched_result_records_the_credit_and_the_preview_shows_it(): void {
        [$jobid, $structures, $course] = $this->structure_with_image_job();
        $bytes = $this->jpeg();
        $result = [
            'source' => 'searched',
            'image_base64' => base64_encode($bytes),
            'format' => 'jpeg',
            'attribution' => [
                'title' => '"><img src=x onerror=alert(1)>', 'creator' => '<script>x</script>', 'license' => 'by',
                'license_version' => '4.0', 'license_url' => 'https://creativecommons.org/licenses/by/4.0/',
                'source_url' => 'https://example.org/leaf', 'provider' => 'openverse', 'source' => 'flickr',
            ],
        ];

        $status = $this->service($structures, $this->jobs($result))->get_structure_image_status($jobid, (int) $this->user->id);

        $this->assertTrue($status['completed']);
        $this->assertNotNull(credit_repository::get_by_hash(sha1($bytes)));
        $preview = generated_image::get_owned_file($status['image'], (int) $this->user->id);
        $this->assertSame('cc-4.0', $preview->get_license());
        $this->assertSame('https://example.org/leaf', $preview->get_source());
        $this->assertNotEmpty($preview->get_author());
        $this->setAdminUser();
        writer::apply_from_job_result(
            structure_target::course_overview((int) $course->id)->get_scope(),
            (int) $course->id,
            $result,
            (int) get_admin()->id,
            attribution::from_result($result)
        );
        $files = get_file_storage()->get_area_files(
            \context_course::instance($course->id)->id,
            'course',
            'overviewfiles',
            0,
            'id',
            false
        );
        $coverhash = reset($files)->get_contenthash();
        $this->assertArrayHasKey($coverhash, image_credit_service::for_hashes([$coverhash]));

        $cover = reset($files);
        $this->assertSame('cc-4.0', $cover->get_license());

        $html = $status['imagecredithtml'];
        $this->assertStringContainsString('target="_blank"', $html);
        $this->assertStringContainsString('class="dixeo-image-credit"', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    /**
     * Finalizing copies the preview with its author, license and source.
     */
    public function test_finalize_copy_keeps_the_credit(): void {
        [$jobid, $structures, $course] = $this->structure_with_image_job();
        $service = $this->service($structures, $this->jobs($this->searched_result($this->jpeg())));
        $image = $service->get_structure_image_status($jobid, (int) $this->user->id)['image'];
        $this->setAdminUser();

        $copy = new \ReflectionMethod($service, 'try_apply_designer_saved_image_to_course');
        $copy->setAccessible(true);
        $copy->invoke($service, (int) $course->id, $image, (int) $this->user->id);

        $contextid = \context_course::instance($course->id)->id;
        $files = get_file_storage()->get_area_files($contextid, 'course', 'overviewfiles', 0, 'id', false);
        $cover = reset($files);
        $this->assertSame('Jane Doe', $cover->get_author());
        $this->assertSame('cc-4.0', $cover->get_license());
        $this->assertSame('https://example.org/leaf', $cover->get_source());
    }

    /**
     * An edit of a searched image keeps its credit as an adaptation, and an unrelated new image has none.
     */
    public function test_edited_image_keeps_the_credit(): void {
        [$jobid, $structures, $course] = $this->structure_with_image_job();
        $userid = (int) $this->user->id;
        $bytes = $this->jpeg();
        $this->service($structures, $this->jobs($this->searched_result($bytes)))->get_structure_image_status($jobid, $userid);
        (new \local_dixeo\repository\job_repository())->register(
            'remote-edit',
            (int) $course->id,
            $userid,
            'default',
            'image_edit',
            'block_dixeo_designer',
            job_binding_metadata::for_course((int) $course->id)->with_source_image(base64_encode($bytes))
        );
        $structures->set_image_state($jobid, 'remote-edit', 'processing', null);
        $edited = ['image_base64' => base64_encode($this->jpeg(60))];

        $status = $this->service($structures, $this->jobs($edited))->get_structure_image_status($jobid, $userid);

        $this->assertStringContainsString('Adapted from: ', $status['imagecredithtml']);
        $preview = generated_image::get_owned_file($status['image'], $userid);
        $this->assertSame('Jane Doe', $preview->get_author());

        $structures->set_image_state($jobid, 'remote-new', 'processing', null);
        $new = ['image_base64' => base64_encode($this->jpeg(70))];
        $status = $this->service($structures, $this->jobs($new))->get_structure_image_status($jobid, $userid);
        $this->assertSame('', $status['imagecredithtml']);
        $this->assertNull(generated_image::get_owned_file($status['image'], $userid)->get_author());
    }

    /**
     * Statuses without a new image keep the credit of the current one, and so does loading the structure.
     */
    public function test_every_read_returns_the_current_credit(): void {
        [$jobid, $structures] = $this->structure_with_image_job();
        $userid = (int) $this->user->id;
        $service = $this->service($structures, $this->jobs($this->searched_result($this->jpeg())));
        $credit = $service->get_structure_image_status($jobid, $userid)['imagecredithtml'];
        $this->assertNotSame('', $credit);

        // The job is done and its id cleared.
        $this->assertSame($credit, $service->get_structure_image_status($jobid, $userid)['imagecredithtml']);
        foreach ([job_status::STATUS_PENDING, job_status::STATUS_PROCESSING, job_status::STATUS_FAILED] as $state) {
            $structures->set_image_state($jobid, 'remote-image', 'processing', null);
            $status = $this->service($structures, $this->jobs([], $state))->get_structure_image_status($jobid, $userid);
            $this->assertSame($credit, $status['imagecredithtml'], $state);
        }

        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('local/dixeo:create', CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $userid, \context_system::instance()->id);
        $_POST['sesskey'] = sesskey();
        $this->assertSame($credit, get_structure::execute($jobid, sesskey())['imagecredithtml']);
    }

    /**
     * The credit belongs to the image of the structure, not to the owner's newest preview.
     */
    public function test_credit_is_the_one_of_the_structure_image(): void {
        [$jobid, $structures, $course] = $this->structure_with_image_job();
        $userid = (int) $this->user->id;
        $service = $this->service($structures, $this->jobs($this->searched_result($this->jpeg())));
        $image = $service->get_structure_image_status($jobid, $userid)['image'];

        $this->assertNotSame('', generated_image::credit_html($image, $userid, (int) $course->id));
        $this->assertSame('', generated_image::credit_html('', $userid, (int) $course->id));
        $this->assertSame('', generated_image::credit_html($image . 'x', $userid, (int) $course->id));
        $this->assertSame('', generated_image::credit_html($image, $userid + 1, (int) $course->id));
        $this->assertSame('', generated_image::credit_html($image, $userid, (int) SITEID));
    }

    /**
     * A searched image without a usable credit is refused and the current image stays.
     */
    public function test_searched_image_without_a_credit_is_refused(): void {
        [$jobid, $structures] = $this->structure_with_image_job();
        $result = $this->searched_result($this->jpeg());
        unset($result['attribution']);

        $status = $this->service($structures, $this->jobs($result))->get_structure_image_status($jobid, (int) $this->user->id);

        $this->assertDebuggingCalled();
        $this->assertTrue($status['failed']);
        $this->assertNull($status['image']);
        $row = $structures->get_by_jobid($jobid);
        $this->assertSame(failure_message::CODE_FAILED, $row->imageerror);
        $files = get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'block_dixeo_designer',
            generated_image::FILEAREA,
            (int) $this->user->id,
            'id',
            false
        );
        $this->assertSame([], $files);
    }

    /**
     * Searched job result credited to Jane Doe.
     *
     * @param string $bytes Image bytes.
     * @return array
     */
    private function searched_result(string $bytes): array {
        return [
            'source' => 'searched',
            'image_base64' => base64_encode($bytes),
            'format' => 'jpeg',
            'attribution' => [
                'title' => 'Leaf', 'creator' => 'Jane Doe', 'license' => 'by', 'license_version' => '4.0',
                'license_url' => 'https://creativecommons.org/licenses/by/4.0/',
                'source_url' => 'https://example.org/leaf', 'provider' => 'openverse', 'source' => 'flickr',
            ],
        ];
    }

    /**
     * Designer service over the given collaborators.
     *
     * @param mixed $structures Structure repository.
     * @param mixed $jobs Job service, or null.
     * @param mixed $images Image service, or null.
     * @return designer_service
     */
    private function service($structures, $jobs = null, $images = null): designer_service {
        $service = new designer_service(
            new \block_dixeo_designer\service\submission\service(),
            new \block_dixeo_designer\service\submission\file_service(),
            $structures,
            $this->createMock(designer_course_creation_service::class),
            null,
            $jobs
        );
        if ($images !== null) {
            $property = new \ReflectionProperty(designer_service::class, 'imageservice');
            $property->setAccessible(true);
            $property->setValue($service, $images);
        }
        return $service;
    }

    /**
     * Saved submission and structure with a running image job.
     *
     * @return array{0: string, 1: \block_dixeo_designer\service\structure\repository, 2: \stdClass}
     */
    private function structure_with_image_job(): array {
        global $DB;
        $jobid = 'd' . bin2hex(random_bytes(16));
        $course = $this->getDataGenerator()->create_course();
        $submissions = new \block_dixeo_designer\service\submission\service();
        $structures = new \block_dixeo_designer\service\structure\repository();
        $submissions->save_submission($jobid, (int) $this->user->id, 'Prompt', null);
        $DB->set_field('block_dixeo_designer_submission', 'courseid', $course->id, ['jobid' => $jobid]);
        $structures->save_structure($jobid, (int) $this->user->id, '', ['course_structure' => ['title' => 'C', 'sections' => []]]);
        $structures->set_image_state($jobid, 'remote-image', 'processing', null);
        return [$jobid, $structures, $course];
    }

    /**
     * Job service answering one job with the given result.
     *
     * @param array $result Job result.
     * @param string $state Job status.
     * @return \local_dixeo\service\job_service
     */
    private function jobs(array $result, string $state = job_status::STATUS_COMPLETED): \local_dixeo\service\job_service {
        $jobs = $this->getMockBuilder(\local_dixeo\service\job_service::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get_job_status'])
            ->getMock();
        $jobs->method('get_job_status')->willReturn(new job_status(
            jobid: 'remote-image',
            type: 'search_image',
            status: $state,
            progress: 100,
            createdat: time(),
            result: $result,
        ));
        return $jobs;
    }

    /**
     * Small JPEG.
     *
     * @param int $width Width, to get different bytes.
     * @return string
     */
    private function jpeg(int $width = 40): string {
        $image = imagecreatetruecolor($width, 30);
        imagefill($image, 0, 0, imagecolorallocate($image, 40, 160, 60));
        ob_start();
        imagejpeg($image);
        return (string) ob_get_clean();
    }
}
