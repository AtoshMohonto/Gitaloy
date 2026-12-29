<?php
/** Shows a student's document only to people who may see that student. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

requirePermission('students.view');
requireAuth();

$stmt = getDbConnection()->prepare('SELECT student_id, file_path FROM student_documents WHERE id = ?');
$stmt->execute([(int) ($_GET['id'] ?? 0)]);
$doc = $stmt->fetch();
$file = $doc ? dirname(__DIR__, 2) . '/uploads/documents/' . basename($doc['file_path']) : '';

if (!$doc || !studentInScope((int) $doc['student_id']) || !is_file($file)) {
    http_response_code(404);
    exit(t('File not found.'));
}

$types = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
header('Content-Type: ' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, no-store');
readfile($file);
