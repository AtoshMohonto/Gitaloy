<?php
/** Schools compared with each other and, for the admin, organizations compared with each other. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/../../includes/verses.php';
require_once __DIR__ . '/performance_db.php';

requirePermission('performance.view');
[$from, $to, $period] = performancePeriod((string) ($_GET['period'] ?? ''));
$sort = isset(PERFORMANCE_SORTS[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'attendance';
$lowest = isset($_GET['lowest']);
$view = isAdmin() && ($_GET['view'] ?? 'organizations') === 'organizations' && !isset($_GET['organization_id']) ? 'organizations' : 'schools';
$schools = schoolPerformance($from, $to);

$heading = t('Gita schools');
if (isAdmin() && isset($_GET['organization_id'])) {
    $organizationId = (int) $_GET['organization_id'];
    $schools = array_filter($schools, fn($row) => (int) $row['organization_id'] === $organizationId);
    $heading = $organizationId ? ((reset($schools) ?: [])['organization_name'] ?? $heading) : t('Independent schools');
}
$rows = $view === 'organizations' ? organizationPerformance($schools) : $schools;
sortPerformance($rows, $sort, $lowest);
$total = organizationPerformance(array_map(fn($row) => ['organization_id' => 0] + $row, $schools))[0] ?? null;
$bestVerses = max(1, ...array_map(fn($row) => (float) $row['verses_each'], array_values($rows) ?: [['verses_each' => 1]]));
$money = hasPermission('donations.view');
$link = fn(array $change): string => '?' . e(http_build_query(array_filter(array_merge(['view' => $view, 'organization_id' => $_GET['organization_id'] ?? null, 'period' => $period, 'sort' => $sort, 'lowest' => $lowest ? 1 : null], $change), fn($v) => $v !== null)));

pageStart(t('Performance'), t('Schools'), $view === 'organizations' ? t('How each organization is doing: classes, attendance and verses in its schools.') : t('Which school is doing well and which one needs help.'));
?>
<div class="no-print flex flex-wrap gap-2">
    <a href="<?= appBaseUrl() ?>/modules/performance/students.php" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="trophy" class="h-4 w-4"></i><?= t('Student ranking') ?></a>
    <?php if (isAdmin()): ?>
        <a href="<?= $link(['view' => 'organizations', 'organization_id' => null]) ?>" class="<?= $view === 'organizations' ? UI_BTN : UI_BTN_LIGHT ?>"><?= t('Organizations') ?></a>
        <a href="<?= $link(['view' => 'schools', 'organization_id' => null]) ?>" class="<?= $view === 'schools' ? UI_BTN : UI_BTN_LIGHT ?>"><?= t('Gita schools') ?></a>
    <?php endif; ?>
    <button type="button" onclick="window.print()" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="printer" class="h-4 w-4"></i><?= t('Print') ?></button>
</div>
<form method="get" class="no-print grid gap-3 sm:grid-cols-4 sm:items-end">
    <?php if (isAdmin()): ?><input type="hidden" name="view" value="<?= $view ?>"><?php endif; ?>
    <?php if (isset($_GET['organization_id'])): ?><input type="hidden" name="organization_id" value="<?= (int) $_GET['organization_id'] ?>"><?php endif; ?>
    <label class="block text-sm font-medium"><?= t('Time') ?><select name="period" class="mt-1 <?= UI_INPUT ?>"><?php foreach (PERFORMANCE_PERIODS as $key => $label): ?><option value="<?= $key ?>" <?= $key === $period ? 'selected' : '' ?>><?= t($label) ?></option><?php endforeach; ?></select></label>
    <label class="block text-sm font-medium"><?= t('Order by') ?><select name="sort" class="mt-1 <?= UI_INPUT ?>"><?php foreach (PERFORMANCE_SORTS as $key => [$label]): ?><option value="<?= $key ?>" <?= $key === $sort ? 'selected' : '' ?>><?= t($label) ?></option><?php endforeach; ?></select></label>
    <label class="flex min-h-[44px] items-center gap-2 text-sm"><input type="checkbox" name="lowest" value="1" class="h-5 w-5" <?= $lowest ? 'checked' : '' ?>> <span><?= t('Weakest first') ?></span></label>
    <button class="<?= UI_BTN_LIGHT ?>"><?= t('Show') ?></button>
</form>

<?php if ($total): ?>
    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <?php statCard(t('Attendance'), $total['attendance'] === null ? '—' : num(round($total['attendance'])) . '%', 'calendar-check', t('%s classes held', num($total['classes']))); ?>
        <?php statCard(t('Verses known'), num($total['verses']), 'scroll-text', t('%s new in this time', num($total['new_verses']))); ?>
        <?php statCard(t('Students'), num($total['students']), 'users', t('%s schools', num($total['schools']))); ?>
        <?php statCard(t('No class in this time'), num($total['quiet']), 'school', t('schools')); ?>
    </section>
<?php endif; ?>

<section class="space-y-3">
    <h2 class="text-lg font-bold text-slate-900"><?= e($view === 'organizations' ? t('Organizations') : $heading) ?> (<?= num(count($rows)) ?>)</h2>
    <?php if (!$rows): ?><p class="<?= UI_CARD ?> text-sm text-slate-500"><?= t('No school yet.') ?></p><?php endif; ?>
    <?php $place = 0; foreach ($rows as $row): $place++; ?>
        <?php
        $href = $view === 'organizations' ? $link(['organization_id' => $row['id']]) : appBaseUrl() . '/modules/performance/school.php?id=' . (int) $row['id'] . '&amp;period=' . $period;
        $name = $row['name'] ?: t('Independent schools');
        ?>
        <a href="<?= $href ?>" class="block transition hover:border-emerald-400 <?= UI_CARD ?>">
            <div class="flex items-start gap-3">
                <span class="grid h-9 min-w-[2.25rem] shrink-0 place-items-center rounded-full bg-emerald-100 px-1 text-sm font-bold text-emerald-900"><?= num($place) ?></span>
                <div class="min-w-0 flex-1">
                    <h3 class="font-bold text-slate-900"><?= e($name) ?></h3>
                    <p class="text-sm text-slate-600"><?= e(implode(' · ', array_filter($view === 'organizations'
                        ? [t('%s schools', num($row['schools'])), t('%s students', num($row['students'])), $row['quiet'] > 0 ? t('%s schools held no class', num($row['quiet'])) : '']
                        : [$row['village_name'], $row['teachers'] ?: t('No teacher yet'), t('%s students', num($row['students']))]))) ?></p>
                    <?php performanceBar(t('Attendance'), $row['attendance'], $row['attendance'] === null ? '—' : num(round($row['attendance'])) . '%'); ?>
                    <?php performanceBar(t('Verses'), (float) $row['verses_each'] / $bestVerses * 100, $row['verses_each'] === null ? '—' : t('%s each', num($row['verses_each'], 1))); ?>
                    <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-700">
                        <span><?= t('%s classes held', num($row['classes'])) ?></span>
                        <span><?= t('Last class: %s', dateText($row['last_class'])) ?></span>
                        <?php if ($row['rating'] !== null): ?><span><?= t('Inspection: %s of 5', num((float) $row['rating'], 1)) ?></span><?php endif; ?>
                        <?php if ($row['open_issues'] > 0): ?><span class="font-semibold text-amber-800"><?= t('%s things to fix', num($row['open_issues'])) ?></span><?php endif; ?>
                        <?php if ($money): ?><span><?= t('In ৳ %s, out ৳ %s', money($row['income']), money($row['spent'])) ?></span><?php endif; ?>
                    </p>
                </div>
            </div>
        </a>
    <?php endforeach; ?>
</section>
<?php pageEnd(); ?>
