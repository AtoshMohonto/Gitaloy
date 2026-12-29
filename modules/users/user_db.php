<?php
require_once __DIR__ . '/../../includes/helpers.php';

/** Roles the signed-in user may give to others. */
function assignableRoles(): array
{
    if (isAdmin()) {
        return array_values(array_filter(getAllRoles(), fn($r) => !in_array((int) $r['id'], [ROLE_ADMIN, ROLE_STUDENT], true)));
    }
    $ids = isOrgHead() ? [ROLE_DIV_MANAGER, ROLE_DIST_MANAGER, ROLE_ACCOUNTANT, ROLE_TEACHER, ROLE_INSPECTOR] : [ROLE_TEACHER];
    return array_values(array_filter(getAllRoles(), fn($r) => in_array((int) $r['id'], $ids, true)));
}

/** SQL condition: accounts the signed-in user may see and change. */
function manageableUsersSql(): string
{
    if (isAdmin()) {
        return ' 1=1 ';
    }
    $teachers = '(u.role_id = ' . ROLE_TEACHER . ' AND ' . centerScopeSql('u.center_id') . ')';
    if (isOrgHead() && currentOrganizationId() > 0) {
        return " ($teachers OR (u.organization_id = " . currentOrganizationId() . ' AND u.role_id NOT IN (' . ROLE_ADMIN . ',' . ROLE_ORG_HEAD . ',' . ROLE_STUDENT . '))) ';
    }
    return " $teachers ";
}

