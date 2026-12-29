<?php
/** Downloads the students of the user's own schools, or an empty form for adding many at once. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/student_sheet.php';

requirePermission('students.view');
$format = ($_GET['format'] ?? '') === 'csv' ? 'csv' : 'xlsx';
if (isset($_GET['template'])) {
    sendSpreadsheet('gitaloy-students-template', [t('Students') => studentTemplate()], $format);
}
set_time_limit(120);
$text = fn(string $key): string => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
$filters = array_filter(['keyword' => $text('q'), 'center_id' => (int) $text('center_id'), 'class_id' => (int) $text('class_id'), 'para' => $text('para'),
    'status' => in_array($text('status'), ['Active', 'Inactive'], true) ? $text('status') : '']);
logActivity('Downloaded the student list', 'students');
sendSpreadsheet('gitaloy-students-' . date('Y-m-d'), [t('Students') => studentSheet($filters)], $format);
