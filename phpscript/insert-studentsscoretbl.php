<?php
include('../database/config.php');
require_once __DIR__ . '/../helper/standard_score_helper.php';

$class_id = (int) ($_POST['classid'] ?? 0);
$section_id = (int) ($_POST['classsectionactual'] ?? 0);
$session_id = (int) ($_POST['session'] ?? 0);
$subject_id = (int) ($_POST['subjects'] ?? 0);
$term = $_POST['term'] ?? '';
if (min($class_id, $section_id, $session_id, $subject_id) <= 0 || !in_array($term, array('1st', '2nd', '3rd'), true)) {
    http_response_code(422);
    exit('Choose a session, term, class, arm and subject.');
}

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $assigned = result_assigned_subject_condition($class_id, $section_id, $session_id, (string) $subject_id);
    if ($link->query("SELECT 1 WHERE $assigned")->num_rows === 0) {
        http_response_code(422);
        exit('This subject is no longer assigned to the selected class and arm. Reload the subject list.');
    }

    $track_unentered = Standard_score::hasUnenteredComponents($link);
    $students = $link->prepare(
        'SELECT DISTINCT ss.student_id FROM student_session ss INNER JOIN students s ON s.id = ss.student_id
         WHERE ss.session_id = ? AND ss.class_id = ? AND ss.section_id = ?
         AND NOT EXISTS (
             SELECT 1 FROM score r WHERE r.StudentID = ss.student_id AND r.ClassID = ss.class_id
                 AND r.SectionID = ss.section_id AND r.Session = ? AND r.Term = ? AND r.SubjectID = ?
         )'
    );
    $students->bind_param('iiissi', $session_id, $class_id, $section_id, $session_id, $term, $subject_id);
    $students->execute();
    $rows = $students->get_result();
    while ($student = $rows->fetch_assoc()) {
        Standard_score::ensureRow($link, $student['student_id'], $class_id, $section_id, $subject_id, $session_id, $term, $track_unentered);
    }
    $students->close();

    $cleanup = $link->prepare(
        'DELETE FROM score WHERE Session = ? AND ClassID = ? AND Term = ? AND SectionID = ?
         AND StudentID NOT IN (
             SELECT student_id FROM student_session WHERE session_id = ? AND class_id = ? AND section_id = ?
         )'
    );
    $cleanup->bind_param('sisiiii', $session_id, $class_id, $term, $section_id, $session_id, $class_id, $section_id);
    $cleanup->execute();
    $cleanup->close();
} catch (Throwable $error) {
    error_log('Compute Result could not prepare score rows: ' . $error->getMessage());
    http_response_code(500);
    echo 'Could not prepare the student score list.';
}
