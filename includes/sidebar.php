<?php
/**
 * Main menu: a sidebar on a computer, a bottom bar plus drawer on a phone.
 * It runs inside a function so its variables never replace the page's own.
 */
(static function (): void {
$base = appBaseUrl();
require_once __DIR__ . '/../modules/chat/chat_db.php';
$unread = 0;
if (canChat()) {
    chatPurge();
    $unread = chatUnread();
}
$here = $_SERVER['SCRIPT_NAME'] ?? '';

// [permission or true, path, icon, label]
$menu = [
    '' => [
        [true, 'modules/dashboard/index.php', 'layout-dashboard', 'Dashboard'],
    ],
    'Daily work' => [
        [canChat(), 'modules/chat/index.php', 'messages-square', 'Messages'],
        [hasPermission('attendance.view'), 'modules/attendance/index.php', 'calendar-check', 'Attendance'],
        [hasPermission('students.view') && !isStudent(), 'modules/students/index.php', 'graduation-cap', 'Students'],
        [hasPermission('syllabus.view') && schoolUses('syllabus'), 'modules/syllabus/index.php', 'book-open', 'Syllabus'],
        [hasPermission('tasks.view') && (schoolUses('homework') || schoolUses('tasks')), 'modules/tasks/index.php', 'clipboard-list', 'Homework and tests'],
        [hasPermission('progress.view'), 'modules/progress/index.php', 'trending-up', 'Progress'],
        [hasPermission('progress.view') && schoolUses('weekly'), 'modules/progress/weekly.php', 'star', 'Weekly result'],
        [hasPermission('progress.view') && schoolUses('verses'), 'modules/verses/index.php', 'scroll-text', 'Gita verses'],
        [schoolUses('messages') && hasPermission('messages.send') && hasPermission('students.view'), 'modules/messages/index.php', 'message-circle', 'News to guardians'],
        [hasPermission('updates.view'), 'modules/updates/index.php', 'megaphone', 'Class updates'],
        [hasPermission('learning.view') && schoolUses('learning'), 'modules/learning/index.php', 'footprints', 'Step-by-step learning'],
    ],
    'My studies' => [
        [isStudent(), 'modules/students/progress.php', 'sparkles', 'My progress'],
        [isStudent(), 'modules/students/view.php', 'id-card', 'My profile'],
    ],
    'Fund' => [
        [hasPermission('donations.view') && (schoolUses('donations') || schoolUses('expenses')), 'modules/finance/index.php', 'landmark', 'Income & spending'],
        [hasPermission('fees.view') && schoolUses('fees'), 'modules/fees/index.php', 'wallet', 'Fees & expenses'],
        [hasPermission('offerings.view') && (schoolUses('pranami') || schoolUses('rice')), 'modules/offerings/index.php', 'hand-coins', 'Pranami & offerings'],
        [hasPermission('distribution.view'), 'modules/distribution/index.php', 'package', 'Distribution'],
    ],
    'Schools' => [
        [!isAdmin() && currentOrganizationId() > 0, 'modules/organizations/mine.php', 'building-2', 'My organization'],
        [hasPermission('performance.view'), 'modules/performance/students.php', 'trophy', 'Student ranking'],
        [hasPermission('performance.view'), 'modules/performance/index.php', 'chart-column', 'Performance'],
        [hasPermission('centers.manage') || isIndependentTeacher(), 'modules/centers/index.php', 'school', hasPermission('centers.manage') ? 'Gita schools' : 'My school'],
        [hasPermission('instruments.view') && schoolUses('instruments'), 'modules/instruments/index.php', 'music', 'Instruments'],
        [hasPermission('inspections.view'), 'modules/inspections/index.php', 'clipboard-check', 'Inspections'],
        [hasPermission('reports.view'), 'modules/reports/index.php', 'file-text', 'Reports'],
        [hasPermission('users.manage'), 'modules/users/index.php', 'users', 'User accounts'],
    ],
    'Administration' => [
        [isAdmin(), 'modules/organizations/index.php', 'building-2', 'Organizations'],
        [isAdmin(), 'admin/map.php', 'map', 'Map of Bangladesh'],
        [isAdmin(), 'admin/index.php', 'settings', 'Setup'],
        [hasPermission('roles.manage'), 'modules/roles/index.php', 'shield-check', 'Roles & permissions'],
        [hasPermission('settings.manage'), 'modules/settings/index.php', 'sliders-horizontal', 'Site settings'],
        [hasPermission('content.manage'), 'modules/content/index.php', 'layout-grid', 'Home page content'],
        [isAdmin(), 'modules/backup/index.php', 'database', 'Backup'],
    ],
    'Account' => [
        [isTeacher() && !empty(currentUser()['center_id']), 'modules/centers/options.php', 'sliders-horizontal', 'Rules and options'],
        [true, 'modules/account/index.php', 'user-circle', 'My account'],
        [true, 'modules/auth/login.php?logout=1', 'log-out', 'Log out'],
    ],
];
// The setup item also covers the other admin pages; every other item covers its own folder.
$isCurrent = function (string $path) use ($here): bool {
    if (str_contains($path, '?')) {
        return false;
    }
    if (in_array($path, [...(isTeacher() ? ['modules/centers/index.php', 'modules/centers/options.php'] : []), 'admin/map.php', 'modules/performance/index.php', 'modules/performance/students.php', 'modules/progress/index.php', 'modules/progress/weekly.php', 'modules/students/progress.php', 'modules/students/view.php'], true)) {
        return str_ends_with($here, '/' . $path);
    }
    return str_contains($here, '/' . dirname($path) . '/') && !str_ends_with($here, '/admin/map.php')
        && !(isStudent() && str_contains($here, '/students/'));
};
$visible = [];
foreach ($menu as $heading => $items) {
    $items = array_values(array_filter($items, fn($item) => $item[0]));
    if ($items) {
        $visible[$heading] = $items;
    }
}
// Up to four shortcuts for the phone bar, most used first.
$shortcuts = [];
foreach (['modules/dashboard/index.php', 'modules/attendance/index.php', 'modules/students/index.php', 'modules/students/progress.php', 'modules/performance/index.php', 'modules/inspections/index.php', 'modules/finance/index.php', 'modules/learning/index.php', 'modules/students/view.php'] as $path) {
    foreach ($visible as $items) {
        foreach ($items as $item) {
            if ($item[1] === $path && count($shortcuts) < 4) {
                $shortcuts[] = $item;
            }
        }
    }
}
?>
<aside id="app-sidebar" class="sidebar-nav no-print fixed inset-y-0 left-0 z-50 w-72 shrink-0 -translate-x-full transform overflow-y-auto bg-emerald-950 text-emerald-50 transition-transform duration-200 ease-in-out lg:sticky lg:top-16 lg:z-20 lg:h-[calc(100vh-4rem)] lg:translate-x-0" aria-label="<?= t('Main menu') ?>">
    <div class="flex items-center justify-between gap-2 border-b border-emerald-900 p-4 lg:hidden">
        <p class="truncate text-base font-bold"><?= htmlspecialchars(t($_SESSION['role_name'] ?? '')) ?></p>
        <button id="sidebar-close" type="button" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-emerald-100 hover:bg-emerald-900" aria-label="<?= t('Close menu') ?>">
            <i data-lucide="x" class="h-5 w-5"></i>
        </button>
    </div>
    <nav class="space-y-4 p-3 pb-10">
        <?php foreach ($visible as $heading => $items): ?>
            <div>
                <?php if ($heading !== ''): ?><p class="sidebar-heading px-3 pb-1 text-xs font-bold text-emerald-300"><?= t($heading) ?></p><?php endif; ?>
                <?php foreach ($items as [, $path, $icon, $label]): ?>
                    <?php $current = $isCurrent($path); ?>
                    <a href="<?= $base ?>/<?= $path ?>" title="<?= t($label) ?>" <?= $current ? 'aria-current="page"' : '' ?> class="flex min-h-[44px] items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold <?= $current ? 'bg-emerald-700 text-white' : 'text-emerald-100 hover:bg-emerald-900 hover:text-white' ?>">
                        <i data-lucide="<?= $icon ?>" class="h-5 w-5 shrink-0"></i><span class="sidebar-label"><?= t($label) ?></span><?php if ($unread && $path === 'modules/chat/index.php'): ?><span class="ml-auto grid h-6 min-w-[1.5rem] place-items-center rounded-full bg-amber-400 px-1.5 text-xs font-bold text-[#022c22]"><?= num($unread) ?></span><?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <button type="button" data-install class="flex min-h-[44px] w-full items-center gap-3 rounded-xl border border-emerald-700 px-3 py-2 text-left text-sm font-semibold text-emerald-100 hover:bg-emerald-900 hover:text-white" title="<?= t('Download the app') ?>"><i data-lucide="smartphone" class="h-5 w-5 shrink-0"></i><span class="sidebar-label"><?= t('Download the app') ?></span></button>
    </nav>
</aside>
<nav class="bottom-nav no-print fixed inset-x-0 bottom-0 z-30 flex border-t border-emerald-100 bg-white lg:hidden" aria-label="<?= t('Shortcuts') ?>">
    <?php foreach ($shortcuts as [, $path, $icon, $label]): ?>
        <?php $current = $isCurrent($path); ?>
        <a href="<?= $base ?>/<?= $path ?>" <?= $current ? 'aria-current="page"' : '' ?> class="flex min-h-[60px] min-w-0 flex-1 flex-col items-center justify-center gap-1 px-1 text-xs font-semibold <?= $current ? 'text-emerald-800' : 'text-slate-600' ?>">
            <i data-lucide="<?= $icon ?>" class="h-5 w-5"></i><span class="max-w-full truncate"><?= t($label === 'Income & spending' ? 'Accounts of money' : $label) ?></span>
        </a>
    <?php endforeach; ?>
    <button id="sidebar-open" type="button" aria-controls="app-sidebar" aria-expanded="false" class="flex min-h-[60px] min-w-0 flex-1 flex-col items-center justify-center gap-1 px-1 text-xs font-semibold text-slate-600">
        <span class="relative"><i data-lucide="menu" class="h-5 w-5"></i><?php if ($unread): ?><span class="absolute -right-3 -top-2 grid h-5 min-w-[1.25rem] place-items-center rounded-full bg-amber-400 px-1 text-xs font-bold text-[#022c22]"><?= num($unread) ?></span><?php endif; ?></span><span><?= t('Menu') ?></span>
    </button>
</nav>
<?php })(); ?>
