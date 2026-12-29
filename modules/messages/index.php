<?php
/**
 * Ready-made messages for guardians. Each button opens WhatsApp or the SMS app of
 * the phone with the text filled in; the teacher presses send, so no gateway is needed.
 */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/../attendance/attendance_db.php';
require_once __DIR__ . '/../students/student_db.php';

requirePermission('messages.send');
requirePermission('students.view');
$pdo = getDbConnection();
$centers = getScopedCenters();
$session = isset($_GET['session_id']) ? getSessionById((int) $_GET['session_id']) : null;
$centerId = $session ? (int) $session['center_id'] : (int) ($_GET['center_id'] ?? (count($centers) === 1 ? $centers[0]['id'] : 0));
$centerId = centerInScope($centerId) ? $centerId : 0;
if (!$session && $centerId) {
    $stmt = $pdo->prepare('SELECT ss.* FROM sessions ss WHERE ss.center_id = ? AND EXISTS (SELECT 1 FROM attendance a WHERE a.session_id = ss.id) ORDER BY ss.session_date DESC, ss.id DESC LIMIT 1');
    $stmt->execute([$centerId]);
    $session = $stmt->fetch() ?: null;
}
$school = $centerId ? (array_column($centers, 'name', 'id')[$centerId] ?? '') : '';

$nextDay = t(date('l', strtotime(nextClassDate(array_column($centers, 'class_day', 'id')[$centerId] ?? null, true))));
$kinds = [
    'absent' => ['Absent children', tr('নমস্কার। {নাম} {তারিখ} তারিখে গীতা স্কুলে আসেনি। সে কি ভালো আছে? আগামী ক্লাসে পাঠানোর অনুরোধ রইল। — {স্কুল}', 'Namaskar. {name} did not come to the Gita school on {date}. Is everything well? Please send them to the next class. — {school}')],
    'progress' => ['Progress', tr('নমস্কার। {নাম} এ বছর {মোট}টি ক্লাসের মধ্যে {উপস্থিত}টিতে এসেছে এবং গীতার {শ্লোক}টি শ্লোক মুখস্থ করেছে। — {স্কুল}', 'Namaskar. This year {name} came to {present} of {total} classes and knows {verses} verses of the Gita by heart. — {school}')],
    'notice' => ['Notice for everyone', tr('নমস্কার। আগামী ' . $nextDay . ' গীতা স্কুলের ক্লাস হবে। {নাম}-কে পাঠানোর অনুরোধ রইল। — {স্কুল}', 'Namaskar. The Gita school will be held next ' . $nextDay . '. Please send {name}. — {school}')],
];
$kind = isset($kinds[$_GET['kind'] ?? '']) ? $_GET['kind'] : 'absent';
$fields = tr('নাম তারিখ স্কুল মোট উপস্থিত শ্লোক', 'name date school total present verses');

