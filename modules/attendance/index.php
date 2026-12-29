<?php
/** Classes by date: a month calendar of one school; a tap on a date opens everything about that class. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/attendance_db.php';

requirePermission('attendance.view');
requirePostPermission('attendance.manage');
$canManage = hasPermission('attendance.manage');
$url = appBaseUrl() . '/modules/attendance/index.php';
$lastDate = date('Y-m-d', strtotime('+7 days')); // a class can be opened up to a week early

[$success, $error] = handlePost(function (string $action) use ($lastDate): string {
    if ($action === 'delete') {
        $id = (int) ($_POST['session_id'] ?? 0);
        if (!getSessionById($id)) {
            throw new RuntimeException('You do not have permission to do this.');
        }
        deleteSession($id);
        logActivity('Deleted attendance session #' . $id, 'attendance');
        return 'Session deleted.';
    }
    $centerId = (int) ($_POST['center_id'] ?? 0);
    $date = postText('session_date', 10);
    if ($centerId <= 0 || !isValidDateString($date)) {
        throw new RuntimeException('Center and session date are required.');
    }
    if (!centerInScope($centerId)) {
        throw new RuntimeException('You can only create sessions at your own center.');
    }
    if ($date > $lastDate) {
        throw new RuntimeException('The class date is too far in the future.');
    }
    $id = findSession($centerId, $date);
    if (!$id) {
        $id = createSession(['center_id' => $centerId, 'year_id' => activeYearId(), 'teacher_id' => (int) $_SESSION['user_id'], 'session_date' => $date, 'notes' => null]);
        logActivity('Created attendance session on ' . $date, 'attendance');
    }
    header('Location: ' . appBaseUrl() . '/modules/attendance/mark.php?id=' . $id);
    exit;
});

$centers = getScopedCenters();
$byId = array_column($centers, null, 'id');
$centerId = count($centers) === 1 ? (int) $centers[0]['id'] : (int) ($_GET['center_id'] ?? 0);
$center = $byId[$centerId] ?? null;
$centerId = $center ? $centerId : 0;
$month = is_string($_GET['month'] ?? null) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $_GET['month']) ? $_GET['month'] : date('Y-m');
$from = $month . '-01';
$to = date('Y-m-t', strtotime($from));
$sessions = getSessions(['center_id' => $centerId, 'from' => $from, 'to' => $to]);
$days = $center ? classDays($center['class_day']) : [];
$link = fn(string $to): string => $url . '?' . e(http_build_query(array_filter(['center_id' => count($centers) > 1 ? $centerId : 0, 'month' => $to])));

$held = []; // date => session
foreach ($center ? $sessions : [] as $session) {
    $held[$session['session_date']] = $session;
}

pageStart(t('Attendance'));
alerts($success, $error);
if (!$centers) {
    echo '<p class="' . UI_CARD . ' text-sm text-slate-600">' . t('Your account is not linked to a school yet. Please contact your organization.') . '</p>';
    pageEnd();
    return;
}
?>
<?php if (count($centers) > 1): ?>
    <form method="get" action="<?= $url ?>" class="max-w-md"><input type="hidden" name="month" value="<?= $month ?>"><label class="block text-sm font-medium"><?= t('School') ?><select name="center_id" onchange="this.form.submit()" class="mt-1 <?= UI_INPUT ?>"><?= options($centers, $centerId ?: null, t('All schools')) ?></select></label></form>
<?php endif; ?>

<?php if ($canManage): ?>
    <form method="post" action="<?= $url ?>" class="<?= UI_CARD ?>">
        <?= csrfField() ?><input type="hidden" name="action" value="create">
        <div class="flex flex-wrap items-end gap-3">
            <?php if ($center): ?><input type="hidden" name="center_id" value="<?= $centerId ?>"><?php else: ?><label class="min-w-0 flex-1 basis-56 text-sm font-medium"><?= t('School *') ?><select name="center_id" required class="mt-1 <?= UI_INPUT ?>"><?= options($centers, null, t('Select')) ?></select></label><?php endif; ?>
            <label class="min-w-0 flex-1 basis-44 text-sm font-medium"><?= t('Date of the class') ?><input type="date" name="session_date" required max="<?= $lastDate ?>" value="<?= date('Y-m-d') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
            <button class="w-full sm:w-auto <?= UI_BTN ?>"><i data-lucide="calendar-check" class="h-5 w-5"></i><?= t('Open the class') ?></button>
        </div>
        <?php if ($center): ?><p class="mt-3 text-sm text-slate-600"><?= t('Class days: %s', classDaysText($center['class_day'])) ?><?= $center['class_time'] ? ' · ' . e($center['class_time']) : '' ?>
            <?php if (isTeacher() || hasPermission('centers.manage')): ?><a href="<?= appBaseUrl() ?>/modules/centers/options.php?id=<?= $centerId ?>#days" class="ml-1 inline-flex min-h-[32px] items-center font-semibold text-emerald-800 underline"><?= t('Change') ?></a><?php endif; ?></p><?php endif; ?>
    </form>
<?php endif; ?>

<section class="<?= UI_CARD ?>">
    <div class="flex items-center justify-between gap-2">
        <a href="<?= $link(date('Y-m', strtotime($from . ' -1 month'))) ?>" class="<?= UI_BTN_LIGHT ?>" aria-label="<?= t('Previous month') ?>"><i data-lucide="chevron-left" class="h-5 w-5"></i></a>
        <h2 class="text-center text-lg font-bold text-slate-900"><?= monthText($month) ?></h2>
        <a href="<?= $link(date('Y-m', strtotime($from . ' +1 month'))) ?>" class="<?= UI_BTN_LIGHT ?>" aria-label="<?= t('Next month') ?>"><i data-lucide="chevron-right" class="h-5 w-5"></i></a>
    </div>
    <?php if ($center): ?>
        <form method="post" action="<?= $url ?>" class="mt-4">
            <?= csrfField() ?><input type="hidden" name="action" value="create"><input type="hidden" name="center_id" value="<?= $centerId ?>">
            <div class="grid grid-cols-7 gap-1 text-center sm:gap-2">
                <?php foreach (WEEK_DAYS as $day): ?><span class="pb-1 text-xs font-bold <?= in_array($day, $days, true) ? 'text-emerald-800' : 'text-slate-500' ?>"><?= t(substr($day, 0, 3)) ?></span><?php endforeach; ?>
                <?php for ($i = array_search(date('l', strtotime($from)), WEEK_DAYS, true); $i > 0; $i--): ?><span></span><?php endfor; ?>
                <?php for ($n = 1; $n <= (int) date('t', strtotime($from)); $n++): ?>
                    <?php
                    $date = sprintf('%s-%02d', $month, $n);
                    $isClassDay = in_array(date('l', strtotime($date)), $days, true);
                    $session = $held[$date] ?? null;
                    $cell = 'flex min-h-[52px] w-full flex-col items-center justify-center rounded-xl text-sm font-bold ' . ($date === date('Y-m-d') ? 'ring-2 ring-amber-400 ' : '');
                    ?>
                    <?php if ($session): ?>
                        <a href="<?= appBaseUrl() ?>/modules/attendance/mark.php?id=<?= (int) $session['id'] ?>" class="<?= $cell ?>bg-emerald-700 text-white hover:bg-emerald-800" aria-label="<?= e(dayText($date) . ', ' . t('%s of %s present', num($session['present_count']), num($session['marked_count']))) ?>"><?= num($n) ?><span class="text-xs font-semibold"><?= $session['marked_count'] > 0 ? num($session['present_count']) . '/' . num($session['marked_count']) : '…' ?></span></a>
                    <?php elseif ($canManage && $date <= $lastDate): ?>
                        <button name="session_date" value="<?= $date ?>" <?= $isClassDay ? '' : 'onclick="return confirm(' . tj('This is not one of the class days. Open a class on this date?') . ');"' ?> class="<?= $cell ?><?= $isClassDay ? 'border-2 border-dashed border-emerald-700 text-emerald-800 hover:bg-emerald-50' : 'text-slate-600 hover:bg-emerald-50' ?>" aria-label="<?= e(dayText($date)) ?>"><?= num($n) ?></button>
                    <?php else: ?>
                        <span class="<?= $cell ?><?= $isClassDay ? 'border border-emerald-200 text-emerald-800' : 'text-slate-500' ?>"><?= num($n) ?></span>
                    <?php endif; ?>
                <?php endfor; ?>
            </div>
        </form>
        <p class="mt-4 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600"><span class="inline-flex items-center gap-1.5"><span class="h-3.5 w-3.5 rounded bg-emerald-700"></span><?= t('Class held') ?></span><span class="inline-flex items-center gap-1.5"><span class="h-3.5 w-3.5 rounded border-2 border-dashed border-emerald-700"></span><?= t('Class day, nothing written yet') ?></span></p>
    <?php endif; ?>

    <h3 class="mt-5 font-bold text-slate-900"><?= t('Classes of this month') ?> (<?= num(count($sessions)) ?>)</h3>
    <?php if (!$sessions): ?><p class="mt-2 text-sm text-slate-500"><?= t('No class in this month.') ?></p><?php endif; ?>
    <ul class="mt-1 divide-y divide-slate-100">
        <?php foreach ($sessions as $session): ?>
            <li class="flex items-center gap-3 py-2.5">
                <a href="<?= appBaseUrl() ?>/modules/attendance/mark.php?id=<?= (int) $session['id'] ?>" class="min-w-0 flex-1 rounded-lg hover:bg-emerald-50"><b class="block text-slate-900"><?= e(dayText($session['session_date'])) ?></b>
                    <span class="block truncate text-sm text-slate-600"><?= e(implode(' · ', array_filter([$center ? '' : $session['center_name'], $session['marked_count'] > 0 ? t('%s of %s present', num($session['present_count']), num($session['marked_count'])) : t('Not marked'), $session['notes']]))) ?></span></a>
                <?php if ($canManage): ?><form method="post" action="<?= $url ?>" onsubmit="return confirm(<?= tj('Delete this session and its attendance?') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="session_id" value="<?= (int) $session['id'] ?>"><button class="<?= UI_BTN_DANGER ?>" aria-label="<?= t('Delete') ?>"><i data-lucide="trash-2" class="h-4 w-4"></i></button></form><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php pageEnd(); ?>
