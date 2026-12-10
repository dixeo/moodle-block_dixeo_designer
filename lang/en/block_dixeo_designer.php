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
 * Strings for component 'block_dixeo_designer'
 *
 * @package    block_dixeo_designer
 * @author     Josemaria Bolanos <admin@mako.digital>
 * @copyright  2025 Dixeo (contact@dixeo.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['attachfile'] = 'Attach source documents that will be used to generate the course. Source files are limited to 50MB total, and 20MB per file.';
$string['blocktitle'] = 'Course Designer';
$string['cachedef_finalize_progress'] = 'Course finalization progress for designer jobs';
$string['cachedef_prepare_progress'] = 'Course preparation progress for designer jobs';
$string['categorymissing'] = 'The course category "{$a}" does not exist and you are not allowed to create it. Ask an administrator to create it.';
$string['categoryname'] = 'Category for created courses';
$string['categoryname_desc'] = 'Enter the name of the top-level course category where courses created by Course Designer will be placed. The category will be created if it does not exist.';
$string['certificate_generation'] = 'Enable Certificate Generation';
$string['certificate_generation_description'] = 'Enable or disable the generation of course completion certificates.';
$string['certificate_location'] = 'Certificate Location';
$string['certificate_location_description'] = 'Select where the certificate will be displayed.';
$string['certificate_name'] = 'Certificate of Achievement';
$string['certificate_section'] = 'Certificate of Achievement';
$string['certificate_section_intro'] = 'Retrieve your certificate of achievement once the course is completed.';
$string['certificate_settings_help'] = '';
$string['certificate_template'] = 'Certificate Template';
$string['certificate_template_description'] = 'Select the template to use when generating the course certificate.';
$string['certificate_unavailable'] = 'Certificate generation is not available. Please install the Course Certificate (mod_coursecertificate) and Tool Certificate (tool_certificate) plugins.';
$string['consent_designer_link'] = 'You must first review and accept the {$a} to design a course';
$string['consent_designer_link_terms'] = 'Dixeo Terms of Use';
$string['course_generated'] = 'Your course «<b> {$a} </b>» has been generated successfully!';
$string['coursetemplate'] = 'Default pedagogical template';
$string['coursetemplate_desc'] = 'Select the default pedagogical template used by Course Designer.';
$string['coursetemplate_none'] = 'None';
$string['create_course'] = 'Create course';
$string['default_categoryname'] = 'Dixeo courses';
$string['designacourse'] = 'Design a course';
$string['designer_add_activity'] = 'Add new activity';
$string['designer_add_section'] = 'Add new section';
$string['designer_cancel'] = 'Cancel';
$string['designer_cancelling'] = 'Cancelling...';
$string['designer_change_activity_type'] = 'Change activity type';
$string['designer_collapse_all'] = 'Collapse all';
$string['designer_confirm_delete'] = 'Confirm Delete';
$string['designer_copy_suffix'] = ' (Copy)';
$string['designer_default_file_prompt'] = 'Generate a course structure grounded in the uploaded files.';
$string['designer_default_module_prompt'] = 'Generate the full learning content for this module.';
$string['designer_delete'] = 'Delete';
$string['designer_delete_module_confirm'] = 'Are you sure you want to delete this module?';
$string['designer_delete_section_confirm'] = 'Are you sure you want to delete this section and all its modules?';
$string['designer_draft_course_name'] = '[Draft] New course';
$string['designer_duplicate'] = 'Duplicate';
$string['designer_edit'] = 'Edit';
$string['designer_error_cancel_failed'] = 'Cancel failed';
$string['designer_error_connection'] = 'The connection to the server was lost. Check your network and try again.';
$string['designer_error_connection_finalize'] = 'The connection was lost while the course was being created. It may have been created anyway: check your courses before starting again.';
$string['designer_error_delete_failed'] = 'Delete failed';
$string['designer_error_description_too_long'] = 'The course description is too long. Use at most {$a} characters.';
$string['designer_error_finalize_failed'] = 'Finalize failed';
$string['designer_error_generation_failed_inline'] = 'Generation failed';
$string['designer_error_image_instructions_too_long'] = 'The image instructions are too long. Use at most {$a} characters.';
$string['designer_error_job_in_progress'] = 'This course is already being generated. Wait for it to finish.';
$string['designer_error_save_structure_failed'] = 'Could not save structure';
$string['designer_error_status_check_failed'] = 'Status check failed';
$string['designer_error_structure_start_failed'] = 'Could not start structure generation';
$string['designer_error_structure_too_large'] = 'The course structure is too large to save.';
$string['designer_error_unexpected'] = 'Something went wrong. Please try again or contact your administrator.';
$string['designer_error_upload_failed'] = 'Upload failed';
$string['designer_expand_all'] = 'Expand all';
$string['designer_filesyncfailed'] = 'Uploaded files could not be synchronized before module generation: {$a}';
$string['designer_filesynctimeout'] = 'Uploaded files did not finish synchronizing in time for module generation.';
$string['designer_image_close_dialog'] = 'Close image dialog';
$string['designer_image_finalize_notice_background'] = 'Create course';
$string['designer_image_finalize_notice_body'] = 'The course image is not ready yet. If you create the course now the image generation will continue in the background and the image will be added to the course when it is ready.';
$string['designer_image_finalize_notice_title'] = 'Course image still generating';
$string['designer_image_finalize_notice_wait'] = 'Wait';
$string['designer_image_generate'] = 'Edit';
$string['designer_image_generate_prompt_required'] = 'Describe the changes to make to the image before continuing.';
$string['designer_image_generate_unavailable'] = 'Image generator is not connected yet.';
$string['designer_image_generating_status'] = 'Generating image...';
$string['designer_image_regenerate'] = 'Edit image';
$string['designer_image_regenerate_dialog_label'] = 'Describe the changes to make to the image';
$string['designer_image_regenerate_dialog_placeholder'] =
    'e.g. Remove the laptop from the desk, zoom in slightly, and keep the same lighting.';
$string['designer_image_regenerate_dialog_title'] = 'Edit image';
$string['designer_image_retry'] = 'Retry';
$string['designer_image_retry_rejected'] = 'Edit the course title and/or description, then try again.';
$string['designer_instructions_too_short'] = 'Instructions must be at least {$a->min} characters.';
$string['designer_invalid_data'] = 'Invalid structure data';
$string['designer_loading'] = 'Loading course structure...';
$string['designer_module_instructions_label'] = 'Instructions';
$string['designer_module_summary_label'] = 'Summary';
$string['designer_new_module_instructions'] = 'Add instructions for the AI. Describe what this module should contain. Include the topics to cover, preferred depth and tone, any examples or templates to include, and any specific formatting or structural requirements.';
$string['designer_new_module_summary'] = 'Provide a 1–2 sentence description of what this module covers.';
$string['designer_new_module_title'] = 'New page';
$string['designer_new_module_type'] = 'Page';
$string['designer_new_section_summary'] = 'Describe what this section is about';
$string['designer_new_section_title'] = 'New section';
$string['designer_placeholder_course_summary'] = 'Course summary (optional)';
$string['designer_placeholder_course_title'] = 'Course title';
$string['designer_placeholder_module_instructions'] = 'Add instructions for the AI describing what this activity should contain';
$string['designer_placeholder_module_summary'] = 'Activity summary (optional)';
$string['designer_placeholder_module_title'] = 'Activity title';
$string['designer_placeholder_section_summary'] = 'Section summary (optional)';
$string['designer_placeholder_section_title'] = 'Section title';
$string['designer_redo'] = 'Redo';
$string['designer_regenerate'] = 'Regenerate';
$string['designer_save'] = 'Save';
$string['designer_saved'] = 'Saved!';
$string['designer_saving'] = 'Saving...';
$string['designer_structure_validation_failed_title'] = 'Cannot create course yet';
$string['designer_undo'] = 'Undo';
$string['designer_unknown_error'] = 'Unknown error';
$string['designer_unsaved_changes'] = 'You have unsaved changes. Are you sure you want to leave?';
$string['dixeo_designer:addinstance'] = 'Add a Course Designer block';
$string['dixeo_designer:manage'] = 'Manage Course Designer';
$string['dixeo_designer:myaddinstance'] = 'Add a new Course Designer block to my dashboard';
$string['draganddrop'] = 'Drag and drop your files to upload';
$string['error_title'] = 'Oops!';
$string['eventcoursefinalized'] = 'Dixeo designer course finalized';
$string['eventcoursefinalizeddesc'] = 'The user with id \'{$a->userid}\' finalized designer submission \'{$a->submissionid}\' (jobid=\'{$a->jobid}\') into course \'{$a->courseid}\'.';
$string['eventdraftcancelled'] = 'Dixeo designer draft cancelled';
$string['eventdraftcancelleddesc'] = 'The user with id \'{$a->userid}\' cancelled designer submission \'{$a->submissionid}\' (jobid=\'{$a->jobid}\', deletestructure={$a->deletestructure}).';
$string['eventgenerationstarted'] = 'Dixeo designer generation started';
$string['eventgenerationstarteddesc'] = 'The user with id \'{$a->userid}\' started generation for designer submission \'{$a->submissionid}\' (jobid=\'{$a->jobid}\', draftcourseid={$a->courseid}).';
$string['eventsubmissionfiledeleted'] = 'Dixeo designer source file deleted';
$string['eventsubmissionfiledeleteddesc'] = 'The user with id \'{$a->userid}\' deleted file \'{$a->fileid}\' from designer submission \'{$a->submissionid}\' (jobid=\'{$a->jobid}\').';
$string['eventsubmissionfileuploaded'] = 'Dixeo designer source file uploaded';
$string['eventsubmissionfileuploadeddesc'] = 'The user with id \'{$a->userid}\' uploaded {$a->filecount} file(s) to designer submission \'{$a->submissionid}\' (jobid=\'{$a->jobid}\').';
$string['filetoolarge'] = 'File is too large. Please upload a file smaller than 20MB.';
$string['filetypeinvalid'] = 'File type of {$a} is not supported. Supported extensions: .pptx, .docx, .pdf, .txt.';
$string['generate_another'] = 'Generate a new course';
$string['generate_course'] = 'Generate';
$string['generate_course_tooltip'] = 'Generate course now';
$string['generate_structure_btn'] = 'Generate';
$string['generate_structure_tooltip'] = 'Generate course structure';
$string['generating_course'] = 'Please wait while we prepare your course. This process may take a few minutes...';
$string['heading'] = 'What do you want to teach today?';
$string['heading2'] = 'We are building your course!';
$string['invalidinput'] = 'Information required.';
$string['invalidjson'] = 'Invalid JSON';
$string['lastsection'] = 'After last section';
$string['lti_maxenrolled'] = 'Maximum enrolled users';
$string['lti_maxenrolled_desc'] = 'Maximum users who can access via this LTI tool. Use 0 for no limit.';
$string['lti_membersync'] = 'Memberships sync';
$string['lti_membersync_desc'] = 'Sync user memberships from the platform.';
$string['lti_membersyncmode'] = 'Membership sync mode';
$string['lti_membersyncmode_desc'] = 'Choose how memberships are synchronized when membership sync is enabled.';
$string['lti_publication_desc'] = 'When enabled, a Publish as LTI tool enrolment instance is added to new courses. Requires the enrol_lti plugin to be enabled.';
$string['lti_publication_enabled'] = 'Add LTI enrolment';
$string['lti_publication_enabled_desc'] = 'If enabled, an LTI 1.3 enrolment instance will be added to new courses.';
$string['manage'] = 'Manage Course Designer';
$string['myaddinstance'] = 'Add a new Course Designer block to my dashboard';
$string['nopermissions_viewjob'] = 'View another user\'s course design';
$string['pluginname'] = 'Course Designer';
$string['privacy:metadata:email'] = 'The email address of the user using the course designer.';
$string['privacy:metadata:external:files'] = 'Source files uploaded for course generation that may be sent to Dixeo.';
$string['privacy:metadata:externalpurpose'] = 'Designer prompts, user identity fields, course structure context, and uploaded source files are sent to Dixeo services to generate and refine courses.';
$string['privacy:metadata:files'] = 'Uploaded source files and generated course images stored by the designer.';
$string['privacy:metadata:firstname'] = 'The first name of the user using the course designer.';
$string['privacy:metadata:lastname'] = 'The last name of the user using the course designer.';
$string['privacy:metadata:structure'] = 'Persisted course structure JSON and related image generation metadata.';
$string['privacy:metadata:structure:description'] = 'A short description stored with the course structure.';
$string['privacy:metadata:structure:imageerror'] = 'Error details from course image generation or editing.';
$string['privacy:metadata:structure:imagejobid'] = 'The remote job id for course image generation or editing.';
$string['privacy:metadata:structure:imagestatus'] = 'The status of course image generation or editing.';
$string['privacy:metadata:structure:jobid'] = 'The local designer job identifier for the structure.';
$string['privacy:metadata:structure:structure'] = 'The course structure JSON edited in the designer.';
$string['privacy:metadata:submission'] = 'Designer submission records (prompt, template, job status, linked course).';
$string['privacy:metadata:submission:courseid'] = 'The Moodle course created from the designer submission, when available.';
$string['privacy:metadata:submission:jobid'] = 'The local designer job identifier.';
$string['privacy:metadata:submission:prompt'] = 'The course description or prompt entered by the user.';
$string['privacy:metadata:submission:remotejobid'] = 'The remote Dixeo job identifier for async operations.';
$string['privacy:metadata:submission:status'] = 'The lifecycle status of the designer submission.';
$string['privacy:metadata:submission:templateid'] = 'The selected pedagogical template identifier.';
$string['privacy:metadata:timecreated'] = 'The time the record was created.';
$string['privacy:metadata:timemodified'] = 'The time the record was last modified.';
$string['privacy:metadata:userid'] = 'The ID of the user who owns the designer data.';
$string['privacy:path:generatedimages'] = 'Generated course images';
$string['privacy:path:structures'] = 'Course structures';
$string['privacy:path:submissions'] = 'Submissions';
$string['prompt_placeholder'] = 'Enter the course you want to generate: topic, number of sections, and quiz if necessary.';
$string['regenerate_structure_tooltip'] = 'Regenerate the course structure';
$string['removefile'] = 'Remove file';
$string['resources'] = 'Resources';
$string['self_enrol_configure'] = 'Configure self enrolment';
$string['self_enrol_configure_desc'] = 'When enabled, the self enrolment method is turned on for new courses. If no self enrol instance exists yet, one is created.';
$string['self_enrol_generate_key'] = 'Generate an enrolment key';
$string['self_enrol_generate_key_desc'] = 'When enabled, a unique enrolment key is set on the self enrolment instance. When disabled, no key is used (open enrolment) unless the site-wide enrol_self setting requires a key, in which case a key is still generated.';
$string['self_enrol_heading_desc'] = 'Options for the self enrolment method when a course is created. Requires the enrol_self plugin to be enabled.';
$string['settings_categoryname'] = 'Category for generated courses';
$string['settings_categoryname_desc'] = 'Where new generated courses are created.';
$string['settings_certificate_generation'] = 'Certificates';
$string['settings_certificate_generation_desc'] = 'Add a completion certificate to new courses.';
$string['settings_certificate_location'] = 'Certificate location';
$string['settings_certificate_location_desc'] = 'Where the certificate appears in the course.';
$string['settings_certificate_template'] = 'Certificate template';
$string['settings_certificate_template_desc'] = 'Template used for the certificate.';
$string['settings_coursetemplate'] = 'Teaching template';
$string['settings_coursetemplate_desc'] = 'Course structure the designer starts from.';
$string['settings_lti_maxenrolled'] = 'Maximum LTI users';
$string['settings_lti_maxenrolled_desc'] = '0 means no limit.';
$string['settings_lti_membersync'] = 'Sync memberships';
$string['settings_lti_membersync_desc'] = 'Keep enrolments in step with the LTI platform.';
$string['settings_lti_membersyncmode'] = 'Sync mode';
$string['settings_lti_membersyncmode_desc'] = 'How memberships are synced.';
$string['settings_lti_publication_enabled'] = 'LTI publication';
$string['settings_lti_publication_enabled_desc'] = 'Add an LTI 1.3 enrolment to new courses.';
$string['settings_self_enrol_configure'] = 'Self enrolment';
$string['settings_self_enrol_configure_desc'] = 'Turn on self enrolment in new courses.';
$string['settings_self_enrol_generate_key'] = 'Enrolment key';
$string['settings_self_enrol_generate_key_desc'] = 'Set a unique key. Off means open enrolment, unless the site requires a key.';
$string['settings_subcategory_certificate'] = 'Certificate Generation';
$string['settings_subcategory_courses'] = 'Generated courses';
$string['settings_subcategory_lti'] = 'LTI publication';
$string['settings_subcategory_selfenrol'] = 'Self enrolment';
$string['step_finalizing_details'] = 'Finalizing details';
$string['step_generating_content'] = 'Generating content';
$string['step_generating_content_count'] = 'Generating content ({$a->current}/{$a->total})';
$string['step_generating_structure'] = 'Generating structure';
$string['step_preparing_files'] = 'Preparing files';
$string['step_processing_prompt'] = 'Processing prompt';
$string['step_uploading_files'] = 'Processing files';
$string['step_uploading_files_count'] = 'Processing files ({$a->current}/{$a->total})';
$string['structurenotfound'] = 'Course structure not found. Generate a structure first or try again later.';
$string['summarysection'] = 'In course summary';
$string['task_cleanup_draft_courses'] = 'Delete draft courses older than 1 hour';
$string['task_erase_remote_data'] = 'Erase Course Designer data held by Dixeo';
$string['toggle_tooltip_hide'] = 'Hide generation block';
$string['toggle_tooltip_show'] = 'Display generation block';
$string['totalsize'] = '<b>Total size:</b> {$a}';
$string['totaltoolarge'] = 'Total file size exceeds the 50MB limit. Upload smaller files or remove one to continue.';
$string['uploaderror'] = 'Error uploading file.';
$string['uploading_files'] = 'Uploading…';
$string['view_course'] = 'View your course';
