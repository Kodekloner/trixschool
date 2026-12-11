<?php
include('../database/config.php');
require_once __DIR__ . '/../helper/resultpage_helper.php';
require_once __DIR__ . '/../helper/promotion_helper.php';

$sectionId = (int) ($_POST['classsectionactual'] ?? 0);
$classId = (int) ($_POST['classid'] ?? 0);
$sessionId = (int) ($_POST['session'] ?? 0);
$term = $_POST['term'] ?? '';

if (min($classId, $sectionId, $sessionId) <= 0 || !in_array($term, ['1st', '2nd', '3rd'], true)) {
    http_response_code(422);
    echo 'Select a session, term, class and section.';
    return;
}

$section = mysqli_fetch_assoc(mysqli_query($link, "SELECT c.class, sec.section, ses.session
    FROM class_sections cs
    INNER JOIN classes c ON c.id = cs.class_id
    INNER JOIN sections sec ON sec.id = cs.section_id
    INNER JOIN sessions ses ON ses.id = $sessionId
    WHERE cs.class_id = $classId AND cs.section_id = $sectionId LIMIT 1"));
if (!$section) {
    echo 'Class Section Not Found';
    return;
}

$subjects = mysqli_fetch_all(mysqli_query($link, result_assigned_subject_list_sql($classId, $sectionId, $sessionId)), MYSQLI_ASSOC);
if (!$subjects) {
    echo '<div class="alert alert-info">No subjects assigned for this class and session.</div>';
    return;
}
$teacher = mysqli_fetch_assoc(mysqli_query($link, "SELECT st.surname, st.name
    FROM staff st INNER JOIN class_teacher ct ON ct.staff_id = st.id
    WHERE ct.class_id = $classId AND ct.section_id = $sectionId AND ct.session_id = $sessionId
    ORDER BY ct.id DESC LIMIT 1"));
$teacherName = $teacher ? $teacher['surname'] . ' ' . $teacher['name'] : 'N/A';

// Read scores once and use the displayed subjects as the basis for totals and grades.
$subjectIds = implode(', ', array_map('intval', array_column($subjects, 'id')));
$score = promotion_score_expression('r');
$rows = mysqli_query($link, "SELECT s.id, s.lastname, s.middlename, s.firstname, s.admission_no,
    r.SubjectID AS subject_id, SUM($score) AS subject_score
    FROM score r
    INNER JOIN students s ON s.id = r.StudentID AND s.is_active = 'yes'
    WHERE r.ClassID = $classId AND r.SectionID = $sectionId AND r.Session = '$sessionId' AND r.Term = '$term'
      AND r.SubjectID IN ($subjectIds)
      AND EXISTS (
          SELECT 1 FROM student_session ss WHERE ss.student_id = s.id
            AND ss.session_id = $sessionId AND ss.class_id = $classId AND ss.section_id = $sectionId
      )
    GROUP BY s.id, s.lastname, s.middlename, s.firstname, s.admission_no, r.SubjectID
    ORDER BY s.id, r.SubjectID");

$students = [];
while ($row = mysqli_fetch_assoc($rows)) {
    $id = $row['id'];
    if (!isset($students[$id])) {
        $students[$id] = ['student' => $row, 'scores' => []];
    }
    // Legacy zero-only rows are placeholders on this report.
    if ((float) $row['subject_score'] !== 0.0) {
        $students[$id]['scores'][$row['subject_id']] = (float) $row['subject_score'];
    }
}

foreach ($students as &$entry) {
    $entry['total'] = array_sum($entry['scores']);
    $entry['average'] = $entry['scores'] ? $entry['total'] / count($entry['scores']) : 0;
}
unset($entry);
usort($students, static function ($left, $right) {
    return $right['average'] <=> $left['average'];
});
$gradeBands = get_result_grading_rows($link, $classId, 'term');
?>
<table class="rotate-table-grid" style="font-size: 13px;">
    <tr>
        <th colspan="2" style="width: 100px;">
            <p style="color: black; margin-top: 20px; margin-left: -5px;"><b>SESSION: <?= htmlspecialchars($section['session']) ?></b></p>
            <p style="color: black; margin-left: -5px;"><b>TERM: <?= htmlspecialchars($term) ?></b></p>
            <p style="color: black; margin-left: -5px;"><b>CLASS: <?= htmlspecialchars($section['class'] . ' ' . $section['section']) ?></b></p>
            <p style="color: black; margin-left: -5px;"><b>FORM TEACHER: <?= htmlspecialchars($teacherName) ?></b></p>
        </th>
        <?php foreach ($subjects as $subject): ?>
            <th><span><b><?= htmlspecialchars($subject['name']) ?></b></span></th>
        <?php endforeach; ?>
        <th><span><b>TOTAL SCORE</b></span></th>
        <th><span><b>AVERAGE SCORE</b></span></th>
        <th><span><b>GRADE</b></span></th>
        <th><span><b>REMARK</b></span></th>
    </tr>
    <tbody>
        <tr>
            <th style="width: 20px;"><b>S/N</b></th>
            <th style="width: 300px;"><b>NAMES OF STUDENTS</b></th>
            <?php for ($i = 0; $i < count($subjects) + 4; $i++): ?>
                <td> </td>
            <?php endfor; ?>
        </tr>
        <?php foreach ($students as $index => $entry):
            $student = $entry['student'];
            $grade = null;
            if ($entry['scores']) {
                foreach ($gradeBands as $band) {
                    if ($entry['average'] >= $band['RangeStart'] && $entry['average'] <= $band['RangeEnd']) {
                        $grade = $band;
                        break;
                    }
                }
            }
            ?>
            <tr>
                <th><b><?= $index + 1 ?></b></th>
                <td><b><?= htmlspecialchars(trim($student['lastname'] . ' ' . $student['middlename'] . ' ' . $student['firstname']) . ' (' . $student['admission_no'] . ')') ?></b></td>
                <?php foreach ($subjects as $subject): ?>
                    <td><b><?= $entry['scores'][$subject['id']] ?? '-' ?></b></td>
                <?php endforeach; ?>
                <td><b><?= $entry['total'] ?></b></td>
                <td><b><?= format_broadsheet_average($entry['average'], $grade) ?></b></td>
                <td><b><?= htmlspecialchars($grade['Grade'] ?? 'NA') ?></b></td>
                <td><b><?= htmlspecialchars($grade['Remark'] ?? 'NA') ?></b></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$students): ?>
            <tr><td colspan="<?= count($subjects) + 6 ?>"><b>No students found.</b></td></tr>
        <?php endif; ?>
    </tbody>
</table>
