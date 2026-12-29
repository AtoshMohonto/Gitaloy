<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/attendance_db.php';

requirePermission('attendance.view');
requirePostPermission('attendance.manage');
$canManage = hasPermission('attendance.manage');

$pdo = getDbConnection();
$success = null;
$error = null;

$user = currentUser();
$isTeacher = isTeacher();
$teacherCenterId = $isTeacher ? (int) ($user['center_id'] ?? 0) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!validateCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request. Please refresh and try again.';
    } else {
        if ($action === 'create') {
            $centerId = (int) ($_POST['center_id'] ?? 0);
            $sessionDate = trim($_POST['session_date'] ?? '');
            $type = ($_POST['type'] ?? '') === 'Weekly' ? 'Weekly' : 'Friday';
            $notes = trim($_POST['notes'] ?? '');

            if ($centerId <= 0 || !isValidDateString($sessionDate)) {
                $error = 'Center and session date are required.';
            } elseif (!centerInScope($centerId)) {
                $error = 'You can only create sessions at your own center.';
            } elseif ($sessionDate > date('Y-m-d', strtotime('+7 days'))) {
                $error = 'The class date is too far in the future.';
            } elseif ($existingId = findSession($centerId, $sessionDate, $type)) {
                header('Location: ' . appBaseUrl() . '/modules/attendance/mark.php?id=' . $existingId);
                exit;
            } else {
                $sessionId = createSession([
                    'center_id' => $centerId,
                    'year_id' => activeYearId(),
                    'teacher_id' => (int) $_SESSION['user_id'],
                    'session_date' => $sessionDate,
                    'type' => $type,
                    'notes' => $notes !== '' ? $notes : null,
                ]);
                $success = 'Session created. Now mark attendance.';
                logActivity('Created attendance session on ' . $sessionDate, 'attendance');
                header('Location: ' . appBaseUrl() . '/modules/attendance/mark.php?id=' . $sessionId);
                exit;
            }
        }

        if ($action === 'delete') {
            $sessionId = (int) ($_POST['session_id'] ?? 0);
            if (getSessionById($sessionId)) {
                deleteSession($sessionId);
                $success = 'Session deleted.';
                logActivity('Deleted attendance session #' . $sessionId, 'attendance');
            } else {
                $error = 'You do not have permission to do this.';
            }
        }
    }
}

$filters = [
    'center_id' => $isTeacher ? (string) $teacherCenterId : (trim($_GET['center_id'] ?? '')),
    'year_id' => trim($_GET['year_id'] ?? (string) activeYearId()),
    'from' => trim($_GET['from'] ?? ''),
    'to' => trim($_GET['to'] ?? ''),
];
$sessions = getSessions(array_filter($filters, fn($v) => $v !== ''));
$centers = $pdo->query(
    'SELECT c.id, c.name, v.name AS village_name
     FROM centers c ' . getCenterScopeJoins('c') . ' WHERE ' . getCenterScopeFilter('c') . ' ORDER BY c.name'
)->fetchAll();
$years = getAcademicYears();

$pageTitle = 'Attendance';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex bg-emerald-50/40">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="min-w-0 flex-1 p-4 sm:p-6 lg:p-10">
        <div class="max-w-7xl mx-auto space-y-6">
            <section>
    <div>
        <h1 class="text-2xl font-extrabold text-slate-900"><?= t('Attendance') ?></h1>
        <p class="mt-1 max-w-2xl text-sm text-slate-600"><?= t('Open a Friday (or weekly) session, mark each student present or absent, and collect per-head fees in one place.') ?></p>
    </div>
