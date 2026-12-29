<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/student_db.php';
require_once __DIR__ . '/../updates/updates_db.php';
require_once __DIR__ . '/../../includes/verses.php';
require_once __DIR__ . '/../tasks/task_db.php';
require_once __DIR__ . '/../performance/performance_db.php';

requireAuth();
if (!isStudent()) {
    requirePermission('students.view');
}

$pdo = getDbConnection();

if (isStudent()) {
    $myStudent = getStudentByUserId((int) $_SESSION['user_id']);
    if (!$myStudent) {
        header('Location: ' . appBaseUrl() . '/modules/dashboard/index.php');
        exit;
    }
    $studentId = (int) $myStudent['id'];
} else {
    $studentId = (int) ($_GET['id'] ?? 0);
}

$student = $studentId > 0 ? getStudentById($studentId) : null;
if (!$student) {
    header('Location: ' . appBaseUrl() . '/modules/dashboard/index.php');
    exit;
}

$success = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && hasPermission('students.manage')) {
    $action = $_POST['action'] ?? '';
    if (!validateCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request. Please refresh and try again.';
    } else {
    if ($action === 'upload_doc') {
        if (!empty($_FILES['document']['name'])) {
            $ext = strtolower(pathinfo($_FILES['document']['name'], PATHINFO_EXTENSION));
            $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
            if (!in_array($ext, $allowed, true)) {
                $error = 'Invalid document format (PDF, JPG, PNG, WebP only).';
            } elseif ($_FILES['document']['size'] > 5 * 1024 * 1024) {
                $error = 'Document exceeds 5MB.';
            } else {
                $dir = __DIR__ . '/../../uploads/documents/';
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                $fileName = 'doc_' . bin2hex(random_bytes(12)) . '.' . $ext;
                if (move_uploaded_file($_FILES['document']['tmp_name'], $dir . $fileName)) {
                    addStudentDocument($studentId, 'uploads/documents/' . $fileName);
                    $success = 'Document uploaded.';
                    logActivity('Uploaded a document for student #' . $studentId, 'students');
                } else {
                    $error = 'Upload failed.';
                }
            }
        }
    }
    if ($action === 'delete_doc') {
        $docId = (int) ($_POST['doc_id'] ?? 0);
        deleteStudentDocument($docId, $studentId);
        $success = 'Document removed.';
        logActivity('Removed a document for student #' . $studentId, 'students');
    }
    }
}

$yearId = activeYearId();
$attendance = getStudentAttendanceSummary($studentId, $yearId);
$marks = getStudentMarksSummary($studentId, $yearId);
$fees = getStudentFeeSummary($studentId, $yearId);
$documents = getStudentDocuments($studentId);

$distStmt = $pdo->prepare(
    'SELECT di.name AS item_name, di.unit, dst.quantity, dst.distributed_at, u.name AS added_by, dst.notes
     FROM distributions dst
     LEFT JOIN distribution_items di ON di.id = dst.item_id
     LEFT JOIN users u ON u.id = dst.added_by
     WHERE dst.student_id = ? ORDER BY dst.distributed_at DESC'
);
$distStmt->execute([$studentId]);
$distributions = $distStmt->fetchAll();

$historyStmt = $pdo->prepare(
    'SELECT ss.session_date, ss.type, a.status, c.name AS center_name
     FROM attendance a
     JOIN sessions ss ON ss.id = a.session_id
     LEFT JOIN centers c ON c.id = ss.center_id
     WHERE a.student_id = ? ORDER BY ss.session_date DESC LIMIT 20'
);
$historyStmt->execute([$studentId]);
$attendanceHistory = $historyStmt->fetchAll();

list($village, $upazila, $district, $division) = geoLabels($student);
$classUpdates = getClassUpdatesForStudent((int) $student['center_id'], !empty($student['class_id']) ? (int) $student['class_id'] : null, 10);

$place = null; // place among the active students of the same school, last 3 months
if (!isStudent() && hasPermission('performance.view') && $student['status'] === 'Active') {
    $ranked = rankStudents(studentScores(...[...array_slice(performancePeriod('quarter'), 0, 2), (int) $student['center_id']]));
    $place = array_values(array_filter($ranked, fn($row) => (int) $row['id'] === $studentId))[0] ?? null;
}

