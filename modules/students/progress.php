<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/student_db.php';
require_once __DIR__ . '/../../includes/verses.php';

requireRole(ROLE_STUDENT);

$pdo = getDbConnection();
$student = getStudentByUserId((int) $_SESSION['user_id']);
if (!$student) {
    header('Location: ' . appBaseUrl() . '/modules/dashboard/index.php');
    exit;
}

$yearId = activeYearId();
$attendance = getStudentAttendanceSummary((int) $student['id'], $yearId);
$marks = getStudentMarksSummary((int) $student['id'], $yearId);
$fees = getStudentFeeSummary((int) $student['id'], $yearId);

$taskStmt = $pdo->prepare(
    'SELECT t.title, t.total_marks, tr.obtained_marks, tr.completed, tr.remarks, tr.marked_at, cl.name AS class_name, su.name AS subject_name
     FROM task_results tr
     JOIN tasks t ON t.id = tr.task_id
     LEFT JOIN classes cl ON cl.id = t.class_id
     LEFT JOIN subjects su ON su.id = t.subject_id
     WHERE tr.student_id = ? ORDER BY tr.marked_at DESC'
);
$taskStmt->execute([(int) $student['id']]);
$taskResults = $taskStmt->fetchAll();

$feeStmt = $pdo->prepare(
    'SELECT f.*, fh.name AS head_name, ss.session_date
     FROM fees f
     LEFT JOIN fee_heads fh ON fh.id = f.head_id
     LEFT JOIN sessions ss ON ss.id = f.session_id
     WHERE f.student_id = ? ORDER BY f.created_at DESC'
);
$feeStmt->execute([(int) $student['id']]);
$feeRecords = $feeStmt->fetchAll();

$pageTitle = $student['name'];
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex bg-emerald-50/40">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="min-w-0 flex-1 p-4 sm:p-6 lg:p-10">
        <div class="max-w-6xl mx-auto space-y-6">
            <section>
    <div>
        <h1 class="text-2xl font-extrabold text-slate-900"><?= htmlspecialchars($student['name']) ?> — <?= htmlspecialchars($student['student_id']) ?></h1>
        <p class="mt-1 max-w-2xl text-sm text-slate-600"><?= t('Attendance, task performance, and fee status for the active academic year.') ?></p>
    </div>
</section>

            <section class="grid gap-4 md:grid-cols-3">
                <div class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                    <p class="text-sm text-slate-500"><?= t('Attendance') ?></p>
                    <p class="mt-2 text-3xl font-semibold text-slate-900"><?= $attendance['rate'] ?>%</p>
                    <p class="mt-1 text-xs text-slate-500"><?= t('%s of %s classes', num($attendance['present']), num($attendance['total'])) ?></p>
                </div>
<?php if (schoolUses('tasks', (int) $student['center_id'])): ?>
                <div class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                    <p class="text-sm text-slate-500"><?= t('Performance') ?></p>
                    <p class="mt-2 text-3xl font-semibold text-slate-900"><?= $marks['pct'] ?>%</p>
                    <p class="mt-1 text-xs text-slate-500"><?= t('%s of %s tasks done', num($marks['completed']), num($marks['tasks'])) ?></p>
                </div>
<?php endif; ?>
<?php if (schoolUses('fees', (int) $student['center_id'])): ?>
                <div class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                    <p class="text-sm text-slate-500"><?= t('Fee balance') ?></p>
                    <p class="mt-2 text-3xl font-semibold <?= $fees['due'] > 0 ? 'text-amber-700' : 'text-emerald-700' ?>">৳ <?= money($fees['due']) ?></p>
                    <p class="mt-1 text-xs text-slate-500"><?= t('Paid %s of %s', money($fees['paid']), money($fees['billed'])) ?></p>
                </div>
<?php endif; ?>
            </section>

<?php if (schoolUses('verses', (int) $student['center_id'])): ?>
            <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                <?php $versesKnown = versesByChapter((int) $student['id']); ?>
                <h2 class="text-xl font-semibold text-slate-900"><?= t('Gita verses') ?></h2>
                <p class="mb-4 text-sm text-slate-600"><?= t('%s of 700 verses known by heart', num(array_sum($versesKnown))) ?></p>
                <?php chapterBars($versesKnown); ?>
            </section>
