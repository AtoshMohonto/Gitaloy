<?php
/** JSON lists for the division > district > upazila boxes. Public: the account request form uses them too. */
require_once __DIR__ . '/../../includes/helpers.php';

header('Content-Type: application/json; charset=UTF-8');

$rows = match ($_GET['list'] ?? '') {
    'districts' => getDistricts((int) ($_GET['id'] ?? 0)),
    'upazilas' => getUpazilas((int) ($_GET['id'] ?? 0)),
    default => [],
};
echo json_encode(array_map(fn($row) => ['id' => (int) $row['id'], 'name' => $row['name']], $rows), JSON_UNESCAPED_UNICODE);
