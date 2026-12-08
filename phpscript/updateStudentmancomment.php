<?php
include('../database/config.php');
require_once('../helper/defaultcomment_helper.php');
require_once('../helper/resultpage_helper.php');
require_once('../helper/manual_comment_helper.php');

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

$subtype = normalize_result_page_reltype($_POST['resultType'] ?? 'termly');
$term = get_result_page_effective_term($_POST['term'] ?? '', $subtype);
$type = trim((string) ($_POST['RemarkType'] ?? ''));
$studentId = (int) ($_POST['studentid'] ?? 0);
$session = (int) ($_POST['session'] ?? 0);
$staffId = (int) ($_POST['staffid'] ?? 0);
$comment = $_POST['extcomment'] ?? null;

if ($studentId <= 0 || $session <= 0 || $subtype === ''
    || !in_array($term, ['1st', '2nd', '3rd'], true)
    || !in_array($type, ['teacher', 'SchoolHead'], true)
    || ($type === 'teacher' && $staffId <= 0)
    || !is_string($comment) || preg_match('/\A.{0,10000}\z/us', $comment) !== 1) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Check the comment and selected filters. Comments may contain up to 10,000 characters.']);
    return;
}

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    mysqli_set_charset($link, 'utf8mb4');
    // Treat a lossy write on an older schema as a failure even on servers with permissive SQL modes.
    mysqli_query($link, "SET SESSION sql_mode = CONCAT_WS(',', NULLIF(@@SESSION.sql_mode, ''), 'STRICT_ALL_TABLES')");
    if ($type === 'SchoolHead') {
        $staffId = resolve_school_head_staff_id($link, $staffId);
    }

    save_manual_comment($link, $studentId, $session, $term, $type, $subtype, $staffId, $comment);
    echo json_encode(['ok' => true]);
} catch (Throwable $error) {
    error_log('Manual comment save failed (' . get_class($error) . ', code ' . $error->getCode() . ').');
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'The comment could not be saved.']);
}