<?php endif; ?>

<?php if (schoolUses('tasks', (int) $student['center_id'])): ?>
            <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                <h2 class="text-xl font-semibold text-slate-900"><?= t('My tasks &amp; marks') ?></h2>
                <?php if (empty($taskResults)): ?>
                    <p class="mt-4 text-sm text-slate-500"><?= t('No tasks assigned yet.') ?></p>
                <?php else: ?>
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="text-xs text-slate-500 border-b border-emerald-100">
                                    <th class="px-3 py-3"><?= t('Task') ?></th>
                                    <th class="px-3 py-3"><?= t('Class / Subject') ?></th>
                                    <th class="px-3 py-3"><?= t('Marks') ?></th>
                                    <th class="px-3 py-3"><?= t('Completed') ?></th>
                                    <th class="px-3 py-3"><?= t('Remarks') ?></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($taskResults as $row): ?>
                                    <tr class="bg-white">
                                        <td class="px-3 py-3 font-semibold text-slate-800"><?= htmlspecialchars($row['title']) ?></td>
                                        <td class="px-3 py-3 text-slate-600"><?= htmlspecialchars(t($row['class_name'] ?: '—')) ?> • <?= htmlspecialchars($row['subject_name'] ?: '—') ?></td>
                                        <td class="px-3 py-3 text-slate-700"><?= number_format((float) $row['obtained_marks'], 1) ?> / <?= (int) $row['total_marks'] ?></td>
                                        <td class="px-3 py-3">
                                            <span class="rounded-full <?= $row['completed'] ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' ?> px-2.5 py-0.5 text-xs font-medium"><?= $row['completed'] ? t('Yes') : t('No') ?></span>
                                        </td>
                                        <td class="px-3 py-3 text-slate-600"><?= htmlspecialchars($row['remarks'] ?: '—') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
<?php endif; ?>

<?php if (schoolUses('fees', (int) $student['center_id'])): ?>
            <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                <h2 class="text-xl font-semibold text-slate-900"><?= t('My fee records') ?></h2>
                <?php if (empty($feeRecords)): ?>
                    <p class="mt-4 text-sm text-slate-500"><?= t('No fee records yet.') ?></p>
                <?php else: ?>
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="text-xs text-slate-500 border-b border-emerald-100">
                                    <th class="px-3 py-3"><?= t('Head') ?></th>
                                    <th class="px-3 py-3"><?= t('Period') ?></th>
                                    <th class="px-3 py-3"><?= t('Session') ?></th>
                                    <th class="px-3 py-3 text-right"><?= t('Amount') ?></th>
                                    <th class="px-3 py-3 text-right"><?= t('Paid') ?></th>
                                    <th class="px-3 py-3"><?= t('Status') ?></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($feeRecords as $row): ?>
                                    <tr class="bg-white">
                                        <td class="px-3 py-3 text-slate-700"><?= htmlspecialchars($row['head_name'] ?: '—') ?></td>
                                        <td class="px-3 py-3 text-slate-600"><?= htmlspecialchars(t($row['period_type'])) ?> <?= htmlspecialchars($row['month'] ?: '') ?></td>
                                        <td class="px-3 py-3 text-slate-600"><?= dateText($row['session_date']) ?></td>
                                        <td class="px-3 py-3 text-right text-slate-700"><?= money((float) $row['amount']) ?></td>
                                        <td class="px-3 py-3 text-right text-slate-700"><?= money((float) $row['paid_amount']) ?></td>
                                        <td class="px-3 py-3">
                                            <span class="rounded-full <?= $row['status'] === 'Paid' ? 'bg-emerald-50 text-emerald-700' : ($row['status'] === 'Partial' ? 'bg-amber-50 text-amber-700' : 'bg-red-50 text-red-700') ?> px-2.5 py-0.5 text-xs font-medium"><?= htmlspecialchars(t($row['status'])) ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
<?php endif; ?>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
