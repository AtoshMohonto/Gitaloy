<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../students/student_db.php';
require_once __DIR__ . '/../../includes/verses.php';

requireAuth();
if (!isStudent()) {
    requirePermission('reports.view');
}

$pdo = getDbConnection();

if (isStudent()) {
    $myStudent = getStudentByUserId((int) $_SESSION['user_id']);
    $studentId = $myStudent ? (int) $myStudent['id'] : 0;
} else {
    $studentId = (int) ($_GET['id'] ?? 0);
}

$student = $studentId > 0 ? getStudentById($studentId) : null;
if (!$student) {
    header('Location: ' . appBaseUrl() . '/modules/reports/index.php');
    exit;
}

$yearId = activeYearId();
$attendance = getStudentAttendanceSummary($studentId, $yearId);
$marks = getStudentMarksSummary($studentId, $yearId);
$fees = getStudentFeeSummary($studentId, $yearId);
list($village, $upazila, $district, $division) = geoLabels($student);

$stmt = $pdo->prepare(
    'SELECT t.title, t.total_marks, tr.obtained_marks, tr.completed, su.name AS subject_name
     FROM task_results tr
     JOIN tasks t ON t.id = tr.task_id
     LEFT JOIN subjects su ON su.id = t.subject_id
     WHERE tr.student_id = ? ORDER BY tr.marked_at DESC'
);
$stmt->execute([$studentId]);
$taskResults = $stmt->fetchAll();