$pageTitle = $student['name'];
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex bg-emerald-50/40">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="min-w-0 flex-1 p-4 sm:p-6 lg:p-10">
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <a href="<?= appBaseUrl() ?>/modules/students/index.php" class="rounded-full border border-emerald-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700">← <?= t('All students') ?></a>
                <?php if (isStaff()): ?>
                    <a href="<?= appBaseUrl() ?>/modules/reports/report_card.php?id=<?= (int) $student['id'] ?>" class="rounded-full bg-emerald-700 px-4 py-2 text-sm font-semibold text-white"><?= t('🖨️ Report card') ?></a>
                <?php endif; ?>
            </div>

            <?php if ($success !== null): ?>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700"><?= htmlspecialchars(t($success)) ?></div>
            <?php endif; ?>
            <?php if ($error !== null): ?>
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"><?= htmlspecialchars(t($error)) ?></div>
            <?php endif; ?>

            <section class="relative overflow-hidden rounded-2xl bg-emerald-900 shadow-sm">
        <div class="relative z-10 flex flex-wrap items-center gap-6 px-6 py-8 sm:px-8">
            <?php if (!empty($student['photo'])): ?>
                <img src="<?= appBaseUrl() ?>/<?= htmlspecialchars($student['photo']) ?>" alt="<?= htmlspecialchars($student['name']) ?>" class="h-20 w-20 shrink-0 rounded-full object-cover ring-4 ring-white/10">
            <?php else: ?>
                <div class="grid h-20 w-20 shrink-0 place-items-center rounded-full bg-white/15 ring-4 ring-white/10">
                    <i data-lucide="graduation-cap" class="h-9 w-9 text-emerald-100"></i>
                </div>
            <?php endif; ?>
        <div class="min-w-0 flex-1 basis-40">
            <p class="text-xs font-bold text-emerald-300"><?= htmlspecialchars($student['student_id']) ?></p>
            <h1 class="mt-1 truncate text-2xl font-extrabold text-white sm:text-3xl"><?= htmlspecialchars($student['name']) ?></h1>
            <p class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-sm text-emerald-100/80">
                <?php if ($student['class_name']): ?><span class="inline-flex items-center gap-1.5"><i data-lucide="book-open" class="h-4 w-4 text-emerald-300"></i><?= htmlspecialchars(t($student['class_name'])) ?></span><?php endif; ?>
                <span class="inline-flex items-center gap-1.5"><i data-lucide="map-pin" class="h-4 w-4 text-emerald-300"></i><?= htmlspecialchars($student['center_name'] ?: t('No center')) ?></span>
                <span class="inline-flex items-center gap-1.5"><i data-lucide="badge-check" class="h-4 w-4 text-emerald-300"></i><?= htmlspecialchars(t($student['status'])) ?></span>
            </p>
        </div>
        <div class="text-sm text-emerald-100/80 sm:text-right">
            <p><?= htmlspecialchars($village ?: t('No village')) ?></p>
            <p><?= htmlspecialchars($upazila) ?></p>
            <p><?= htmlspecialchars($district) ?> - <?= htmlspecialchars($division) ?></p>
        </div>
    </div>
</section>

            <?php if ($place && $place['rank'] !== null): ?>
                <a href="<?= appBaseUrl() ?>/modules/performance/students.php?center_id=<?= (int) $student['center_id'] ?>" class="flex items-center gap-3 rounded-2xl border border-emerald-100 bg-white p-4 shadow-sm transition hover:border-emerald-400">
                    <span class="grid h-11 min-w-[2.75rem] shrink-0 place-items-center rounded-full bg-amber-400 px-1 text-lg font-bold text-[#022c22]"><?= num($place['rank']) ?></span>
                    <span><b class="block text-slate-900"><?= t('Place %s of %s in the school', num($place['rank']), num(count($ranked))) ?></b><span class="text-sm text-slate-600"><?= t('%s out of 100 in the last 3 months', num(round($place['score']))) ?><?= inRankingGroup($place, 'regular') ? ' · ' . t('Regular') : '' ?></span></span>
                </a>
            <?php endif; ?>

            <section class="grid gap-4 md:grid-cols-3">
                <div class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                    <p class="text-sm text-slate-500"><?= t('Attendance (active year)') ?></p>
                    <p class="mt-2 text-3xl font-semibold text-slate-900"><?= $attendance['rate'] ?>%</p>
                    <p class="mt-1 text-xs text-slate-500"><?= $attendance['present'] ?> / <?= $attendance['total'] ?> <?= t('sessions') ?></p>
                </div>
<?php if (schoolUses('tasks', (int) $student['center_id'])): ?>
                <div class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                    <p class="text-sm text-slate-500"><?= t('Task performance') ?></p>
                    <p class="mt-2 text-3xl font-semibold text-slate-900"><?= $marks['possible'] > 0 ? num($marks['pct']) . '%' : '—' ?></p>
                    <p class="mt-1 text-xs text-slate-500"><?= t('%s of %s marks', num((float) $marks['obtained']), num((float) $marks['possible'])) ?></p>
                </div>
