<?php
/** Field visits: what the inspector saw at a school and what must be fixed. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';

requirePermission('inspections.view');
requirePostPermission('inspections.manage');
$pdo = getDbConnection();
$canWrite = hasPermission('inspections.manage');

[$success, $error] = handlePost(function (string $action) use ($pdo): string {
    if ($action === 'create') {
        $centerId = (int) ($_POST['center_id'] ?? 0);
        $date = postText('visited_on', 10);
        if (!centerInScope($centerId)) {
            throw new RuntimeException('Please choose a school in your area.');
        }
        if (!isValidDateString($date) || $date > date('Y-m-d')) {
            throw new RuntimeException('Please enter a valid date.');
        }
        $needed = postText('action_needed', 500);
        $pdo->prepare('INSERT INTO inspections (center_id, inspector_id, visited_on, students_present, teacher_present, lesson, rating, remarks, action_needed, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$centerId, (int) $_SESSION['user_id'], $date, min(9999, max(0, (int) ($_POST['students_present'] ?? 0))), isset($_POST['teacher_present']) ? 1 : 0,
                postText('lesson', 255) ?: null, min(5, max(1, (int) ($_POST['rating'] ?? 3))), postText('remarks', 3000) ?: null, $needed ?: null, $needed !== '' ? 'Open' : 'Resolved']);
        logActivity('Wrote inspection report for school #' . $centerId, 'inspections');
        return 'Inspection report saved.';
    }
    $stmt = $pdo->prepare('SELECT * FROM inspections WHERE id = ? AND ' . centerScopeSql('center_id'));
    $stmt->execute([(int) ($_POST['id'] ?? 0)]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('You do not have permission to do this.');
    }
    if ($action === 'resolve') {
        $pdo->prepare("UPDATE inspections SET status = 'Resolved' WHERE id = ?")->execute([$row['id']]);
        logActivity('Marked inspection #' . $row['id'] . ' as done', 'inspections');
        return 'Marked as done.';
    }
    if ($action === 'delete' && (isAdmin() || isOrgHead() || (int) $row['inspector_id'] === (int) $_SESSION['user_id'])) {
        $pdo->prepare('DELETE FROM inspections WHERE id = ?')->execute([$row['id']]);
        logActivity('Deleted inspection #' . $row['id'], 'inspections');
        return 'Inspection report deleted.';
    }
    throw new RuntimeException('You do not have permission to do this.');
});

$centers = getScopedCenters();
$centerId = (int) ($_GET['center_id'] ?? 0);
$onlyOpen = isset($_GET['open']);
$rows = $pdo->query(
    'SELECT i.*, c.name AS center_name, u.name AS inspector_name
     FROM inspections i JOIN centers c ON c.id = i.center_id LEFT JOIN users u ON u.id = i.inspector_id
     WHERE ' . centerScopeSql('i.center_id') . ($centerId ? ' AND i.center_id = ' . $centerId : '') . ($onlyOpen ? " AND i.status = 'Open'" : '') . '
     ORDER BY i.visited_on DESC, i.id DESC LIMIT 100'
)->fetchAll();
$notVisited = $canWrite ? $pdo->query(
    'SELECT c.id, c.name, MAX(i.visited_on) AS last_visit FROM centers c LEFT JOIN inspections i ON i.center_id = c.id
     WHERE c.is_active = 1 AND ' . centerScopeSql('c.id') . '
     GROUP BY c.id, c.name HAVING last_visit IS NULL OR last_visit < CURDATE() - INTERVAL 60 DAY ORDER BY last_visit LIMIT 8'
)->fetchAll() : [];

pageStart(t('Inspections'), t('Field visits'), t('Write down what you saw at the school, and what needs to be fixed.'));
alerts($success, $error);
?>
<?php if ($canWrite && $centers): ?>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('New inspection report') ?></h2>
        <form method="post" action="<?= appBaseUrl() ?>/modules/inspections/index.php" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <?= csrfField() ?><input type="hidden" name="action" value="create">
            <label class="block text-sm font-medium"><?= t('School *') ?><select name="center_id" required class="mt-1 <?= UI_INPUT ?>"><?= options($centers, $centerId ?: null, t('Select')) ?></select></label>
            <label class="block text-sm font-medium"><?= t('Visit date *') ?><input type="date" name="visited_on" required max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
            <label class="block text-sm font-medium"><?= t('Students present') ?><input type="number" name="students_present" min="0" max="9999" inputmode="numeric" class="mt-1 <?= UI_INPUT ?>"></label>
            <label class="block text-sm font-medium"><?= t('What was being taught') ?><input name="lesson" maxlength="255" placeholder="<?= t('e.g. Gita chapter 2, verse 47') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
            <label class="block text-sm font-medium"><?= t('Teaching quality') ?><select name="rating" class="mt-1 <?= UI_INPUT ?>">
                <option value="5"><?= t('5 - Excellent') ?></option><option value="4"><?= t('4 - Good') ?></option><option value="3" selected><?= t('3 - Fair') ?></option><option value="2"><?= t('2 - Weak') ?></option><option value="1"><?= t('1 - Very weak') ?></option>
            </select></label>
            <label class="flex items-center gap-2 self-end pb-3 text-sm"><input type="checkbox" name="teacher_present" value="1" checked class="h-5 w-5"> <span><?= t('The teacher was present') ?></span></label>
            <label class="block text-sm font-medium sm:col-span-2 lg:col-span-3"><?= t('Remarks') ?><textarea name="remarks" rows="3" class="mt-1 <?= UI_INPUT ?>"></textarea></label>
            <label class="block text-sm font-medium sm:col-span-2 lg:col-span-3"><?= t('What needs to be fixed (leave empty if nothing)') ?><input name="action_needed" maxlength="500" class="mt-1 <?= UI_INPUT ?>"></label>
            <div><button class="<?= UI_BTN ?>"><?= t('Save report') ?></button></div>
        </form>
    </section>
<?php endif; ?>

<?php if ($notVisited): ?>
    <section class="rounded-2xl border border-amber-200 bg-amber-50 p-4 sm:p-5">
        <h2 class="font-bold text-amber-900"><?= t('Not visited in the last 60 days') ?></h2>
        <ul class="mt-2 space-y-1 text-sm text-amber-900">
            <?php foreach ($notVisited as $row): ?><li><?= e($row['name']) ?> — <?= $row['last_visit'] ? dateText($row['last_visit']) : t('never visited') ?></li><?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Reports') ?></h2>
    <form method="get" class="mt-3 flex flex-wrap items-center gap-2">
        <select aria-label="<?= t('School') ?>" name="center_id" class="<?= UI_INPUT ?> sm:!w-64"><?= options($centers, $centerId ?: null, t('All schools')) ?></select>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="open" value="1" class="h-5 w-5" <?= $onlyOpen ? 'checked' : '' ?>> <span><?= t('Only with work left') ?></span></label>
        <button class="<?= UI_BTN_LIGHT ?>"><?= t('Show') ?></button>
    </form>
    <?php if (!$rows): ?><p class="mt-4 text-sm text-slate-500"><?= t('No inspection reports yet.') ?></p><?php endif; ?>
    <div class="mt-4 space-y-3">
        <?php foreach ($rows as $row): ?>
            <article class="rounded-xl border border-emerald-100 p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-bold text-slate-900"><?= e($row['center_name']) ?></h3>
                    <span class="text-sm font-semibold text-emerald-800"><?= t('Quality: %s of 5', num($row['rating'])) ?></span>
                </div>
                <p class="text-sm text-slate-600"><?= dateText($row['visited_on']) ?> · <?= e($row['inspector_name'] ?: '—') ?></p>
                <p class="mt-1 text-sm text-slate-700"><?= t('%s students present', num($row['students_present'])) ?> · <?= $row['teacher_present'] ? t('Teacher present') : t('Teacher absent') ?><?= $row['lesson'] ? ' · ' . e($row['lesson']) : '' ?></p>
                <?php if ($row['remarks']): ?><p class="mt-2 whitespace-pre-line text-sm text-slate-700"><?= e($row['remarks']) ?></p><?php endif; ?>
                <?php if ($row['action_needed']): ?>
                    <p class="mt-2 rounded-lg px-3 py-2 text-sm <?= $row['status'] === 'Open' ? 'bg-amber-50 text-amber-900' : 'bg-emerald-50 text-emerald-900' ?>"><b><?= $row['status'] === 'Open' ? t('To fix:') : t('Done:') ?></b> <?= e($row['action_needed']) ?></p>
                <?php endif; ?>
                <?php if ($canWrite): ?>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <?php if ($row['status'] === 'Open'): ?><form method="post"><?= csrfField() ?><input type="hidden" name="action" value="resolve"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><button class="<?= UI_BTN_LIGHT ?>"><?= t('Mark as done') ?></button></form><?php endif; ?>
                        <?php if (isAdmin() || isOrgHead() || (int) $row['inspector_id'] === (int) $_SESSION['user_id']): ?><form method="post" onsubmit="return confirm(<?= tj('Delete this report?') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><button class="<?= UI_BTN_DANGER ?>"><?= t('Delete') ?></button></form><?php endif; ?>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php pageEnd(); ?>
