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

$string['attachfile'] = 'Quelldokumente anhängen, die zur Kursgenerierung verwendet werden. Quelldateien sind insgesamt auf 50 MB und pro Datei auf 20 MB begrenzt.';
$string['blocktitle'] = 'Kursdesigner';
$string['cachedef_finalize_progress'] = 'Fortschritt der Kursfinalisierung für Designer-Aufträge';
$string['cachedef_prepare_progress'] = 'Fortschritt der Kursvorbereitung für Designer-Aufträge';
$string['categorymissing'] = 'Die Kurskategorie „{$a}“ existiert nicht und Sie dürfen sie nicht anlegen. Bitten Sie eine Administratorin oder einen Administrator, sie anzulegen.';
$string['categoryname'] = 'Kategorie für erstellte Kurse';
$string['categoryname_desc'] = 'Geben Sie den Namen der übergeordneten Kurskategorie ein, in der vom Kursdesigner erstellte Kurse abgelegt werden. Die Kategorie wird angelegt, falls sie noch nicht existiert.';
$string['certificate_generation'] = 'Zertifikatsgenerierung aktivieren';
$string['certificate_generation_description'] = 'Aktivieren oder deaktivieren Sie die Generierung von Kursabschlusszertifikaten.';
$string['certificate_location'] = 'Zertifikatsspeicherort';
$string['certificate_location_description'] = 'Wählen Sie, wo das Zertifikat angezeigt wird.';
$string['certificate_name'] = 'Teilnahmezertifikat';
$string['certificate_section'] = 'Teilnahmezertifikat';
$string['certificate_section_intro'] = 'Rufen Sie Ihr Teilnahmezertifikat nach Abschluss des Kurses ab.';
$string['certificate_settings_help'] = '';
$string['certificate_template'] = 'Zertifikatsvorlage';
$string['certificate_template_description'] = 'Wählen Sie die Vorlage für die Kurszertifikatsgenerierung.';
$string['certificate_unavailable'] = 'Die Zertifikatsgenerierung ist nicht verfügbar. Bitte installieren Sie die Plugins Course Certificate (mod_coursecertificate) und Tool Certificate (tool_certificate).';
$string['consent_designer_link'] = 'Sie müssen zuerst die {$a} lesen und akzeptieren, um einen Kurs zu gestalten';
$string['consent_designer_link_terms'] = 'Dixeo-Nutzungsbedingungen';
$string['course_generated'] = 'Ihr Kurs «<b> {$a} </b>» wurde erfolgreich erstellt!';
$string['coursetemplate'] = 'Standardvorlage für die pädagogische Struktur';
$string['coursetemplate_desc'] = 'Wählen Sie die Standardvorlage für die pädagogische Struktur, die vom Kursdesigner verwendet wird.';
$string['coursetemplate_none'] = 'Keine';
$string['create_course'] = 'Kurs erstellen';
$string['default_categoryname'] = 'Dixeo-Kurse';
$string['designacourse'] = 'Einen Kurs gestalten';
$string['designer_add_activity'] = 'Neue Aktivität hinzufügen';
$string['designer_add_section'] = 'Neuen Abschnitt hinzufügen';
$string['designer_cancel'] = 'Abbrechen';
$string['designer_cancelling'] = 'Wird abgebrochen…';
$string['designer_change_activity_type'] = 'Aktivitätstyp ändern';
$string['designer_collapse_all'] = 'Alle zuklappen';
$string['designer_confirm_delete'] = 'Löschen bestätigen';
$string['designer_copy_suffix'] = ' (Kopie)';
$string['designer_default_file_prompt'] = 'Eine Kursstruktur auf Basis der hochgeladenen Dateien generieren.';
$string['designer_default_module_prompt'] = 'Den vollständigen Lerninhalt für dieses Modul generieren.';
$string['designer_delete'] = 'Löschen';
$string['designer_delete_module_confirm'] = 'Möchten Sie dieses Modul wirklich löschen?';
$string['designer_delete_section_confirm'] = 'Möchten Sie diesen Abschnitt und alle zugehörigen Module wirklich löschen?';
$string['designer_draft_course_name'] = '[Entwurf] Neuer Kurs';
$string['designer_duplicate'] = 'Duplizieren';
$string['designer_edit'] = 'Bearbeiten';
$string['designer_error_cancel_failed'] = 'Abbrechen fehlgeschlagen';
$string['designer_error_connection'] = 'Die Verbindung zum Server wurde unterbrochen. Prüfen Sie Ihr Netzwerk und versuchen Sie es erneut.';
$string['designer_error_connection_finalize'] = 'Die Verbindung wurde während der Kurserstellung unterbrochen. Der Kurs wurde möglicherweise trotzdem erstellt: Prüfen Sie Ihre Kurse, bevor Sie es erneut versuchen.';
$string['designer_error_delete_failed'] = 'Löschen fehlgeschlagen';
$string['designer_error_description_too_long'] = 'Die Kursbeschreibung ist zu lang. Verwenden Sie höchstens {$a} Zeichen.';
$string['designer_error_finalize_failed'] = 'Finalisierung fehlgeschlagen';
$string['designer_error_generation_failed_inline'] = 'Generierung fehlgeschlagen';
$string['designer_error_image_instructions_too_long'] = 'Die Bildanweisungen sind zu lang. Verwenden Sie höchstens {$a} Zeichen.';
$string['designer_error_job_in_progress'] = 'Dieser Kurs wird bereits erstellt. Warten Sie, bis der Vorgang abgeschlossen ist.';
$string['designer_error_save_structure_failed'] = 'Struktur konnte nicht gespeichert werden';
$string['designer_error_status_check_failed'] = 'Statusabfrage fehlgeschlagen';
$string['designer_error_structure_start_failed'] = 'Strukturgenerierung konnte nicht gestartet werden';
$string['designer_error_structure_too_large'] = 'Die Kursstruktur ist zu groß zum Speichern.';
$string['designer_error_unexpected'] = 'Etwas ist schiefgelaufen. Bitte versuchen Sie es erneut oder kontaktieren Sie Ihren Administrator.';
$string['designer_error_upload_failed'] = 'Hochladen fehlgeschlagen';
$string['designer_expand_all'] = 'Alle aufklappen';
$string['designer_filesyncfailed'] = 'Die hochgeladenen Dateien konnten vor der Modulgenerierung nicht synchronisiert werden: {$a}';
$string['designer_filesynctimeout'] = 'Die hochgeladenen Dateien wurden nicht rechtzeitig für die Modulgenerierung synchronisiert.';
$string['designer_image_close_dialog'] = 'Bilddialog schließen';
$string['designer_image_finalize_notice_background'] = 'Kurs anlegen';
$string['designer_image_finalize_notice_body'] = 'Das Kursbild ist noch nicht fertig. Wenn Sie den Kurs jetzt anlegen, läuft die Bildgenerierung im Hintergrund weiter und das Bild wird dem Kurs hinzugefügt, sobald es bereit ist.';
$string['designer_image_finalize_notice_title'] = 'Kursbild wird noch generiert';
$string['designer_image_finalize_notice_wait'] = 'Warten';
$string['designer_image_generate'] = 'Bearbeiten';
$string['designer_image_generate_prompt_required'] = 'Beschreiben Sie die am Bild vorzunehmenden Änderungen, bevor Sie fortfahren.';
$string['designer_image_generate_unavailable'] = 'Der Bildgenerator ist noch nicht verbunden.';
$string['designer_image_generating_status'] = 'Bild wird generiert...';
$string['designer_image_regenerate'] = 'Bild bearbeiten';
$string['designer_image_regenerate_dialog_label'] = 'Beschreiben Sie die am Bild vorzunehmenden Änderungen';
$string['designer_image_regenerate_dialog_placeholder'] =
    'z. B. Laptop vom Schreibtisch entfernen, leicht heranzoomen und gleiche Beleuchtung beibehalten.';
