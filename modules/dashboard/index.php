<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/../students/student_db.php';
require_once __DIR__ . '/../updates/updates_db.php';
require_once __DIR__ . '/../offerings/offering_db.php';
require_once __DIR__ . '/../fees/fee_db.php';
require_once __DIR__ . '/../users/user_db.php';
require_once __DIR__ . '/../../includes/verses.php';
require_once __DIR__ . '/../chat/chat_db.php';
require_once __DIR__ . '/../tasks/task_db.php';

requireAuth();
$pdo = getDbConnection();
$user = currentUser();
$yearId = activeYearId();
$base = appBaseUrl();
$announcement = setting('announcement');

$student = isStudent() ? getStudentByUserId((int) $user['id']) : null;
if (isStudent()) {
    $updates = $student ? getClassUpdatesForStudent((int) $student['center_id'], (int) $student['class_id'] ?: null, 5) : [];
    $intro = t('Here is how your studies are going this year.');
} else {
    $updates = hasPermission('updates.view') ? getClassUpdates(4) : [];
    $scope = centerScopeSql('c.id');
    $count = $pdo->query("SELECT COUNT(*) AS schools, SUM(is_active) AS running FROM centers c WHERE $scope")->fetch();
    $students = (int) $pdo->query("SELECT COUNT(*) FROM students s WHERE s.status = 'Active' AND " . getStudentScopeFilter('s'))->fetchColumn();
    $recent = $pdo->query("SELECT r.*, COUNT(a.id) AS total, COALESCE(SUM(a.status = 'Present'), 0) AS present
        FROM (SELECT ss.id, ss.session_date, c.name AS center_name FROM sessions ss JOIN centers c ON c.id = ss.center_id
              WHERE $scope ORDER BY ss.session_date DESC, ss.id DESC LIMIT 6) r
        LEFT JOIN attendance a ON a.session_id = r.id
        GROUP BY r.id, r.session_date, r.center_name ORDER BY r.session_date DESC, r.id DESC")->fetchAll();
    $intro = isTeacher() ? t('Your Gita school at a glance.') : t('Here is the latest from your schools.');
}

pageStart(t('Hello, %s', $user['name']), t($_SESSION['role_name'] ?? ''), $intro);
?>
<?php if ($announcement !== ''): ?>
    <div class="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-amber-900"><i data-lucide="megaphone" class="mt-0.5 h-5 w-5 shrink-0"></i><p class="whitespace-pre-line text-sm"><?= e($announcement) ?></p></div>
<?php endif; ?>

<?php if (canChat() && ($unread = chatUnread())): ?>
    <a href="<?= $base ?>/modules/chat/index.php" class="flex min-h-[56px] items-center gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 font-bold text-emerald-900"><i data-lucide="messages-square" class="h-5 w-5 shrink-0"></i><?= t('%s new messages', num($unread)) ?></a>
<?php endif; ?>
<?php if (isStudent() && !$student): ?>
    <section class="<?= UI_CARD ?>"><p class="text-sm text-slate-700"><?= t('Your account is not linked to a student yet. Please ask your teacher.') ?></p></section>
<?php elseif ($student): ?>
    <?php
    $attendance = getStudentAttendanceSummary((int) $student['id'], $yearId);
    $marks = getStudentMarksSummary((int) $student['id'], $yearId);
    $fees = getStudentFeeSummary((int) $student['id'], $yearId);
    ?>
    <?php $verses = array_sum(versesByChapter((int) $student['id'])); ?>
    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <?php if (schoolUses('verses')) statCard(t('Gita verses'), num($verses), 'scroll-text', t('%s of 700 verses known by heart', num($verses))); ?>
        <?php statCard(t('Attendance'), num($attendance['rate']) . '%', 'calendar-check', t('%s of %s classes', num($attendance['present']), num($attendance['total']))); ?>
        <?php if (schoolUses('tasks')) statCard(t('Marks'), $marks['possible'] > 0 ? num($marks['pct']) . '%' : '—', 'star', t('%s of %s marks', num((float) $marks['obtained']), num((float) $marks['possible']))); ?>
        <?php if (schoolUses('fees')) statCard(t('Fees due'), '৳ ' . money($fees['due']), 'wallet', t('Paid ৳ %s', money($fees['paid']))); ?>
    </section>
    <section class="<?= UI_CARD ?>">
        <p class="text-sm text-slate-600"><?= e(implode(' · ', array_filter([$student['center_name'], t($student['class_name'])]))) ?></p>
        <div class="mt-3 flex flex-wrap gap-2"><a href="<?= $base ?>/modules/students/progress.php" class="<?= UI_BTN ?>"><?= t('My progress') ?></a><a href="<?= $base ?>/modules/students/view.php" class="<?= UI_BTN_LIGHT ?>"><?= t('My profile') ?></a></div>
    </section>
    <?php if (usedTaskKinds()): ?><section class="<?= UI_CARD ?>"><h2 class="text-lg font-bold text-slate-900"><?= t('Homework and tests') ?></h2><?php studentTaskList(getStudentTasks($student, 5)); ?></section><?php endif; ?>
<?php else: ?>
    <?php if (isTeacher() && empty($user['center_id'])): ?>
        <section class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"><?= t('Your account is not linked to a school yet. Please contact your organization.') ?></section>
    <?php elseif (isTeacher() && hasPermission('attendance.manage')): ?>
        <form method="post" action="<?= $base ?>/modules/attendance/index.php" class="<?= UI_CARD ?> flex flex-wrap items-center justify-between gap-3">
            <?= csrfField() ?><input type="hidden" name="action" value="create"><input type="hidden" name="center_id" value="<?= (int) $user['center_id'] ?>">
            <input type="hidden" name="session_date" value="<?= date('Y-m-d') ?>">
            <?php $classDay = (string) $pdo->query('SELECT class_day FROM centers WHERE id = ' . (int) $user['center_id'])->fetchColumn(); $isToday = nextClassDate($classDay) === date('Y-m-d'); ?>
            <div><h2 class="text-lg font-bold text-slate-900"><?= $isToday ? t('Today is a class day') : t('Class today?') ?></h2><p class="text-sm text-slate-600"><?= e(dayText(date('Y-m-d'))) ?><br><?= t('Next class: %s', e(dayText(nextClassDate($classDay, true)))) ?></p></div>
            <span class="flex w-full flex-wrap gap-2 sm:w-auto"><a href="<?= $base ?>/modules/attendance/index.php" class="<?= UI_BTN_LIGHT ?> flex-1"><i data-lucide="calendar-days" class="h-5 w-5"></i><?= t('Another date') ?></a>
            <button class="<?= UI_BTN ?> flex-1"><i data-lucide="calendar-check" class="h-5 w-5"></i><?= t('Take attendance') ?></button></span>
        </form>
    <?php endif; ?>

    <div class="flex flex-wrap gap-2">
        <?php foreach ([
            [hasPermission('attendance.manage'), 'modules/attendance/offline.php', 'calendar-check', 'Attendance without internet'],
            [hasPermission('verses.manage') && schoolUses('verses'), 'modules/verses/index.php', 'scroll-text', 'Gita verses'],
            [hasPermission('donations.view') && (schoolUses('donations') || schoolUses('expenses')), 'modules/finance/index.php', 'landmark', 'Income & spending'],
            [hasPermission('tasks.manage') && usedTaskKinds(), 'modules/tasks/index.php', 'clipboard-list', 'Homework and tests'],
            [hasPermission('performance.view'), 'modules/performance/students.php', 'trophy', 'Student ranking'],
        ] as [$show, $path, $icon, $label]): if ($show): ?><a href="<?= $base ?>/<?= $path ?>" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="<?= $icon ?>" class="h-4 w-4"></i><?= t($label) ?></a><?php endif; endforeach; ?>
    </div>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <?php
        if (!isTeacher()) {
            statCard(t('Gita schools'), num($count['schools']), 'school', t('%s running now', num((int) $count['running'])));
        }
        statCard(t('Students'), num($students), 'users');
        if (hasPermission('progress.view') && schoolUses('verses')) {
            statCard(t('Verses known'), num((int) $pdo->query('SELECT COUNT(*) FROM student_verses sv JOIN students s ON s.id = sv.student_id WHERE ' . getStudentScopeFilter('s'))->fetchColumn()), 'scroll-text');
        }
        if (hasPermission('fees.view') && schoolUses('fees')) {
            $feeTotals = feeStats($yearId);
            statCard(t('Fees collected'), '৳ ' . money($feeTotals['collected']), 'wallet', $feeTotals['due'] > 0 ? t('Due ৳ %s', money($feeTotals['due'])) : '');
        }
        if (hasPermission('offerings.view') && (schoolUses('pranami') || schoolUses('rice'))) {
            $gifts = offeringTotals($yearId);
            statCard(t('Pranami'), '৳ ' . money($gifts['money']), 'hand-coins', $gifts['rice'] > 0 ? t('Rice %s kg', num((float) $gifts['rice'], 1)) : '');
        }
        ?>
    </section>

    <?php if (isAdmin()): ?>
        <?php
        $steps = [
            [t('Add an organization'), 'modules/organizations/index.php', (int) $pdo->query('SELECT COUNT(*) FROM organizations')->fetchColumn() > 0],
            [t('Add a Gita school'), 'modules/centers/index.php', (int) $count['schools'] > 0],
            [t('Create an account for the teacher'), 'modules/users/index.php', (int) $pdo->query('SELECT COUNT(*) FROM users WHERE role_id = ' . ROLE_TEACHER)->fetchColumn() > 0],
            [t('Add students'), 'modules/students/index.php?add=1', $students > 0],
        ];
        ?>
        <?php $requests = pendingRequests(5); require __DIR__ . '/../users/pending_list.php'; ?>
        <?php if (in_array(false, array_column($steps, 2), true)): ?>
            <section class="<?= UI_CARD ?>">
                <h2 class="text-lg font-bold text-slate-900"><?= t('Getting started') ?></h2>
                <ol class="mt-3 space-y-1">
                    <?php foreach ($steps as $i => [$label, $path, $done]): ?><li><a href="<?= $base ?>/<?= $path ?>" class="flex min-h-[44px] items-center gap-3 rounded-lg px-2 text-sm font-semibold hover:bg-emerald-50 <?= $done ? 'text-slate-500' : 'text-emerald-900' ?>"><span class="grid h-7 w-7 place-items-center rounded-full <?= $done ? 'bg-emerald-700 text-white' : 'bg-emerald-100' ?>"><?= $done ? '✓' : num($i + 1) ?></span><?= e($label) ?></a></li><?php endforeach; ?>
                </ol>
            </section>
        <?php endif; ?>
        <a href="<?= $base ?>/admin/map.php" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="map" class="h-4 w-4"></i><?= t('Map of Bangladesh') ?></a>
    <?php endif; ?>

    <div class="grid gap-5 lg:grid-cols-2">
        <section class="<?= UI_CARD ?>">
            <h2 class="text-lg font-bold text-slate-900"><?= t('Latest classes') ?></h2>
            <?php if (!$recent): ?><p class="mt-3 text-sm text-slate-500"><?= t('No class has been held yet.') ?></p><?php endif; ?>
            <ul class="mt-3 space-y-3">
                <?php foreach ($recent as $row): ?>
                    <?php $rate = $row['total'] > 0 ? round($row['present'] / $row['total'] * 100) : 0; ?>
                    <li><a href="<?= $base ?>/modules/attendance/mark.php?id=<?= (int) $row['id'] ?>" class="block rounded-lg p-1 hover:bg-emerald-50">
                        <span class="flex justify-between gap-3 text-sm"><span class="min-w-0 truncate"><b><?= dateText($row['session_date']) ?></b><?= isTeacher() ? '' : ' · ' . e($row['center_name']) ?></span><span class="shrink-0 font-semibold"><?= $row['total'] > 0 ? t('%s of %s present', num($row['present']), num($row['total'])) : t('Not marked') ?></span></span>
                        <span class="mt-1.5 block h-2 rounded bg-slate-100"><span class="block h-2 rounded bg-emerald-600" style="width:<?= $rate ?>%"></span></span>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php if (hasPermission('inspections.view')): ?>
            <?php $open = $pdo->query("SELECT i.action_needed, i.visited_on, c.name FROM inspections i JOIN centers c ON c.id = i.center_id WHERE i.status = 'Open' AND $scope ORDER BY i.visited_on LIMIT 5")->fetchAll(); ?>
            <section class="<?= UI_CARD ?>">
                <h2 class="text-lg font-bold text-slate-900"><?= t('Work left from inspections') ?></h2>
                <?php if (!$open): ?><p class="mt-3 text-sm text-slate-500"><?= t('Nothing to fix right now.') ?></p><?php endif; ?>
                <ul class="mt-3 space-y-3 text-sm"><?php foreach ($open as $row): ?><li><b class="text-slate-900"><?= e($row['name']) ?></b> <span class="text-slate-500"><?= dateText($row['visited_on']) ?></span><br><?= e($row['action_needed']) ?></li><?php endforeach; ?></ul>
                <a href="<?= $base ?>/modules/inspections/index.php" class="mt-4 <?= UI_BTN_LIGHT ?>"><?= t('All inspections') ?></a>
            </section>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php $rulesOf = isTeacher() ? (int) $user['center_id'] : (int) ($student['center_id'] ?? 0); ?>
<?php if ($rulesOf && ($rules = schoolRules($rulesOf)) !== ''): ?>
    <section class="<?= UI_CARD ?>"><h2 class="text-lg font-bold text-slate-900"><?= t('Rules of our school') ?></h2><p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-700"><?= e($rules) ?></p></section>
<?php endif; ?>
<?php if ($updates): ?>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Class updates') ?></h2>
        <div class="mt-3 space-y-4"><?php foreach ($updates as $update): ?><article><p class="text-xs text-slate-500"><?= dateText($update['created_at']) ?> · <?= e($update['teacher_name'] ?: t('Teacher')) ?></p><h3 class="font-bold text-slate-900"><?= e($update['title']) ?></h3><?php if ($update['body']): ?><p class="line-clamp-3 whitespace-pre-line text-sm text-slate-600"><?= e($update['body']) ?></p><?php endif; ?></article><?php endforeach; ?></div>
    </section>
<?php endif; ?>
<?php pageEnd(); ?>