<?php endif; ?>
<?php if (schoolUses('fees', (int) $student['center_id'])): ?>
                <div class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                    <p class="text-sm text-slate-500"><?= t('Fees (active year)') ?></p>
                    <p class="mt-2 text-3xl font-semibold <?= $fees['due'] > 0 ? 'text-amber-700' : 'text-emerald-700' ?>">৳ <?= money($fees['due']) ?></p>
                    <p class="mt-1 text-xs text-slate-500"><?= t('Paid %s of %s', money($fees['paid']), money($fees['billed'])) ?></p>
                </div>
<?php endif; ?>
            </section>

<?php if (schoolUses('homework', (int) $student['center_id']) || schoolUses('tasks', (int) $student['center_id'])): ?>
            <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                <h2 class="text-xl font-semibold text-slate-900"><?= t('Homework and tests') ?></h2>
                <?php if ($marks['tasks'] > 0): ?><p class="text-sm text-slate-600"><?= t('%s of %s tasks done', num($marks['completed']), num($marks['tasks'])) ?></p><?php endif; ?>
                <?php studentTaskList(getStudentTasks($student, 10)); ?>
            </section>
<?php endif; ?>
<?php if (schoolUses('verses', (int) $student['center_id'])): ?>
            <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                <?php $versesKnown = versesByChapter($studentId); ?>
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2"><div><h2 class="text-xl font-semibold text-slate-900"><?= t('Gita verses') ?></h2><p class="text-sm text-slate-600"><?= t('%s of 700 verses known by heart', num(array_sum($versesKnown))) ?></p></div>
                    <?php if (hasPermission('verses.manage')): ?><a href="<?= appBaseUrl() ?>/modules/verses/student.php?id=<?= $studentId ?>" class="inline-flex min-h-[44px] items-center rounded-xl bg-emerald-700 px-4 text-sm font-semibold text-white"><?= t('Mark verses') ?></a><?php endif; ?></div>
                <?php chapterBars($versesKnown, hasPermission('progress.view') ? fn(int $n): string => appBaseUrl() . '/modules/verses/student.php?id=' . $studentId . '&chapter=' . $n : null); ?>
            </section>
