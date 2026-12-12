<?php
include('../database/config.php');
require_once __DIR__ . '/../helper/promotion_helper.php';

$sectionId = (int) ($_POST['actualclasssection'] ?? 0);
$classId = (int) ($_POST['classid'] ?? 0);
$sessionId = (int) ($_POST['session'] ?? 0);
$staffId = (int) ($_POST['staffid'] ?? 0);

$classSection = mysqli_fetch_assoc(mysqli_query($link, "SELECT id FROM class_sections
    WHERE section_id = $sectionId AND class_id = $classId LIMIT 1"));
$role = mysqli_fetch_assoc(mysqli_query($link, "SELECT roles.name FROM staff_roles
    INNER JOIN roles ON staff_roles.role_id = roles.id WHERE staff_roles.staff_id = $staffId
    ORDER BY staff_roles.id LIMIT 1"));

if (!$classSection || !$role) {
    echo '<option value="0">No Records Found</option>';
    return;
}

$assigned = result_assigned_subject_condition($classId, $sectionId, $sessionId, 'subjects.id');
if ($role['name'] === 'Teacher') {
    // A replacement group uses new mapping IDs. Keep timetable access for the same subject in this class and session.
    $assigned .= " AND EXISTS (
        SELECT 1 FROM subjecttables timetable
        INNER JOIN subject_group_subjects scheduled_subject ON scheduled_subject.id = timetable.subject_group_subject_id
        WHERE timetable.staff_id = $staffId AND timetable.class_id = $classId AND timetable.section_id = $sectionId
          AND (timetable.session_id = $sessionId OR timetable.session_id IS NULL)
          AND scheduled_subject.session_id = $sessionId AND scheduled_subject.subject_id = subjects.id
    )";
}

$subjects = mysqli_query($link, "SELECT subjects.id, subjects.name FROM subjects WHERE $assigned ORDER BY subjects.name, subjects.id");
echo '<option value="0">Subject</option>';
if (mysqli_num_rows($subjects) === 0) {
    echo '<option value="0">No Records Found</option>';
}
while ($subject = mysqli_fetch_assoc($subjects)) {
    echo '<option value="' . (int) $subject['id'] . '" data-id="' . (int) $classSection['id'] . '">'
        . htmlspecialchars($subject['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</option>';
}
