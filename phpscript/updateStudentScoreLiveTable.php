<?php
include('../database/config.php');
require_once __DIR__ . '/../helper/standard_score_helper.php';

header('Content-Type: application/json; charset=utf-8');
$id = (int) ($_POST['ID'] ?? 0);
$session = (int) ($_POST['session'] ?? 0);
$term = $_POST['term'] ?? '';
$component = $_POST['component'] ?? '';
$value = $_POST['value'] ?? null;
if ($id <= 0 || $session <= 0 || !in_array($term, array('1st', '2nd', '3rd'), true) || !is_string($value)) {
    http_response_code(422);
    echo json_encode(array('message' => 'Select a valid student and score field.'));
    exit;
}

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $result = Standard_score::saveComponent($link, $id, $session, $term, $component, trim($value));
    http_response_code($result['status']);
    echo json_encode($result);
} catch (Throwable $error) {
    error_log('Compute Result could not save a score: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(array('message' => 'Could not save the score. Please retry.'));
}
