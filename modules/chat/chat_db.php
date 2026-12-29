<?php
/**
 * Messages between teachers and organizers: text only, deleted after one month.
 *
 * Who may write to whom (chatPeopleSql):
 *   - everyone and the site admin
 *   - people of the same organization
 *   - organization heads with each other, unless the admin turned that off
 *   - independent teachers with each other, only when both switched messages on in their profile
 * Anyone else can talk only inside a group. The admin can make a group of any people;
 * an organization head can make one with people of the own organization.
 * Students never take part.
 */
require_once __DIR__ . '/../../includes/helpers.php';

const CHAT_LENGTH = 1000;      // letters in one message
const CHAT_PER_MINUTE = 15;    // messages one person can send in a minute
const CHAT_GROUP_SIZE = 200;
const CHAT_ORG = 'COALESCE(NULLIF(u.organization_id, 0), c.organization_id, 0)';

function canChat(): bool
{
    return !isStudent() && hasPermission('chat.use');
}

/** Deletes what is older than a month. Runs once a day, on the first page somebody opens. */
function chatPurge(): void
{
    if (setting('chat_purged') === date('Y-m-d')) {
        return;
    }
    saveSetting('chat_purged', date('Y-m-d'));
    $pdo = getDbConnection();
    $pdo->exec('DELETE FROM chat_messages WHERE created_at < NOW() - INTERVAL 1 MONTH');
    $pdo->exec("DELETE t FROM chat_threads t LEFT JOIN chat_messages m ON m.thread_id = t.id
        WHERE t.pair_key IS NOT NULL AND m.id IS NULL AND t.created_at < NOW() - INTERVAL 1 DAY");
}

/** SQL condition on users u and centers c: people the signed-in user may write to directly. */
function chatPeopleSql(): string
{
    $base = 'u.is_active = 1 AND u.role_id <> ' . ROLE_STUDENT . ' AND u.id <> ' . (int) $_SESSION['user_id'];
    if (isAdmin()) {
        return $base;
    }
    $or = ['u.role_id = ' . ROLE_ADMIN];
    $org = currentOrganizationId();
    if ($org > 0) {
        $or[] = CHAT_ORG . " = $org";
    }
    if (isOrgHead() && setting('chat_heads', '1') === '1') {
        $or[] = 'u.role_id = ' . ROLE_ORG_HEAD;
    }
    if (isTeacher() && $org === 0 && (int) (currentUser()['chat_open'] ?? 0) === 1) {
        $or[] = '(u.role_id = ' . ROLE_TEACHER . ' AND ' . CHAT_ORG . ' = 0 AND u.chat_open = 1)';
    }
    return "$base AND (" . implode(' OR ', $or) . ')';
}

/** People who may be put in a group by the signed-in user. A teacher who switched messages off is left out. */
function chatGroupSql(): string
{
    return chatPeopleSql() . ' AND (u.role_id <> ' . ROLE_TEACHER . ' OR ' . CHAT_ORG . ' > 0 OR u.chat_open = 1)'
        . (isAdmin() ? '' : ' AND ' . CHAT_ORG . ' = ' . currentOrganizationId());
}

/** @return list<array{id:int,name:string,role:string,place:string}> */
function chatPeople(string $condition, string $search = '', int $limit = 60): array
{
    $params = [];
    if ($search !== '') {
        $condition .= ' AND (u.name LIKE ? OR o.name LIKE ? OR c.name LIKE ?)';
        $params = array_fill(0, 3, '%' . addcslashes($search, '%_\\') . '%');
    }
    $stmt = getDbConnection()->prepare('SELECT u.id, u.name, r.name AS role, COALESCE(c.name, o.name, "") AS place
        FROM users u LEFT JOIN centers c ON c.id = u.center_id LEFT JOIN roles r ON r.id = u.role_id
        LEFT JOIN organizations o ON o.id = ' . CHAT_ORG . " WHERE $condition ORDER BY u.name, u.id LIMIT $limit");
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function canWriteTo(int $userId): bool
{
    return $userId > 0 && (bool) chatPeople(chatPeopleSql() . " AND u.id = $userId", '', 1);
}

function mayMakeGroups(): bool
{
    return isAdmin() || (isOrgHead() && currentOrganizationId() > 0);
}

/** Membership condition: a group of an organization closes for people who left it. */
function chatMemberSql(): string
{
    return 'me.user_id = ' . (int) $_SESSION['user_id'] . ' AND (t.organization_id IS NULL OR t.organization_id = ' . currentOrganizationId() . ')';
}

/** Conversations of the signed-in user, newest first. */
function chatThreads(): array
{
    $me = (int) $_SESSION['user_id'];
    return getDbConnection()->query("SELECT t.*, u.name AS other_name, l.body AS last_body, l.created_at AS last_at, l.user_id AS last_user,
            (SELECT COUNT(*) FROM chat_messages m WHERE m.thread_id = t.id AND m.id > me.last_read_id AND m.user_id <> $me AND m.created_at >= NOW() - INTERVAL 1 MONTH) AS unread,
            (SELECT COUNT(*) FROM chat_members x WHERE x.thread_id = t.id) AS members
        FROM chat_members me JOIN chat_threads t ON t.id = me.thread_id
        LEFT JOIN chat_members ot ON t.pair_key IS NOT NULL AND ot.thread_id = t.id AND ot.user_id <> $me
        LEFT JOIN users u ON u.id = ot.user_id
        LEFT JOIN chat_messages l ON l.id = (SELECT MAX(m.id) FROM chat_messages m WHERE m.thread_id = t.id AND m.created_at >= NOW() - INTERVAL 1 MONTH)
        WHERE " . chatMemberSql() . ' ORDER BY COALESCE(l.created_at, t.created_at) DESC, t.id DESC LIMIT 100')->fetchAll();
}

function chatUnread(): int
{
    $me = (int) $_SESSION['user_id'];
    return (int) getDbConnection()->query("SELECT COUNT(*) FROM chat_members me JOIN chat_threads t ON t.id = me.thread_id
        JOIN chat_messages m ON m.thread_id = t.id AND m.id > me.last_read_id
        WHERE m.user_id <> $me AND m.created_at >= NOW() - INTERVAL 1 MONTH AND " . chatMemberSql())->fetchColumn();
}

/** One conversation the signed-in user belongs to, with 'title' and 'can_send'. */
function chatThread(int $id): ?array
{
    $thread = getDbConnection()->query("SELECT t.* FROM chat_threads t JOIN chat_members me ON me.thread_id = t.id WHERE t.id = $id AND " . chatMemberSql())->fetch();
    if (!$thread) {
        return null;
    }
    $thread['people'] = getDbConnection()->query("SELECT u.id, u.name, r.name AS role FROM chat_members m JOIN users u ON u.id = m.user_id LEFT JOIN roles r ON r.id = u.role_id WHERE m.thread_id = $id ORDER BY u.name")->fetchAll();
    $thread['can_send'] = true;
    if ($thread['pair_key'] !== null) {
        $other = array_values(array_filter($thread['people'], fn($p) => (int) $p['id'] !== (int) $_SESSION['user_id']))[0] ?? null;
        $thread['title'] = $other['name'] ?? t('Unknown');
        $thread['can_send'] = $other !== null && canWriteTo((int) $other['id']);
    }
    return $thread;
}

function mayEditGroup(array $thread): bool
{
    return $thread['pair_key'] === null && (isAdmin() || (mayMakeGroups() && (int) $thread['created_by'] === (int) $_SESSION['user_id']));
}

/** The conversation with one person; made when there is none yet. */
function directThread(int $userId): int
{
    if (!canWriteTo($userId)) {
        throw new RuntimeException('You cannot write to this person.');
    }
    $pdo = getDbConnection();
    $me = (int) $_SESSION['user_id'];
    $key = min($me, $userId) . '-' . max($me, $userId);
    // LAST_INSERT_ID(id) gives the existing one back when both start at the same moment.
    $pdo->prepare('INSERT INTO chat_threads (pair_key, created_by) VALUES (?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)')->execute([$key, $me]);
    $id = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT IGNORE INTO chat_members (thread_id, user_id) VALUES ($id, $me), ($id, $userId)");
    return $id;
}

/** Makes a group, or changes the name and people of one. */
function saveGroup(?array $thread, string $title, array $userIds): int
{
    if (!mayMakeGroups() || ($thread && !mayEditGroup($thread))) {
        throw new RuntimeException('You do not have permission to do this.');
    }
    if ($title === '') {
        throw new RuntimeException('Please write a name for the group.');
    }
    $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
    if (!$userIds || count($userIds) > CHAT_GROUP_SIZE) {
        throw new RuntimeException('Please choose who is in the group.');
    }
    $allowed = array_map('intval', array_column(chatPeople(chatGroupSql() . ' AND u.id IN (' . implode(',', $userIds) . ')', '', CHAT_GROUP_SIZE), 'id'));
    if (!$allowed) {
        throw new RuntimeException('Please choose who is in the group.');
    }
    $pdo = getDbConnection();
    $pdo->beginTransaction();
    try {
        $me = (int) $_SESSION['user_id'];
        if ($thread) {
            $id = (int) $thread['id'];
            $pdo->prepare('UPDATE chat_threads SET title = ? WHERE id = ?')->execute([$title, $id]);
            $pdo->exec("DELETE FROM chat_members WHERE thread_id = $id AND user_id NOT IN ($me, " . (int) $thread['created_by'] . ', ' . implode(',', $allowed) . ')');
        } else {
            $pdo->prepare('INSERT INTO chat_threads (title, organization_id, created_by) VALUES (?, ?, ?)')->execute([$title, isAdmin() ? null : currentOrganizationId(), $me]);
            $id = (int) $pdo->lastInsertId();
        }
        // Someone added later starts at the newest message.
        $last = (int) $pdo->query("SELECT MAX(id) FROM chat_messages WHERE thread_id = $id")->fetchColumn();
        $add = $pdo->prepare('INSERT IGNORE INTO chat_members (thread_id, user_id, last_read_id) VALUES (?, ?, ?)');
        foreach ([$me, ...$allowed] as $userId) {
            $add->execute([$id, $userId, $last]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $id;
}

function sendChat(array $thread, string $body): void
{
    $body = trim(preg_replace('/[^\P{C}\n\x{200C}\x{200D}]+/u', '', str_replace("\r\n", "\n", $body)) ?? '');
    if ($body === '') {
        throw new RuntimeException('Please write a message.');
    }
    if (mb_strlen($body) > CHAT_LENGTH) {
        throw new RuntimeException('This message is too long.');
    }
    if (!$thread['can_send']) {
        throw new RuntimeException('You cannot write to this person.');
    }
    $pdo = getDbConnection();
    $me = (int) $_SESSION['user_id'];
    if ((int) $pdo->query("SELECT COUNT(*) FROM chat_messages WHERE user_id = $me AND created_at > NOW() - INTERVAL 1 MINUTE")->fetchColumn() >= CHAT_PER_MINUTE) {
        throw new RuntimeException('Too many messages at once. Please wait a minute.');
    }
    $pdo->prepare('INSERT INTO chat_messages (thread_id, user_id, body) VALUES (?, ?, ?)')->execute([(int) $thread['id'], $me, $body]);
}

/** The newest 200 messages after $after, oldest first; marks them as read. */
function readChat(int $threadId, int $after = 0): array
{
    $pdo = getDbConnection();
    $rows = array_reverse($pdo->query("SELECT m.*, u.name FROM chat_messages m LEFT JOIN users u ON u.id = m.user_id
        WHERE m.thread_id = $threadId AND m.id > $after AND m.created_at >= NOW() - INTERVAL 1 MONTH ORDER BY m.id DESC LIMIT 200")->fetchAll());
    if ($rows) {
        $pdo->exec('UPDATE chat_members SET last_read_id = GREATEST(last_read_id, ' . (int) end($rows)['id'] . ") WHERE thread_id = $threadId AND user_id = " . (int) $_SESSION['user_id']);
    }
    return $rows;
}

/** Switches messages on or off for an independent teacher; off also leaves every group. */
function setChatOpen(bool $open): void
{
    $me = (int) $_SESSION['user_id'];
    $pdo = getDbConnection();
    $pdo->exec('UPDATE users SET chat_open = ' . (int) $open . " WHERE id = $me");
    if (!$open) {
        $pdo->exec("DELETE m FROM chat_members m JOIN chat_threads t ON t.id = m.thread_id WHERE m.user_id = $me AND t.pair_key IS NULL");
    }
}