function getManagedUsers(string $search = '', int $roleId = 0, bool $pendingOnly = false, int $limit = 200): array
{
    $sql = 'SELECT u.*, r.name AS role_name, o.name AS organization_name, c.name AS center_name,
                   COALESCE(dv.name, ds.name) AS area_name
            FROM users u
            LEFT JOIN roles r ON r.id = u.role_id
            LEFT JOIN centers c ON c.id = u.center_id
            LEFT JOIN organizations o ON o.id = COALESCE(u.organization_id, c.organization_id)
            LEFT JOIN divisions dv ON dv.id = u.scope_id AND u.scope_type = "division"
            LEFT JOIN districts ds ON ds.id = u.scope_id AND u.scope_type = "district"
            WHERE ' . manageableUsersSql();
    $params = [];
    if ($search !== '') {
        $sql .= ' AND (u.name LIKE ? OR u.username LIKE ? OR u.phone LIKE ? OR u.email LIKE ?)';
        $params = array_fill(0, 4, '%' . $search . '%');
    }
    if ($roleId > 0) {
        $sql .= ' AND u.role_id = ' . $roleId;
    }
    if ($pendingOnly) {
        $sql .= ' AND u.is_active = 0';
    }
    $stmt = getDbConnection()->prepare($sql . ' ORDER BY u.is_active ASC, u.created_at DESC LIMIT ' . $limit);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getManagedUser(int $id): ?array
{
    $stmt = getDbConnection()->prepare('SELECT u.* FROM users u WHERE u.id = ? AND ' . manageableUsersSql());
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/** A sign-in name must not match any other account's username or email. */
function loginTaken(string $login, int $exceptId = 0): bool
{
    $stmt = getDbConnection()->prepare('SELECT 1 FROM users WHERE (username = ? OR email = ?) AND id <> ? LIMIT 1');
    $stmt->execute([$login, $login, $exceptId]);
    return $stmt->fetchColumn() !== false;
}

function createUser(array $data): int
{
    $pdo = getDbConnection();
    $pdo->prepare(
        'INSERT INTO users (name, username, email, phone, role_id, organization_id, scope_type, scope_id, center_id, is_active, request_note, password, must_change_password)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $data['name'], $data['username'] ?: null, $data['email'] ?: null, $data['phone'] ?: null, $data['role_id'],
        $data['organization_id'] ?? null, $data['scope_type'] ?? null, $data['scope_id'] ?? null, $data['center_id'] ?? null,
        $data['is_active'], $data['request_note'] ?? null, password_hash($data['password'], PASSWORD_DEFAULT), $data['must_change_password'] ?? 1,
    ]);
    return (int) $pdo->lastInsertId();
}

function updateUser(int $id, array $data): void
{
    getDbConnection()->prepare(
        'UPDATE users SET name = ?, username = ?, email = ?, phone = ?, role_id = ?, organization_id = ?, scope_type = ?, scope_id = ?, center_id = ?, is_active = ? WHERE id = ?'
    )->execute([
        $data['name'], $data['username'] ?: null, $data['email'] ?: null, $data['phone'] ?: null, $data['role_id'],
        $data['organization_id'], $data['scope_type'], $data['scope_id'], $data['center_id'], $data['is_active'], $id,
    ]);
}

function setUserPassword(int $id, string $plain): void
{
    getDbConnection()->prepare('UPDATE users SET password = ?, must_change_password = 1 WHERE id = ?')
        ->execute([password_hash($plain, PASSWORD_DEFAULT), $id]);
}

/** Checks the account form and returns the values to store. */
function userDataFromPost(int $id): array
{
    $pdo = getDbConnection();
    $data = [
        'name' => postText('name', 100),
        'username' => postText('username', 100),
        'email' => postText('email', 150),
        'phone' => postText('phone', 30),
        'role_id' => (int) ($_POST['role_id'] ?? 0),
        'organization_id' => (int) ($_POST['organization_id'] ?? 0) ?: null,
        'scope_type' => null,
        'scope_id' => null,
        'center_id' => (int) ($_POST['center_id'] ?? 0) ?: null,
        'is_active' => isset($_POST['is_active']) ? 1 : 0,
    ];
    if ($data['name'] === '' || ($data['username'] === '' && $data['email'] === '')) {
        throw new RuntimeException('Name and a username or email are required.');
    }
    if ($data['username'] !== '' && !preg_match('/^[A-Za-z0-9._-]{3,}$/', $data['username'])) {
        throw new RuntimeException('Username: at least 3 English letters or numbers, no spaces.');
    }
    if (($data['username'] !== '' && loginTaken($data['username'], $id)) || ($data['email'] !== '' && loginTaken($data['email'], $id))) {
        throw new RuntimeException('That username or email is already in use.');
    }
    if (!in_array($data['role_id'], array_map('intval', array_column(assignableRoles(), 'id')), true)) {
        throw new RuntimeException('You cannot give this role.');
    }
    if (!isAdmin()) {
        $data['organization_id'] = currentOrganizationId() ?: null;
    }

    if ($data['role_id'] === ROLE_TEACHER) {
        // A teacher belongs to one school; the organization follows from it.
        if (isAdmin() && ($_POST['center_id'] ?? '') === 'new') {
            $pdo->prepare('INSERT INTO centers (name) VALUES (?)')->execute([mb_substr(t("%s's Gita school", $data['name']), 0, 150)]);
            $data['center_id'] = (int) $pdo->lastInsertId();
        }
        if ($data['center_id'] === null || !centerInScope($data['center_id'])) {
            throw new RuntimeException('Please choose the school of this teacher.');
        }
        $data['organization_id'] = null;
        return $data;
    }

    $data['center_id'] = null;
    [$type, $areaId] = array_pad(explode(':', (string) ($_POST['area'] ?? ''), 2), 2, '');
    if (in_array($type, ['division', 'district'], true) && (int) $areaId > 0) {
        $stmt = $pdo->prepare('SELECT 1 FROM ' . ($type === 'division' ? 'divisions' : 'districts') . ' WHERE id = ?');
        $stmt->execute([(int) $areaId]);
        if ($stmt->fetchColumn() !== false) {
            $data['scope_type'] = $type;
            $data['scope_id'] = (int) $areaId;
        }
    }
    if ($data['role_id'] === ROLE_ORG_HEAD && $data['organization_id'] === null) {
        throw new RuntimeException('Please choose the organization of this person.');
    }
    if ($data['role_id'] === ROLE_DIV_MANAGER && $data['scope_type'] !== 'division') {
        throw new RuntimeException('Please choose a division for this manager.');
    }
    if ($data['role_id'] === ROLE_DIST_MANAGER && $data['scope_type'] !== 'district') {
        throw new RuntimeException('Please choose a district for this manager.');
    }
    if ($data['organization_id'] === null && $data['scope_id'] === null) {
        throw new RuntimeException('Please choose an organization or an area for this person.');
    }
    return $data;
}

/** People who asked for an account and are still waiting. */
function pendingRequests(int $limit = 50): array
{
    return getDbConnection()->query(
        'SELECT u.*, r.name AS role_name FROM users u LEFT JOIN roles r ON r.id = u.role_id
         WHERE u.is_active = 0 AND u.request_note IS NOT NULL AND ' . manageableUsersSql() . ' ORDER BY u.created_at LIMIT ' . $limit
    )->fetchAll();
}

/** What the person wrote in the request: school or organization name, place, upazila, village. */
function requestDetails(array $user): array
{
    $data = json_decode((string) ($user['request_data'] ?? ''), true);
    $lines = array_pad(explode("\n", (string) $user['request_note'], 2), 2, '');
    return (is_array($data) ? $data : []) + ['school' => trim($lines[0]), 'place' => trim($lines[1]), 'upazila_id' => 0, 'village' => ''];
}

/**
 * Opens an account in one step. A teacher without a school gets a new one, and an
 * organization head without an organization gets a new one, named as in the request.
 * $choice: 'center_id' or 'organization_id' picks an existing one, 'name' renames the new one.
 */
function approveUser(array $user, array $choice = []): void
{
    $pdo = getDbConnection();
    $role = (int) $user['role_id'];
    $request = requestDetails($user);
    $name = mb_substr(trim((string) ($choice['name'] ?? '')) ?: ($request['school'] ?: $user['name']), 0, 150);
    $centerId = (int) $user['center_id'];
    $organizationId = (int) $user['organization_id'];

    $pdo->beginTransaction();
    try {
        if ($role === ROLE_TEACHER && $centerId === 0) {
            $centerId = (int) ($choice['center_id'] ?? 0);
            if ($centerId > 0 && !centerInScope($centerId)) {
                throw new RuntimeException('Please choose a school in your area.');
            }
            if ($centerId === 0) {
                if (!isAdmin()) {
                    throw new RuntimeException('Please choose the school of this teacher.');
                }
                $pdo->prepare('INSERT INTO centers (name, organization_id, village_id, para) VALUES (?, ?, ?, ?)')
                    ->execute([$name, (int) ($choice['organization_id'] ?? 0) ?: null, requestVillageId($request), mb_substr($request['place'], 0, 100) ?: null]);
                $centerId = (int) $pdo->lastInsertId();
            }
            $organizationId = 0; // it follows from the school
        } elseif ($role === ROLE_ORG_HEAD && $organizationId === 0) {
            $organizationId = (int) ($choice['organization_id'] ?? 0);
            if (!isAdmin()) {
                throw new RuntimeException('You do not have permission to do this.');
            }
            if ($organizationId === 0) {
                $pdo->prepare('INSERT INTO organizations (name, contact_name, phone, address) VALUES (?, ?, ?, ?)')
                    ->execute([$name, $user['name'], $user['phone'], $request['place'] ?: null]);
                $organizationId = (int) $pdo->lastInsertId();
            }
        }
        $pdo->prepare('UPDATE users SET is_active = 1, center_id = ?, organization_id = ?, request_note = NULL, request_data = NULL WHERE id = ?')
            ->execute([$centerId ?: null, $organizationId ?: null, (int) $user['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** The village chosen in the request, added to the list when it is new. */
function requestVillageId(array $request): ?int
{
    $upazilaId = (int) $request['upazila_id'];
    $village = mb_substr(trim((string) $request['village']), 0, 100);
    if ($upazilaId <= 0 || $village === '') {
        return null;
    }
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT v.id FROM villages v WHERE v.upazila_id = ? AND v.name = ? LIMIT 1');
    $stmt->execute([$upazilaId, $village]);
    $id = (int) $stmt->fetchColumn();
    if ($id === 0) {
        $pdo->prepare('INSERT INTO villages (upazila_id, name) VALUES (?, ?)')->execute([$upazilaId, $village]);
        $id = (int) $pdo->lastInsertId();
    }
    return $id;
}
