<?php

// A school-head comment belongs to the report. Teacher comments retain their staff scope.
const MANUAL_COMMENT_SCOPE = "WHERE `StudentID` = ? AND `Session` = ? AND `Term` = ?
    AND `RemarkType` = ? AND `ResultSubType` = ? AND (`RemarkType` = 'SchoolHead' OR `StaffID` = ?)";

function find_manual_comment($link, $studentId, $session, $term, $type, $subtype, $staffId)
{
    $stmt = mysqli_prepare($link, 'SELECT `id`, `remark`, `StaffID` FROM `remark` '
        . MANUAL_COMMENT_SCOPE . ' ORDER BY `id` DESC LIMIT 1');
    try {
        mysqli_stmt_bind_param($stmt, 'iisssi', $studentId, $session, $term, $type, $subtype, $staffId);
        mysqli_stmt_execute($stmt);
        return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    } finally {
        mysqli_stmt_close($stmt);
    }
}

function save_manual_comment($link, $studentId, $session, $term, $type, $subtype, $staffId, $comment)
{
    // Serialize the lookup and insert across requests, including on databases with legacy duplicates.
    $scopeHash = hash('sha256', implode(':', [$studentId, $session, $term, $type, $subtype, $type === 'teacher' ? $staffId : 0]));
    $lockName = "SHA2(CONCAT(DATABASE(), ':manual-comment:', '$scopeHash'), 256)";
    $lock = mysqli_fetch_assoc(mysqli_query($link, "SELECT GET_LOCK($lockName, 5) AS acquired"));
    if ((int) ($lock['acquired'] ?? 0) !== 1) {
        throw new RuntimeException('Timed out acquiring the manual comment lock.');
    }

    try {
        $existing = find_manual_comment($link, $studentId, $session, $term, $type, $subtype, $staffId);
        if ($existing === null) {
            $stmt = mysqli_prepare($link, 'INSERT INTO `remark`
                (`StaffID`, `RemarkType`, `remark`, `StudentID`, `Session`, `Term`, `ResultSubType`)
                VALUES (?, ?, ?, ?, ?, ?, ?)');
            mysqli_stmt_bind_param($stmt, 'issiiss', $staffId, $type, $comment, $studentId, $session, $term, $subtype);
        } else {
            $latestId = (int) $existing['id'];
            // Keep older duplicate rows in sync so clearing a comment cannot reveal a stale copy.
            $ownerId = $staffId ?: (int) $existing['StaffID'];
            $stmt = mysqli_prepare($link, 'UPDATE `remark` SET `remark` = ?,
                `StaffID` = CASE WHEN `id` = ? THEN ? ELSE `StaffID` END ' . MANUAL_COMMENT_SCOPE);
            mysqli_stmt_bind_param($stmt, 'siiiisssi', $comment, $latestId, $ownerId,
                $studentId, $session, $term, $type, $subtype, $staffId);
        }

        try {
            mysqli_stmt_execute($stmt);
        } finally {
            mysqli_stmt_close($stmt);
        }
    } finally {
        mysqli_query($link, "SELECT RELEASE_LOCK($lockName)");
    }
}
