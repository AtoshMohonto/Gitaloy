<?php
/** Backup of the whole site, and putting a backup back, for example on new hosting. Admin only. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/../students/student_sheet.php';
require_once __DIR__ . '/backup_db.php';

requireRole(ROLE_ADMIN);
$dropFile = dirname(__DIR__, 2) . '/' . BACKUP_DROP_FILE;
$restored = null;

[$success, $error] = handlePost(function (string $action) use ($dropFile, &$restored): ?string {
    set_time_limit(0);
    ignore_user_abort(true);
    if ($action === 'download') {
        logActivity('Downloaded a full backup', 'backup');
        $path = tempnam(sys_get_temp_dir(), 'git');
        register_shutdown_function(fn() => @unlink($path));
        writeBackup($path, isset($_POST['with_files']));
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="gitaloy-backup-' . date('Y-m-d-Hi') . '.zip"');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: no-store');
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        readfile($path);
        exit;
    }
    if ($action === 'excel') {
        logActivity('Downloaded all data as Excel', 'backup');
        sendSpreadsheet('gitaloy-all-' . date('Y-m-d'), allSheets());
    }
    if ($action !== 'restore') {
        throw new RuntimeException('Please check the information and try again.');
    }
    if (!password_verify(is_string($_POST['password'] ?? null) ? $_POST['password'] : '', currentUser()['password'])) {
        throw new RuntimeException('Your password is not right, so nothing was changed.');
    }
    if (!isset($_POST['sure'])) {
        throw new RuntimeException('Please tick the box to confirm.');
    }
    $file = $_FILES['backup'] ?? [];
    $code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('This file is larger than the server accepts. Use the file manager way described below.');
    }
    $fromDrop = $code === UPLOAD_ERR_NO_FILE && isset($_POST['use_drop']) && is_file($dropFile);
    if (!$fromDrop && $code !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Please choose the backup file.');
    }
    $restored = restoreBackup(new ZipReader($fromDrop ? $dropFile : $file['tmp_name']));
    if ($fromDrop) {
        @unlink($dropFile); // it holds personal data and is no longer needed
    }
    return 'The backup is back in place.';
});

if ($restored) {
    // The accounts are now those of the backup, so everyone signs in again.
    $_SESSION = [];
    session_destroy();
    $pageTitle = 'Backup';
    require __DIR__ . '/../../includes/header.php';
    ?>
    <main class="flex flex-1 items-center justify-center px-4 py-10"><div class="w-full max-w-lg <?= UI_CARD ?>">
        <h1 class="text-2xl font-extrabold text-slate-900"><?= t('The backup is back in place.') ?></h1>
        <p class="mt-3 text-slate-700"><?= t('%s students, %s schools, %s accounts and %s files were restored.', num($restored['rows']['students'] ?? 0), num($restored['rows']['centers'] ?? 0), num($restored['rows']['users'] ?? 0), num($restored['restored_files'])) ?></p>
        <p class="mt-2 text-slate-700"><?= t('Sign in with the username and password from the backup.') ?></p>
        <a href="<?= appBaseUrl() ?>/modules/auth/login.php" class="mt-5 w-full <?= UI_BTN ?>"><?= t('Sign in') ?></a>
    </div></main>
    <?php
    require __DIR__ . '/../../includes/footer.php';
    return;
}

$pdo = getDbConnection();
$count = fn(string $table): string => num((int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn());
$limit = uploadLimit();
pageStart(t('Backup'), t('Administration'), t('Keep a copy of everything on your own computer, and put it back on this or another server.'), 'max-w-4xl');
alerts($success, $error);
?>
<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('1. Download a backup') ?></h2>
    <p class="mt-1 text-sm text-slate-600"><?= t('One file with everything: %s students, %s schools, %s accounts, attendance, verses, money and settings.', $count('students'), $count('centers'), $count('users')) ?></p>
    <form method="post" data-download class="mt-4"><?= csrfField() ?><input type="hidden" name="action" value="download">
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="with_files" value="1" checked class="h-5 w-5"> <span><?= t('Also photos and documents (%s files)', num(count(uploadedFiles()))) ?></span></label>
        <button class="mt-3 w-full sm:w-auto <?= UI_BTN ?>"><i data-lucide="download" class="h-5 w-5"></i><?= t('Download backup') ?></button>
    </form>
    <p class="mt-3 text-sm text-amber-900"><?= t('The file holds children’s details and all accounts. Keep it in a safe place and do not send it to anyone.') ?></p>
</section>
<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('2. Everything as Excel') ?></h2>
    <p class="mt-1 text-sm text-slate-600"><?= t('For reading and printing: each list is one sheet. To move to another server use the backup above.') ?></p>
    <form method="post" data-download class="mt-3"><?= csrfField() ?><input type="hidden" name="action" value="excel"><button class="<?= UI_BTN_LIGHT ?>"><i data-lucide="file-text" class="h-5 w-5"></i><?= t('Download Excel') ?></button></form>
</section>
<section class="rounded-2xl border-2 border-rose-200 bg-white p-4 sm:p-5">
    <h2 class="text-lg font-bold text-slate-900"><?= t('3. Put a backup back') ?></h2>
    <p class="mt-1 text-sm text-slate-700"><?= t('Everything on this site now is replaced by what is in the file, also the accounts and passwords. If the file is damaged nothing changes.') ?></p>
    <form method="post" enctype="multipart/form-data" class="mt-4 space-y-4"><?= csrfField() ?><input type="hidden" name="action" value="restore">
        <?php if (is_file($dropFile)): ?><label class="flex items-start gap-2 text-sm"><input type="checkbox" name="use_drop" value="1" checked class="mt-0.5 h-5 w-5 shrink-0"> <span><?= t('Use the file %s on the server (%s MB)', '<b>' . BACKUP_DROP_FILE . '</b>', num(filesize($dropFile) / 1048576, 1)) ?></span></label><?php endif; ?>
        <label class="block text-sm font-medium"><?= t('Backup file (.zip, up to %s MB)', num($limit / 1048576)) ?><input type="file" name="backup" accept=".zip,application/zip" <?= is_file($dropFile) ? '' : 'required' ?> class="mt-1 block w-full py-2 text-sm"></label>
        <label class="block text-sm font-medium sm:max-w-xs"><?= t('Your password now') ?><input type="password" name="password" required autocomplete="current-password" class="mt-1 <?= UI_INPUT ?>"></label>
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="sure" value="1" required class="mt-0.5 h-5 w-5 shrink-0"> <span><?= t('I have downloaded a backup of the present data, or it is not needed.') ?></span></label>
        <button class="w-full sm:w-auto <?= UI_BTN_DANGER ?>"><i data-lucide="upload" class="h-5 w-5"></i><?= t('Replace everything with this backup') ?></button>
    </form>
    <details class="mt-4 text-sm text-slate-700"><summary class="cursor-pointer py-2 font-semibold text-emerald-800"><?= t('Moving to Hostinger, or a file that is too large') ?></summary>
        <ol class="mt-1 list-decimal space-y-1 pl-5">
            <li><?= t('Install Gitaloy on the new server and sign in as admin.') ?></li>
            <li><?= t('Open this page there, choose the backup file and restore it.') ?></li>
            <li><?= t('If the file is too large, upload it with the hosting File Manager as %s, then open this page again.', '<b>' . BACKUP_DROP_FILE . '</b>') ?></li>
        </ol></details>
</section>
<?php pageEnd(); ?>