$students = $centerId ? getCenterStudents($centerId) : [];
if ($kind === 'absent') {
    $marks = $session ? getAttendanceForSession((int) $session['id']) : [];
    $students = array_filter($students, fn($s) => ($marks[(int) $s['id']] ?? '') === 'Absent');
}
$summary = [];
if ($kind === 'progress' && $students) {
    $stmt = $pdo->prepare("SELECT s.id, (SELECT COUNT(*) FROM student_verses sv WHERE sv.student_id = s.id) AS verses,
            SUM(a.status = 'Present') AS present, COUNT(a.id) AS total
        FROM students s LEFT JOIN attendance a ON a.student_id = s.id AND a.session_id IN (SELECT id FROM sessions WHERE center_id = ? AND year_id = ?)
        WHERE s.center_id = ? GROUP BY s.id");
    $stmt->execute([$centerId, activeYearId(), $centerId]);
    $summary = $stmt->fetchAll(PDO::FETCH_UNIQUE);
}
$dateLabel = $session ? dateText($session['session_date']) : '';
$link = fn(string $to): string => '?' . e(http_build_query(array_filter(['kind' => $to, 'center_id' => $centerId, 'session_id' => $session['id'] ?? null])));

pageStart(t('News to guardians'), t('Daily work'), t('Choose a message, then press WhatsApp or SMS beside a name. It opens on your phone with the text ready.'), 'max-w-4xl');
?>
<?php if (count($centers) > 1): ?>
    <form method="get"><input type="hidden" name="kind" value="<?= $kind ?>"><label class="block text-sm font-medium sm:w-72"><?= t('School') ?><select name="center_id" onchange="this.form.submit()" class="mt-1 <?= UI_INPUT ?>"><?= options($centers, $centerId ?: null, t('Select')) ?></select></label></form>
<?php endif; ?>
<div class="flex flex-wrap gap-2"><?php foreach ($kinds as $key => [$label]): ?><a href="<?= $link($key) ?>" <?= $key === $kind ? 'aria-current="true"' : '' ?> class="<?= $key === $kind ? UI_BTN : UI_BTN_LIGHT ?>"><?= t($label) ?></a><?php endforeach; ?></div>
<?php if (!$centerId): ?>
    <p class="<?= UI_CARD ?> text-sm text-slate-600"><?= t('Choose a school first.') ?></p>
<?php else: ?>
    <section class="<?= UI_CARD ?>">
        <label class="block text-sm font-bold text-slate-900"><?= t('Message') ?><textarea id="message-text" rows="4" class="mt-2 font-normal <?= UI_INPUT ?>"><?= e($kinds[$kind][1]) ?></textarea></label>
        <p class="mt-2 text-sm text-slate-600"><?= t('You can change it. Words in { } are filled in for each child: %s', '{' . implode('} {', explode(' ', $fields)) . '}') ?></p>
    </section>
    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= $kind === 'absent' ? ($session ? t('Absent on %s', $dateLabel) : t('Absent children')) : t('Students') ?> (<?= num(count($students)) ?>)</h2>
        <?php if (!$students): ?><p class="mt-3 text-sm text-slate-500"><?= $kind === 'absent' && $session ? t('Everyone came to the last class.') : t('No students found.') ?></p><?php endif; ?>
        <ul class="mt-2 divide-y divide-slate-100">
            <?php foreach ($students as $student): ?>
                <?php
                $mobile = mobileNumber($student['guardian_phone']);
                $row = $summary[$student['id']] ?? ['verses' => 0, 'present' => 0, 'total' => 0];
                $values = array_combine(explode(' ', $fields), [$student['name'], $dateLabel, $school, num((int) $row['total']), num((int) $row['present']), num((int) $row['verses'])]);
                ?>
                <li class="flex flex-wrap items-center gap-3 py-3">
                    <span class="min-w-0 flex-1 basis-44"><b class="block text-slate-900"><?= e($student['name']) ?></b><span class="text-sm text-slate-600"><?= e(implode(' · ', array_filter([$student['guardian_name'], $student['guardian_phone'] ?: t('No phone number')]))) ?></span></span>
                    <?php if ($mobile): ?>
                        <span class="flex gap-2" data-message-to="<?= $mobile ?>" data-values="<?= e(json_encode($values, JSON_UNESCAPED_UNICODE)) ?>">
                            <a data-via="whatsapp" href="https://wa.me/<?= $mobile ?>" target="_blank" rel="noopener" class="<?= UI_BTN ?>"><i data-lucide="message-circle" class="h-4 w-4"></i>WhatsApp</a>
                            <a data-via="sms" href="sms:+<?= $mobile ?>" class="<?= UI_BTN_LIGHT ?>">SMS</a>
                        </span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <script>
    (function () {
        var box = document.getElementById('message-text');
        function fill() {
            document.querySelectorAll('[data-message-to]').forEach(function (item) {
                var values = JSON.parse(item.getAttribute('data-values')), to = item.getAttribute('data-message-to');
                var text = encodeURIComponent(box.value.replace(/\{([^{}]+)\}/g, function (all, key) { return key in values ? values[key] : all; }));
                item.querySelector('[data-via="whatsapp"]').href = 'https://wa.me/' + to + '?text=' + text;
                // iPhones want "&" before the text, every other phone "?".
                item.querySelector('[data-via="sms"]').href = 'sms:+' + to + (/iPhone|iPad/.test(navigator.userAgent) ? '&' : '?') + 'body=' + text;
            });
        }
        box.addEventListener('input', fill);
        fill();
        document.querySelectorAll('[data-via]').forEach(function (link) {
            link.addEventListener('click', function () { link.closest('li').classList.add('opacity-60'); });
        });
    })();
    </script>
<?php endif; ?>
<?php pageEnd(); ?>
