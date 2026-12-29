<?php
/** Bangladesh by division: how many Gita schools, students and teachers. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ui.php';

requireRole(ROLE_ADMIN);
$pdo = getDbConnection();

$counts = "COUNT(DISTINCT c.id) AS schools,
    COUNT(DISTINCT IF(c.is_active = 1, c.id, NULL)) AS running,
    COALESCE(SUM((SELECT COUNT(*) FROM students s WHERE s.center_id = c.id AND s.status = 'Active')), 0) AS students,
    COALESCE(SUM((SELECT COUNT(*) FROM users u WHERE u.center_id = c.id AND u.role_id = " . ROLE_TEACHER . ' AND u.is_active = 1)), 0) AS teachers';
$places = 'LEFT JOIN upazilas up ON up.district_id = d.id LEFT JOIN villages v ON v.upazila_id = up.id LEFT JOIN centers c ON c.village_id = v.id';

$divisions = $pdo->query("SELECT dv.id, dv.code, dv.name, dv.name_en, $counts FROM divisions dv LEFT JOIN districts d ON d.division_id = dv.id $places GROUP BY dv.id, dv.code, dv.name, dv.name_en ORDER BY schools DESC, dv.name")->fetchAll();
$byCode = array_column($divisions, null, 'code');
$noPlace = (int) $pdo->query('SELECT COUNT(*) FROM centers WHERE village_id IS NULL')->fetchColumn();

$selected = null;
foreach ($divisions as $row) {
    if ((int) $row['id'] === (int) ($_GET['division_id'] ?? 0)) {
        $selected = $row;
    }
}
$districts = [];
$schools = [];
if ($selected) {
    $districts = $pdo->query("SELECT d.id, d.name, $counts FROM districts d $places WHERE d.division_id = " . (int) $selected['id'] . ' GROUP BY d.id, d.name ORDER BY schools DESC, d.name')->fetchAll();
    $schools = $pdo->query('SELECT c.id, c.name, c.para, v.name AS village, up.name AS upazila, d.name AS district, o.name AS organization
        FROM centers c JOIN villages v ON v.id = c.village_id JOIN upazilas up ON up.id = v.upazila_id JOIN districts d ON d.id = up.district_id
        LEFT JOIN organizations o ON o.id = c.organization_id WHERE d.division_id = ' . (int) $selected['id'] . ' ORDER BY d.name, up.name, c.name LIMIT 300')->fetchAll();
}

$map = require __DIR__ . '/../data/bd_map.php';
$max = max(1, ...array_map(fn($r) => (int) $r['schools'], $divisions ?: [['schools' => 1]]));
$ramp = ['#c8ecd9', '#8fd6b4', '#4fb286', '#1d8a60', '#06573b'];
$shade = fn(int $n): string => $n === 0 ? '#e7ebe9' : $ramp[min(4, (int) floor(($n - 1) / max(1, $max) * 5))];

pageStart(t('Map of Bangladesh'), t('Administration'), t('Number of Gita schools in each division. Tap a division to see its districts and schools.'));
require __DIR__ . '/admin_nav.php';
?>
<section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <?php statCard(t('Gita schools'), num(array_sum(array_column($divisions, 'schools')) + $noPlace), 'school', t('%s running now', num($pdo->query('SELECT COUNT(*) FROM centers WHERE is_active = 1')->fetchColumn()))); ?>
    <?php statCard(t('Students'), num($pdo->query("SELECT COUNT(*) FROM students WHERE status = 'Active'")->fetchColumn()), 'users'); ?>
    <?php statCard(t('Teachers'), num($pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 1 AND role_id = ' . ROLE_TEACHER)->fetchColumn()), 'presentation'); ?>
    <?php statCard(t('Organizations'), num($pdo->query('SELECT COUNT(*) FROM organizations WHERE is_active = 1')->fetchColumn()), 'building-2'); ?>
</section>

<div class="grid gap-5 lg:grid-cols-2">
    <section class="<?= UI_CARD ?>">
        <svg viewBox="0 0 <?= $map['width'] ?> <?= $map['height'] ?>" class="mx-auto block h-auto w-full max-w-md" role="group" aria-label="<?= t('Map of Bangladesh') ?>" id="bd-map">
            <?php foreach ($map['shapes'] as $code => $shape): ?>
                <?php $row = $byCode[$code] ?? null; $n = (int) ($row['schools'] ?? 0); $isSelected = $selected && $selected['code'] === $code; ?>
                <a href="?division_id=<?= (int) ($row['id'] ?? 0) ?>#details" aria-label="<?= e($row['name'] ?? $code) ?>: <?= t('%s schools', num($n)) ?>"
                   data-name="<?= e($row['name'] ?? '') ?>" data-info="<?= t('%s schools', num($n)) ?>, <?= t('%s students', num($row['students'] ?? 0)) ?>, <?= t('%s teachers', num($row['teachers'] ?? 0)) ?>">
                    <path d="<?= $shape['d'] ?>" fill="<?= $shade($n) ?>" stroke="<?= $isSelected ? '#b45309' : '#ffffff' ?>" stroke-width="<?= $isSelected ? 3 : 1.5 ?>"/>
                </a>
            <?php endforeach; ?>
            <?php foreach ($map['shapes'] as $code => $shape): ?>
                <?php $n = (int) ($byCode[$code]['schools'] ?? 0); $ink = in_array($shade($n), ['#1d8a60', '#06573b'], true) ? '#ffffff' : '#0f2d22'; ?>
                <text x="<?= $shape['x'] ?>" y="<?= $shape['y'] ?>" text-anchor="middle" fill="<?= $ink ?>" pointer-events="none" font-size="14" font-weight="700"><?= e($byCode[$code]['name'] ?? '') ?><tspan x="<?= $shape['x'] ?>" dy="18" font-size="16"><?= num($n) ?></tspan></text>
            <?php endforeach; ?>
        </svg>
        <div class="mt-4 flex items-center justify-center gap-2 text-xs text-slate-600" aria-hidden="true">
            <span class="h-3 w-5 rounded" style="background:#e7ebe9"></span><span class="mr-2"><?= t('None') ?></span>
            <span><?= t('Fewer') ?></span><?php foreach ($ramp as $color): ?><span class="h-3 w-5 rounded" style="background:<?= $color ?>"></span><?php endforeach; ?><span><?= t('More') ?></span>
        </div>
        <?php if ($noPlace > 0): ?><p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900"><?= t('%s schools have no village written, so they are not on the map.', num($noPlace)) ?></p><?php endif; ?>
    </section>

    <section class="<?= UI_CARD ?>">
        <h2 class="text-lg font-bold text-slate-900"><?= t('By division') ?></h2>
        <div class="mt-3 overflow-x-auto"><table class="keep-table w-full text-left text-sm">
            <thead><tr class="border-b border-emerald-100 text-xs text-slate-600"><th class="py-2 pr-2"><?= t('Division') ?></th><th class="px-2 py-2 text-right"><?= t('Schools') ?></th><th class="px-2 py-2 text-right"><?= t('Students') ?></th><th class="py-2 pl-2 text-right"><?= t('Teachers') ?></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($divisions as $row): ?>
                    <tr class="<?= $selected && $selected['id'] === $row['id'] ? 'bg-emerald-50' : '' ?>"><td class="py-1 pr-2"><a class="block py-2 font-semibold text-emerald-800 underline-offset-2 hover:underline" href="?division_id=<?= (int) $row['id'] ?>#details"><?= e($row['name']) ?></a></td><td class="px-2 text-right font-bold"><?= num($row['schools']) ?></td><td class="px-2 text-right"><?= num($row['students']) ?></td><td class="pl-2 text-right"><?= num($row['teachers']) ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
</div>

<?php if ($selected): ?>
    <section class="<?= UI_CARD ?>" id="details">
        <h2 class="text-lg font-bold text-slate-900"><?= t('%s division', e($selected['name'])) ?></h2>
        <div class="mt-3 overflow-x-auto"><table class="keep-table w-full text-left text-sm">
            <thead><tr class="border-b border-emerald-100 text-xs text-slate-600"><th class="py-2 pr-2"><?= t('District') ?></th><th class="px-2 py-2 text-right"><?= t('Schools') ?></th><th class="px-2 py-2 text-right"><?= t('Students') ?></th><th class="py-2 pl-2 text-right"><?= t('Teachers') ?></th></tr></thead>
            <tbody class="divide-y divide-slate-100"><?php foreach ($districts as $row): ?><tr><td class="py-2.5 pr-2 font-semibold"><?= e($row['name']) ?></td><td class="px-2 text-right font-bold"><?= num($row['schools']) ?></td><td class="px-2 text-right"><?= num($row['students']) ?></td><td class="pl-2 text-right"><?= num($row['teachers']) ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
        <?php if ($schools): ?>
            <h3 class="mt-6 font-bold text-slate-900"><?= t('Schools here') ?></h3>
            <ul class="mt-2 divide-y divide-slate-100 text-sm"><?php foreach ($schools as $row): ?><li class="py-2.5"><a class="font-semibold text-emerald-800 hover:underline" href="<?= appBaseUrl() ?>/modules/students/index.php?center_id=<?= (int) $row['id'] ?>"><?= e($row['name']) ?></a><span class="block text-slate-600"><?= e(implode(', ', array_filter([$row['para'], $row['village'], $row['upazila'], $row['district']]))) ?><?= $row['organization'] ? ' · ' . e($row['organization']) : '' ?></span></li><?php endforeach; ?></ul>
        <?php else: ?><p class="mt-4 text-sm text-slate-500"><?= t('No Gita school in this division yet.') ?></p><?php endif; ?>
    </section>
<?php endif; ?>
<div id="map-tip" class="pointer-events-none fixed z-50 hidden rounded-lg bg-slate-900 px-3 py-2 text-xs text-white shadow-lg" role="presentation"></div>
<script>
(function () {
    var tip = document.getElementById('map-tip');
    if (!window.matchMedia('(hover: hover)').matches) return;
    document.querySelectorAll('#bd-map a').forEach(function (area) {
        area.addEventListener('mousemove', function (event) {
            tip.textContent = area.dataset.name + ': ' + area.dataset.info;
            tip.classList.remove('hidden');
            tip.style.left = Math.min(event.clientX + 14, window.innerWidth - tip.offsetWidth - 8) + 'px';
            tip.style.top = (event.clientY + 14) + 'px';
        });
        area.addEventListener('mouseleave', function () { tip.classList.add('hidden'); });
    });
})();
</script>
<?php pageEnd(); ?>
