<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/admin_db.php';

requireRole(ROLE_ADMIN);

$pdo = getDbConnection();
$success = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if (!validateCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Invalid request. Please refresh and try again.');
        }
        if ($action === 'add') {
            $name = trim($_POST['name'] ?? '');
            $start = trim($_POST['start_date'] ?? '');
            $end = trim($_POST['end_date'] ?? '');
            if ($name === '') throw new RuntimeException('Year name is required.');
            addAcademicYear($name, $start !== '' ? $start : null, $end !== '' ? $end : null);
            $success = 'Academic year added.';
            logActivity('Added academic year: ' . $name, 'admin:years');
        } elseif ($action === 'activate') {
            setActiveYear((int) ($_POST['id'] ?? 0));
            $success = 'Academic year activated.';
            logActivity('Activated academic year #' . (int) ($_POST['id'] ?? 0), 'admin:years');
        } elseif ($action === 'delete') {
            if ((int) ($_POST['id'] ?? 0) === activeYearId()) {
                throw new RuntimeException('The active year cannot be deleted.');
            }
            deleteRow('academic_years', (int) ($_POST['id'] ?? 0));
            $success = 'Academic year deleted.';
            logActivity('Deleted academic year #' . (int) ($_POST['id'] ?? 0), 'admin:years');
        }
    } catch (Throwable $e) {
        $error = $e instanceof PDOException ? 'Please check the information and try again.' : $e->getMessage();
    }
}

$years = getAcademicYears();

$pageTitle = 'Academic years';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="flex-1 flex bg-emerald-50/40">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <main class="min-w-0 flex-1 p-4 sm:p-6 lg:p-10">
        <div class="max-w-4xl mx-auto space-y-6">
            <section>
    <div>
        <h1 class="text-2xl font-extrabold text-slate-900"><?= t('Academic years') ?></h1>
        <p class="mt-1 max-w-2xl text-sm text-slate-600">
                    <?= t('Sessions, fees, tasks, and distributions roll forward year to year. The active year is the default filter everywhere in the system.') ?>

                </p>
    </div>
</section>

            <?php require_once __DIR__ . '/admin_nav.php'; ?>

            <?php if ($success !== null): ?>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700"><?= htmlspecialchars(t($success)) ?></div>
            <?php endif; ?>
            <?php if ($error !== null): ?>
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"><?= htmlspecialchars(t($error)) ?></div>
            <?php endif; ?>

            <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                <h2 class="text-xl font-semibold text-slate-900"><?= t('Add year') ?></h2>
                <form class="mt-4 grid gap-4 md:grid-cols-3" method="post">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add">
                    <input aria-label="<?= t('Name') ?>" type="text" name="name" placeholder="e.g. 2026-2027" class="rounded-xl border border-emerald-200 px-3 py-2" required>
                    <input aria-label="<?= t('Start date') ?>" type="date" name="start_date" class="rounded-xl border border-emerald-200 px-3 py-2">
                    <input aria-label="<?= t('End date') ?>" type="date" name="end_date" class="rounded-xl border border-emerald-200 px-3 py-2">
                    <div class="md:col-span-3">
                        <button class="min-h-[44px] rounded-xl bg-emerald-700 px-6 py-2.5 font-semibold text-white"><?= t('Add year') ?></button>
                    </div>
                </form>
            </section>

            <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                <h2 class="text-xl font-semibold text-slate-900"><?= t('Years') ?> (<?= count($years) ?>)</h2>
                <div class="mt-4 space-y-3">
                    <?php if (empty($years)): ?><p class="text-sm text-slate-500"><?= t('No years yet.') ?></p><?php endif; ?>
                    <?php foreach ($years as $year): ?>
                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-100 bg-white p-4">
                            <div>
                                <p class="font-semibold text-slate-800">
                                    <?= htmlspecialchars($year['name']) ?>
                                    <?php if ($year['is_active']): ?>
                                        <span class="ml-2 rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-700"><?= t('Active') ?></span>
                                    <?php endif; ?>
                                </p>
                                <p class="text-xs text-slate-500">
                                    <?= $year['start_date'] ? dateText($year['start_date']) . ' → ' . htmlspecialchars($year['end_date'] ?: 'present') : t('No dates set') ?>
                                </p>
                            </div>
                            <div class="flex gap-2">
                                <?php if (!$year['is_active']): ?>
                                    <form method="post" onsubmit="return confirm('Set <?= htmlspecialchars($year['name']) ?> as the active year?');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="activate">
                                        <input type="hidden" name="id" value="<?= (int) $year['id'] ?>">
                                        <button class="min-h-[44px] rounded-xl bg-emerald-700 px-4 py-1.5 text-xs font-semibold text-white"><?= t('Set active') ?></button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" onsubmit="return confirm(<?= tj('Delete this year? Existing records are kept.') ?>);">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $year['id'] ?>">
                                    <button class="rounded-full border border-red-200 px-4 py-1.5 text-xs font-semibold text-red-600"><?= t('Delete') ?></button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