$string['designer_image_regenerate_dialog_title'] = 'Bild bearbeiten';
$string['designer_image_retry'] = 'Erneut versuchen';
$string['designer_image_retry_rejected'] = 'Bearbeiten Sie den Kurstitel und/oder die Beschreibung und versuchen Sie es erneut.';
$string['designer_instructions_too_short'] = 'Instructions must be at least {$a->min} characters.';
$string['designer_invalid_data'] = 'Ungültige Strukturdaten';
$string['designer_loading'] = 'Kursstruktur wird geladen...';
$string['designer_module_instructions_label'] = 'Anweisungen';
$string['designer_module_summary_label'] = 'Zusammenfassung';
$string['designer_new_module_instructions'] = 'Fügen Sie Anweisungen für Lernende hinzu (optional)';
$string['designer_new_module_summary'] = 'Beschreiben Sie, worum es in dieser Aktivität geht';
$string['designer_new_module_title'] = 'Neue Seite';
$string['designer_new_module_type'] = 'Seite';
$string['designer_new_section_summary'] = 'Beschreiben Sie, worum es in diesem Abschnitt geht';
$string['designer_new_section_title'] = 'Neuer Abschnitt';
$string['designer_placeholder_course_summary'] = 'Kurszusammenfassung (optional)';
$string['designer_placeholder_course_title'] = 'Kurstitel';
$string['designer_placeholder_module_instructions'] = 'Fügen Sie Anweisungen für die KI hinzu, die beschreiben, was diese Aktivität enthalten soll';
$string['designer_placeholder_module_summary'] = 'Aktivitätszusammenfassung (optional)';
$string['designer_placeholder_module_title'] = 'Aktivitätstitel';
$string['designer_placeholder_section_summary'] = 'Abschnittszusammenfassung (optional)';
$string['designer_placeholder_section_title'] = 'Abschnittstitel';
$string['designer_redo'] = 'Wiederholen';
$string['designer_regenerate'] = 'Neu generieren';
$string['designer_save'] = 'Speichern';
$string['designer_saved'] = 'Gespeichert!';
$string['designer_saving'] = 'Wird gespeichert...';
$string['designer_structure_validation_failed_title'] = 'Kurs kann noch nicht erstellt werden';
$string['designer_undo'] = 'Rückgängig';
$string['designer_unknown_error'] = 'Unbekannter Fehler';
$string['designer_unsaved_changes'] = 'Sie haben ungespeicherte Änderungen. Möchten Sie wirklich fortfahren?';
$string['dixeo_designer:addinstance'] = 'Einen Kursdesigner-Block hinzufügen';
$string['dixeo_designer:manage'] = 'Kursdesigner verwalten';
$string['dixeo_designer:myaddinstance'] = 'Einen neuen Kursdesigner-Block zu meiner Übersicht hinzufügen';
$string['draganddrop'] = 'Dateien zum Hochladen hierher ziehen';
$string['error_title'] = 'Hoppla!';
$string['eventcoursefinalized'] = 'Dixeo-Designer-Kurs finalisiert';
$string['eventcoursefinalizeddesc'] = 'Der Benutzer mit der ID \'{$a->userid}\' hat die Designer-Einreichung \'{$a->submissionid}\' (jobid=\'{$a->jobid}\') in den Kurs \'{$a->courseid}\' finalisiert.';
$string['eventdraftcancelled'] = 'Dixeo-Designer-Entwurf abgebrochen';
$string['eventdraftcancelleddesc'] = 'Der Benutzer mit der ID \'{$a->userid}\' hat die Designer-Einreichung \'{$a->submissionid}\' (jobid=\'{$a->jobid}\', deletestructure={$a->deletestructure}) abgebrochen.';
$string['eventgenerationstarted'] = 'Dixeo-Designer-Generierung gestartet';
$string['eventgenerationstarteddesc'] = 'Der Benutzer mit der ID \'{$a->userid}\' hat die Generierung für die Designer-Einreichung \'{$a->submissionid}\' (jobid=\'{$a->jobid}\', draftcourseid={$a->courseid}) gestartet.';
$string['eventsubmissionfiledeleted'] = 'Dixeo-Designer-Quelldatei gelöscht';
$string['eventsubmissionfiledeleteddesc'] = 'Der Benutzer mit der ID \'{$a->userid}\' hat die Datei \'{$a->fileid}\' aus der Designer-Einreichung \'{$a->submissionid}\' (jobid=\'{$a->jobid}\') gelöscht.';
$string['eventsubmissionfileuploaded'] = 'Dixeo-Designer-Quelldatei hochgeladen';
$string['eventsubmissionfileuploadeddesc'] = 'Der Benutzer mit der ID \'{$a->userid}\' hat {$a->filecount} Datei(en) zur Designer-Einreichung \'{$a->submissionid}\' (jobid=\'{$a->jobid}\') hochgeladen.';
$string['filetoolarge'] = 'Datei ist zu groß. Bitte laden Sie eine Datei unter 20 MB hoch.';
$string['filetypeinvalid'] = 'Der Dateityp {$a} wird nicht unterstützt. Unterstützte Formate: .pptx, .docx, .pdf, .txt.';
$string['generate_another'] = 'Neuen Kurs generieren';
$string['generate_course'] = 'Generieren';
$string['generate_course_tooltip'] = 'Kurs jetzt generieren';
$string['generate_structure_btn'] = 'Generieren';
$string['generate_structure_tooltip'] = 'Kursstruktur generieren';
$string['generating_course'] = 'Bitte warten Sie, wir bereiten Ihren Kurs vor. Dies kann einige Minuten dauern...';
$string['heading'] = 'Was möchten Sie heute unterrichten?';
$string['heading2'] = 'Wir erstellen Ihren Kurs!';
$string['invalidinput'] = 'Angaben erforderlich.';
$string['invalidjson'] = 'Ungültiges JSON';
$string['lastsection'] = 'Nach dem letzten Abschnitt';
$string['lti_maxenrolled'] = 'Maximal eingeschriebene Nutzer';
$string['lti_maxenrolled_desc'] = 'Maximal über dieses LTI-Tool zugreifende Nutzer. 0 = unbegrenzt.';
$string['lti_membersync'] = 'Mitgliedschaften synchronisieren';
$string['lti_membersync_desc'] = 'Nutzer-Mitgliedschaften von der Plattform synchronisieren.';
$string['lti_membersyncmode'] = 'Modus für Mitgliedschaftssynchronisierung';
$string['lti_membersyncmode_desc'] = 'Wählen Sie, wie Mitgliedschaften synchronisiert werden, wenn die Synchronisierung aktiviert ist.';
$string['lti_publication_desc'] = 'Wenn aktiviert, wird neuen Kursen eine Einschreibemethode „Als LTI-Tool veröffentlichen“ hinzugefügt. Erfordert das aktivierte Plugin enrol_lti.';
$string['lti_publication_enabled'] = 'LTI-Einschreibung hinzufügen';
$string['lti_publication_enabled_desc'] = 'Wenn aktiviert, wird neuen Kursen eine LTI-1.3-Einschreibungsinstanz hinzugefügt.';
$string['manage'] = 'Kursdesigner verwalten';
$string['myaddinstance'] = 'Einen neuen Kursdesigner-Block zu meiner Übersicht hinzufügen';
$string['nopermissions_viewjob'] = 'Den Kursentwurf eines anderen Benutzers anzeigen';
$string['pluginname'] = 'Kursdesigner';
$string['privacy:metadata:email'] = 'E-Mail-Adresse der Nutzerin/des Nutzers, die/der den Kursdesigner verwendet.';
$string['privacy:metadata:external:files'] = 'Für die Kursgenerierung hochgeladene Quelldateien, die an Dixeo gesendet werden können.';
$string['privacy:metadata:externalpurpose'] = 'Designer-Prompts, Nutzeridentitätsfelder, Kursstrukturkontext und hochgeladene Quelldateien werden an Dixeo-Dienste gesendet, um Kurse zu erzeugen und zu verfeinern.';
$string['privacy:metadata:files'] = 'Vom Designer gespeicherte hochgeladene Quelldateien und generierte Kursbilder.';
$string['privacy:metadata:firstname'] = 'Vorname der Nutzerin/des Nutzers, die/der den Kursdesigner verwendet.';
$string['privacy:metadata:lastname'] = 'Nachname der Nutzerin/des Nutzers, die/der den Kursdesigner verwendet.';
$string['privacy:metadata:structure'] = 'Persistiertes Kursstruktur-JSON und zugehörige Metadaten zur Bildgenerierung.';
$string['privacy:metadata:structure:description'] = 'Eine kurze Beschreibung, die mit der Kursstruktur gespeichert wird.';
$string['privacy:metadata:structure:imageerror'] = 'Fehlerdetails der Kursbildgenerierung oder -bearbeitung.';
$string['privacy:metadata:structure:imagejobid'] = 'Die Remote-Jobkennung für die Kursbildgenerierung oder -bearbeitung.';
$string['privacy:metadata:structure:imagestatus'] = 'Der Status der Kursbildgenerierung oder -bearbeitung.';
$string['privacy:metadata:structure:jobid'] = 'Die lokale Designer-Jobkennung für die Struktur.';
$string['privacy:metadata:structure:structure'] = 'Das im Designer bearbeitete Kursstruktur-JSON.';
$string['privacy:metadata:submission'] = 'Designer-Einreichungsdatensätze (Prompt, Vorlage, Jobstatus, verknüpfter Kurs).';
$string['privacy:metadata:submission:courseid'] = 'Der aus der Designer-Einreichung erstellte Moodle-Kurs, sofern vorhanden.';
$string['privacy:metadata:submission:jobid'] = 'Die lokale Designer-Jobkennung.';
$string['privacy:metadata:submission:prompt'] = 'Die von der Nutzerin/dem Nutzer eingegebene Kursbeschreibung oder der Prompt.';
$string['privacy:metadata:submission:remotejobid'] = 'Die Remote-Dixeo-Jobkennung für asynchrone Vorgänge.';
$string['privacy:metadata:submission:status'] = 'Der Lebenszyklusstatus der Designer-Einreichung.';
$string['privacy:metadata:submission:templateid'] = 'Die Kennung der ausgewählten pedagogischen Vorlage.';
$string['privacy:metadata:timecreated'] = 'Der Zeitpunkt, zu dem der Datensatz erstellt wurde.';
$string['privacy:metadata:timemodified'] = 'Der Zeitpunkt der letzten Änderung des Datensatzes.';
$string['privacy:metadata:userid'] = 'Die ID der Nutzerin/des Nutzers, der/die die Designerdaten besitzt.';
$string['privacy:path:generatedimages'] = 'Generierte Kursbilder';
$string['privacy:path:structures'] = 'Kursstrukturen';
$string['privacy:path:submissions'] = 'Einreichungen';
$string['prompt_placeholder'] = 'Geben Sie den gewünschten Kurs ein: Thema, Anzahl der Abschnitte und ggf. Quiz.';
$string['regenerate_structure_tooltip'] = 'Kursstruktur neu generieren';
$string['removefile'] = 'Datei entfernen';
$string['resources'] = 'Ressourcen';
$string['self_enrol_configure'] = 'Selbsteinschreibung konfigurieren';
$string['self_enrol_configure_desc'] = 'Wenn aktiviert, wird die Selbsteinschreibung für neue Kurse eingeschaltet. Fehlt eine Instanz, wird eine angelegt.';
$string['self_enrol_generate_key'] = 'Einschreibeschlüssel erzeugen';
$string['self_enrol_generate_key_desc'] = 'Wenn aktiviert, wird ein eindeutiger Einschreibeschlüssel gesetzt. Wenn deaktiviert, wird kein Schlüssel verwendet (offene Einschreibung), es sei denn, die site-weite Einstellung von enrol_self verlangt einen Schlüssel – dann wird trotzdem ein Schlüssel erzeugt.';
$string['self_enrol_heading_desc'] = 'Optionen für die Selbsteinschreibung, wenn ein Kurs angelegt wird. Erfordert das aktivierte Plugin enrol_self.';
$string['settings_categoryname'] = 'Kategorie für generierte Kurse';
$string['settings_categoryname_desc'] = 'Wo neue generierte Kurse angelegt werden.';
$string['settings_certificate_generation'] = 'Zertifikate';
$string['settings_certificate_generation_desc'] = 'Neuen Kursen ein Abschlusszertifikat hinzufügen.';
$string['settings_certificate_location'] = 'Ort des Zertifikats';
$string['settings_certificate_location_desc'] = 'Wo das Zertifikat im Kurs erscheint.';
$string['settings_certificate_template'] = 'Zertifikatsvorlage';
$string['settings_certificate_template_desc'] = 'Vorlage für das Zertifikat.';
$string['settings_coursetemplate'] = 'Lehrvorlage';
$string['settings_coursetemplate_desc'] = 'Kursstruktur, von der der Designer ausgeht.';
$string['settings_lti_maxenrolled'] = 'Maximale LTI-Nutzer';
$string['settings_lti_maxenrolled_desc'] = '0 bedeutet keine Begrenzung.';
$string['settings_lti_membersync'] = 'Mitgliedschaften synchronisieren';
$string['settings_lti_membersync_desc'] = 'Einschreibungen mit der LTI-Plattform abgleichen.';
$string['settings_lti_membersyncmode'] = 'Synchronisierungsmodus';
$string['settings_lti_membersyncmode_desc'] = 'Wie Mitgliedschaften synchronisiert werden.';
$string['settings_lti_publication_enabled'] = 'LTI-Veröffentlichung';
$string['settings_lti_publication_enabled_desc'] = 'Neuen Kursen eine LTI-1.3-Einschreibung hinzufügen.';
$string['settings_self_enrol_configure'] = 'Selbsteinschreibung';
$string['settings_self_enrol_configure_desc'] = 'Selbsteinschreibung in neuen Kursen aktivieren.';
$string['settings_self_enrol_generate_key'] = 'Einschreibeschlüssel';
$string['settings_self_enrol_generate_key_desc'] = 'Einen eindeutigen Schlüssel setzen. Aus bedeutet offene Einschreibung, außer die Website verlangt einen Schlüssel.';
$string['settings_subcategory_certificate'] = 'Zertifikatsgenerierung';
$string['settings_subcategory_courses'] = 'Generierte Kurse';
$string['settings_subcategory_lti'] = 'LTI-Veröffentlichung';
$string['settings_subcategory_selfenrol'] = 'Selbsteinschreibung';
$string['step_finalizing_details'] = 'Details werden fertiggestellt';
$string['step_generating_content'] = 'Inhalt wird generiert';
$string['step_generating_content_count'] = 'Inhalt wird generiert ({$a->current}/{$a->total})';
$string['step_generating_structure'] = 'Struktur wird generiert';
$string['step_preparing_files'] = 'Dateien werden vorbereitet';
$string['step_processing_prompt'] = 'Aufgabenstellung wird verarbeitet';
$string['step_uploading_files'] = 'Dateien werden verarbeitet';
$string['step_uploading_files_count'] = 'Dateien werden verarbeitet ({$a->current}/{$a->total})';
$string['structurenotfound'] = 'Kursstruktur nicht gefunden. Erstellen Sie zuerst eine Struktur oder versuchen Sie es später erneut.';
$string['summarysection'] = 'In der Kursübersicht';
$string['task_cleanup_draft_courses'] = 'Kursentwürfe älter als 1 Stunde löschen';
$string['task_erase_remote_data'] = 'Bei Dixeo gespeicherte Kursdesigner-Daten löschen';
$string['toggle_tooltip_hide'] = 'Generierungsblock ausblenden';
$string['toggle_tooltip_show'] = 'Generierungsblock anzeigen';
$string['totalsize'] = '<b>Gesamtgröße:</b> {$a}';
$string['totaltoolarge'] = 'Die Gesamtgröße der Dateien überschreitet das Limit von 50 MB. Laden Sie kleinere Dateien hoch oder entfernen Sie eine Datei.';
$string['uploaderror'] = 'Fehler beim Hochladen der Datei.';
$string['uploading_files'] = 'Wird hochgeladen…';
$string['view_course'] = 'Kurs anzeigen';