<?php endif; ?>

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                    <h2 class="text-xl font-semibold text-slate-900"><?= t('Guardian &amp; profile') ?></h2>
                    <dl class="mt-4 grid grid-cols-2 gap-4 text-sm">
                        <div><dt class="text-slate-500"><?= t('Guardian') ?></dt><dd class="mt-1 font-semibold text-slate-800"><?= htmlspecialchars($student['guardian_name'] ?: '—') ?></dd></div>
                        <div><dt class="text-slate-500"><?= t('Phone') ?></dt><dd class="mt-1 font-semibold text-slate-800"><?= htmlspecialchars($student['guardian_phone'] ?: '—') ?></dd></div>
                        <div><dt class="text-slate-500"><?= t('Date of birth') ?></dt><dd class="mt-1 font-semibold text-slate-800"><?= dateText($student['dob']) ?></dd></div>
                        <div><dt class="text-slate-500"><?= t('Admission date') ?></dt><dd class="mt-1 font-semibold text-slate-800"><?= dateText($student['admission_date']) ?></dd></div>
                        <div><dt class="text-slate-500"><?= t('Gender') ?></dt><dd class="mt-1 font-semibold text-slate-800"><?= htmlspecialchars(t($student['gender'] ?: '—')) ?></dd></div>
                        <div><dt class="text-slate-500"><?= t('Login username') ?></dt><dd class="mt-1 font-semibold text-slate-800"><?= htmlspecialchars($student['login_username'] ?: '—') ?></dd></div>
                    </dl>

                    <?php if (isStaff()): ?>
                        <h3 class="mt-6 text-sm font-semibold text-slate-700"><?= t('Documents') ?></h3>
                        <form class="mt-2 flex flex-wrap items-center gap-2" method="post" enctype="multipart/form-data" action="<?= appBaseUrl() ?>/modules/students/view.php?id=<?= (int) $studentId ?>">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="upload_doc">
                            <input aria-label="<?= t('Documents') ?>" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.webp" class="w-full min-w-0 rounded-xl border border-emerald-200 px-3 py-2 text-sm sm:w-auto">
                            <button class="rounded-full bg-slate-900 px-4 py-2 text-sm font-semibold text-white"><?= t('Upload') ?></button>
                        </form>
                        <?php if (empty($documents)): ?>
                            <p class="mt-3 text-xs text-slate-500"><?= t('No documents uploaded.') ?></p>
                        <?php else: ?>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <?php foreach ($documents as $doc): ?>
                                    <span class="inline-flex items-center gap-2 rounded-full border border-emerald-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700">
                                        <a href="<?= appBaseUrl() ?>/modules/students/document.php?id=<?= (int) $doc['id'] ?>" target="_blank" class="inline-flex min-h-[44px] items-center px-1"><?= t('📎 View') ?></a>
                                        <form method="post" action="<?= appBaseUrl() ?>/modules/students/view.php?id=<?= (int) $studentId ?>" class="inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete_doc">
                                            <input type="hidden" name="doc_id" value="<?= (int) $doc['id'] ?>">
                                            <button class="px-2 text-red-700" aria-label="<?= t('Delete') ?>">✕</button>
                                        </form>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>

                <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                    <h2 class="text-xl font-semibold text-slate-900"><?= t('Items received') ?></h2>
                    <?php if (empty($distributions)): ?>
                        <p class="mt-4 text-sm text-slate-500"><?= t('No distribution items received yet.') ?></p>
                    <?php else: ?>
                        <div class="mt-4 space-y-3">
                            <?php foreach ($distributions as $dist): ?>
                                <div class="rounded-2xl border border-emerald-100 bg-white p-4">
                                    <div class="flex items-center justify-between">
                                        <p class="font-semibold text-slate-800"><?= htmlspecialchars($dist['item_name']) ?> × <?= (int) $dist['quantity'] ?> <?= htmlspecialchars($dist['unit'] ?: '') ?></p>
                                        <span class="text-xs text-slate-500"><?= htmlspecialchars($dist['distributed_at']) ?></span>
                                    </div>
                                    <?php if (!empty($dist['notes'])): ?>
                                        <p class="mt-1 text-xs text-slate-500"><?= htmlspecialchars($dist['notes']) ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

            <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                <h2 class="text-xl font-semibold text-slate-900"><?= t('Class updates') ?></h2>
                <?php if (empty($classUpdates)): ?>
                    <p class="mt-4 text-sm text-slate-500"><?= t('No class updates yet.') ?></p>
                <?php else: ?>
                    <div class="mt-4 space-y-3">
                        <?php foreach ($classUpdates as $update): ?>
                            <div class="rounded-2xl border border-emerald-100 bg-emerald-50/40 p-4">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-full bg-emerald-900 px-2.5 py-0.5 text-xs font-bold text-white"><?= htmlspecialchars(t($update['update_type'])) ?><?= $update['update_type'] === 'Custom' && !empty($update['custom_label']) ? ': ' . htmlspecialchars($update['custom_label']) : '' ?></span>
                                    <span class="text-xs text-slate-500"><?= htmlspecialchars(dateText($update['created_at'])) ?> · <?= htmlspecialchars($update['teacher_name'] ?: t('Teacher')) ?><?= $update['class_name'] ? ' · ' . htmlspecialchars(t($update['class_name'])) : '' ?></span>
                                </div>
                                <h3 class="mt-2 text-sm font-bold text-slate-900"><?= htmlspecialchars($update['title']) ?></h3>
                                <?php if (!empty($update['body'])): ?>
                                    <p class="mt-1 whitespace-pre-line text-sm leading-relaxed text-slate-600"><?= htmlspecialchars($update['body']) ?></p>
                                <?php endif; ?>
                                <?php if (!empty($update['photo'])): ?>
                                    <img src="<?= appBaseUrl() ?>/<?= htmlspecialchars($update['photo']) ?>" alt="" class="mt-3 h-40 w-full rounded-xl border border-emerald-100 object-cover">
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                <h2 class="text-xl font-semibold text-slate-900"><?= t('Attendance history') ?></h2>
                <?php if (empty($attendanceHistory)): ?>
                    <p class="mt-4 text-sm text-slate-500"><?= t('No attendance recorded yet.') ?></p>
                <?php else: ?>
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="text-xs text-slate-500 border-b border-emerald-100">
                                    <th class="px-3 py-3"><?= t('Date') ?></th>
                                    <th class="px-3 py-3"><?= t('Day') ?></th>
                                    <th class="px-3 py-3"><?= t('Center') ?></th>
                                    <th class="px-3 py-3"><?= t('Status') ?></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($attendanceHistory as $row): ?>
                                    <tr class="bg-white">
                                        <td class="px-3 py-3 text-slate-700"><?= dateText($row['session_date']) ?></td>
                                        <td class="px-3 py-3 text-slate-600"><?= t(date('l', strtotime($row['session_date']))) ?></td>
                                        <td class="px-3 py-3 text-slate-600"><?= htmlspecialchars($row['center_name']) ?></td>
                                        <td class="px-3 py-3">
                                            <span class="rounded-full <?= $row['status'] === 'Present' ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' ?> px-2.5 py-0.5 text-xs font-medium"><?= htmlspecialchars(t($row['status'])) ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