</section>

            <?php if ($success !== null): ?>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700"><?= htmlspecialchars(t($success)) ?></div>
            <?php endif; ?>
            <?php if ($error !== null): ?>
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"><?= htmlspecialchars(t($error)) ?></div>
            <?php endif; ?>

            <?php if ($canManage): ?>
            <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                <h2 class="text-xl font-semibold text-slate-900"><?= t('Create a session') ?></h2>
                <form class="mt-4 grid gap-4 md:grid-cols-5" method="post" action="<?= appBaseUrl() ?>/modules/attendance/index.php">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="create">
                    <div>
                        <label for="field-1" class="mb-1 block text-sm font-medium"><?= t('Center') ?></label>
                        <select id="field-1" name="center_id" class="w-full rounded-xl border border-emerald-200 px-3 py-2" required>
                            <option value=""><?= t('Select center') ?></option>
                            <?php foreach ($centers as $center): ?>
                                <option value="<?= (int) $center['id'] ?>" <?= $isTeacher && $center['id'] == $teacherCenterId ? 'selected' : '' ?>><?= htmlspecialchars($center['name']) ?><?= !empty($center['village_name']) ? ' — ' . htmlspecialchars($center['village_name']) : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="field-2" class="mb-1 block text-sm font-medium"><?= t('Session date') ?></label>
                        <input id="field-2" type="date" name="session_date" class="w-full rounded-xl border border-emerald-200 px-3 py-2" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div>
                        <label for="field-3" class="mb-1 block text-sm font-medium"><?= t('Type') ?></label>
                        <select id="field-3" name="type" class="w-full rounded-xl border border-emerald-200 px-3 py-2">
                            <option value="Friday"><?= t('Friday') ?></option>
                            <option value="Weekly"><?= t('Weekly') ?></option>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label for="field-4" class="mb-1 block text-sm font-medium"><?= t('Notes (optional)') ?></label>
                        <input id="field-4" type="text" name="notes" class="w-full rounded-xl border border-emerald-200 px-3 py-2" placeholder="<?= t('e.g. Chapter 3 revision') ?>">
                    </div>
                    <div class="md:col-span-5">
                        <button class="min-h-[44px] rounded-xl bg-emerald-700 px-6 py-2.5 font-semibold text-white"><?= t('Create session') ?> →</button>
                    </div>
                </form>
            </section>
            <?php endif; ?>

            <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <h2 class="text-xl font-semibold text-slate-900"><?= t('Sessions') ?></h2>
                        <p class="text-sm text-slate-600"><?= t('Review past and upcoming teaching days.') ?></p>
                    </div>
                    <form class="flex flex-wrap items-center gap-2" method="get" action="<?= appBaseUrl() ?>/modules/attendance/index.php">
                        <?php if (!$isTeacher): ?>
                            <select aria-label="<?= t('School') ?>" name="center_id" class="rounded-xl border border-emerald-200 px-3 py-2 text-sm">
                                <option value=""><?= t('All centers') ?></option>
                                <?php foreach ($centers as $center): ?>
                                    <option value="<?= (int) $center['id'] ?>" <?= $filters['center_id'] === (string) $center['id'] ? 'selected' : '' ?>><?= htmlspecialchars($center['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <select aria-label="<?= t('Year') ?>" name="year_id" class="rounded-xl border border-emerald-200 px-3 py-2 text-sm">
                            <?php foreach ($years as $year): ?>
                                <option value="<?= (int) $year['id'] ?>" <?= $filters['year_id'] === (string) $year['id'] ? 'selected' : '' ?>><?= htmlspecialchars($year['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="rounded-full bg-slate-900 px-4 py-2 text-sm font-semibold text-white"><?= t('Filter') ?></button>
                    </form>
                </div>

                <div class="mt-5 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="text-xs text-slate-500 border-b border-emerald-100">
                                <th class="px-3 py-3"><?= t('Date') ?></th>
                                <th class="px-3 py-3"><?= t('Type') ?></th>
                                <th class="px-3 py-3"><?= t('Center') ?></th>
                                <th class="px-3 py-3"><?= t('Teacher') ?></th>
                                <th class="px-3 py-3"><?= t('Marked') ?></th>
                                <th class="px-3 py-3"><?= t('Actions') ?></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($sessions)): ?>
                                <tr><td colspan="6" class="px-3 py-10 text-center text-slate-500"><?= t('No sessions yet.') ?></td></tr>
                            <?php endif; ?>
                            <?php foreach ($sessions as $session): ?>
                                <tr class="bg-white">
                                    <td class="px-3 py-4 font-semibold text-slate-800"><?= dateText($session['session_date']) ?></td>
                                    <td class="px-3 py-4">
                                        <span class="rounded-full <?= $session['type'] === 'Friday' ? 'bg-emerald-50 text-emerald-700' : 'bg-indigo-50 text-indigo-700' ?> px-2.5 py-0.5 text-xs font-medium"><?= htmlspecialchars(t($session['type'])) ?></span>
                                    </td>
                                    <td class="px-3 py-4 text-slate-600"><?= htmlspecialchars($session['center_name']) ?></td>
                                    <td class="px-3 py-4 text-slate-600"><?= htmlspecialchars($session['teacher_name'] ?: '—') ?></td>
                                    <td class="px-3 py-4 text-slate-600"><?= (int) $session['marked_count'] ?> <?= t('students') ?></td>
                                    <td class="px-3 py-4">
                                        <div class="flex flex-wrap gap-2">
                                            <a href="<?= appBaseUrl() ?>/modules/attendance/mark.php?id=<?= (int) $session['id'] ?>" class="rounded-full bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white"><?= t('Mark / View') ?></a>
                                            <?php if ($canManage): ?><form method="post" action="<?= appBaseUrl() ?>/modules/attendance/index.php" onsubmit="return confirm(<?= tj('Delete this session and its attendance?') ?>);">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="session_id" value="<?= (int) $session['id'] ?>">
                                                <button class="rounded-full border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50"><?= t('Delete') ?></button>
                                            </form><?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