$pageTitle = 'Student Report Card';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex bg-emerald-50/40">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="min-w-0 flex-1 p-4 sm:p-6 lg:p-10">
        <div class="max-w-5xl mx-auto space-y-6">
            <div class="flex items-center justify-between gap-3 no-print">
                <a href="<?= appBaseUrl() ?>/modules/students/view.php?id=<?= (int) $student['id'] ?>" class="rounded-full border border-emerald-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700">← <?= t('Back') ?></a>
                <button onclick="window.print()" class="rounded-full bg-emerald-700 px-5 py-2 text-sm font-semibold text-white"><?= t('🖨️ Print') ?></button>
            </div>

            <section class="report-doc bg-white rounded-3xl border border-emerald-100 shadow-lg p-8">
                <div class="text-center border-b-2 border-slate-900 pb-4">
                    <p class="text-xs uppercase tracking-[0.4em] text-slate-500"><?= t('Village Education Program') ?></p>
                    <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-slate-900"><?= t('Student Report Card') ?></h1>
                </div>

                <div class="mt-6 grid gap-4 sm:grid-cols-3 text-sm">
                    <div class="rounded-2xl border border-emerald-100 bg-slate-50 p-4">
                        <p class="text-xs text-slate-500"><?= t('Student') ?></p>
                        <p class="mt-1 font-semibold text-slate-800"><?= htmlspecialchars($student['name']) ?></p>
                        <p class="text-xs text-slate-500"><?= htmlspecialchars($student['student_id']) ?></p>
                    </div>
                    <div class="rounded-2xl border border-emerald-100 bg-slate-50 p-4">
                        <p class="text-xs text-slate-500"><?= t('School') ?></p>
                        <p class="mt-1 font-semibold text-slate-800"><?= htmlspecialchars($student['center_name'] ?: '—') ?></p>
                        <p class="text-xs text-slate-500"><?= htmlspecialchars(t($student['class_name'])) ?></p>
                    </div>
                    <div class="rounded-2xl border border-emerald-100 bg-slate-50 p-4">
                        <p class="text-xs text-slate-500"><?= t('Village') ?></p>
                        <p class="mt-1 font-semibold text-slate-800"><?= htmlspecialchars($village ?: '—') ?></p>
                        <p class="text-xs text-slate-500"><?= htmlspecialchars($upazila ?: '—') ?>, <?= htmlspecialchars($district ?: '—') ?></p>
                    </div>
                </div>

                <div class="mt-6 grid gap-4 sm:grid-cols-3">
                    <div class="rounded-2xl border border-emerald-100 p-4 text-center">
                        <p class="text-xs text-slate-500"><?= t('Attendance') ?></p>
                        <p class="mt-1 text-3xl font-extrabold text-slate-900"><?= $attendance['rate'] ?>%</p>
                        <p class="text-xs text-slate-500"><?= t('%s of %s classes', num($attendance['present']), num($attendance['total'])) ?></p>
                    </div>
                    <div class="rounded-2xl border border-emerald-100 p-4 text-center">
                        <p class="text-xs text-slate-500"><?= t('Performance') ?></p>
                        <p class="mt-1 text-3xl font-extrabold text-slate-900"><?= $marks['possible'] > 0 ? num($marks['pct']) . '%' : '—' ?></p>
                        <p class="text-xs text-slate-500"><?= t('%s of %s marks', num($marks['obtained']), num($marks['possible'])) ?></p>
                    </div>
                    <div class="rounded-2xl border border-emerald-100 p-4 text-center">
                        <p class="text-xs text-slate-500"><?= t('Fee balance') ?></p>
                        <p class="mt-1 text-3xl font-extrabold <?= $fees['due'] > 0 ? 'text-amber-600' : 'text-emerald-700' ?>">৳ <?= money($fees['due']) ?></p>
                        <p class="text-xs text-slate-500"><?= t('Paid %s of %s', money($fees['paid']), money($fees['billed'])) ?></p>
                    </div>
                </div>

                <?php $versesKnown = versesByChapter($studentId); ?>
                <p class="mt-6 text-sm"><b><?= t('Gita verses') ?>:</b> <?= t('%s of 700 verses known by heart', num(array_sum($versesKnown))) ?><?php if ($versesKnown): ?> (<?= implode(', ', array_map(fn($chapter, $n) => t('Chapter') . ' ' . num($chapter) . ': ' . num($n), array_keys($versesKnown), $versesKnown)) ?>)<?php endif; ?></p>

                <table class="mt-6 w-full text-sm">
                    <thead>
                        <tr class="bg-slate-100 text-left text-xs text-slate-600">
                            <th class="px-3 py-3"><?= t('Task') ?></th>
                            <th class="px-3 py-3"><?= t('Subject') ?></th>
                            <th class="px-3 py-3 text-center"><?= t('Completed') ?></th>
                            <th class="px-3 py-3 text-right"><?= t('Marks') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($taskResults)): ?>
                            <tr><td colspan="4" class="px-3 py-8 text-center text-slate-500"><?= t('No tasks recorded.') ?></td></tr>
                        <?php endif; ?>
                        <?php foreach ($taskResults as $row): ?>
                            <tr class="bg-white">
                                <td class="px-3 py-3 text-slate-700"><?= htmlspecialchars($row['title']) ?></td>
                                <td class="px-3 py-3 text-slate-700"><?= htmlspecialchars($row['subject_name'] ?: '—') ?></td>
                                <td class="px-3 py-3 text-center text-slate-700"><?= $row['completed'] ? t('Yes') : t('No') ?></td>
                                <td class="px-3 py-3 text-right text-slate-700"><?= $row['total_marks'] > 0 && $row['obtained_marks'] !== null ? num((float) $row['obtained_marks']) . ' / ' . num($row['total_marks']) : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="mt-10 grid gap-10 sm:grid-cols-3 text-center">
                    <div>
                        <div class="sig-rule"></div>
                        <p class="mt-2 text-xs font-semibold text-slate-700"><?= t('Guardian Signature') ?></p>
                    </div>
                    <div>
                        <div class="sig-rule"></div>
                        <p class="mt-2 text-xs font-semibold text-slate-700"><?= t('Teacher Signature') ?></p>
                    </div>
                    <div>
                        <div class="sig-rule"></div>
                        <p class="mt-2 text-xs font-semibold text-slate-700"><?= t('Manager Signature') ?></p>
                    </div>
                </div>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
