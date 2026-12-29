<?php
/** Conversations of the signed-in user, and starting a new one. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/chat_db.php';

requirePermission('chat.use');
if (!canChat()) {
    header('Location: ' . appBaseUrl() . '/modules/dashboard/index.php');
    exit;
}
$url = appBaseUrl() . '/modules/chat';
[$success, $error] = handlePost(function (string $action) use ($url): string {
    if ($action === 'start') {
        $id = directThread((int) ($_POST['user_id'] ?? 0));
    } elseif ($action === 'group') {
        $id = saveGroup(null, postText('title', 100), (array) ($_POST['users'] ?? []));
        logActivity('Made a message group', 'chat');
    } elseif ($action === 'heads' && isAdmin()) {
        saveSetting('chat_heads', isset($_POST['chat_heads']) ? '1' : '0');
        return 'Saved.';
    } else {
        throw new RuntimeException('Invalid request. Please refresh and try again.');
    }
    header("Location: $url/thread.php?id=$id");
    exit;
});

$search = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
$threads = chatThreads();
$people = chatPeople(chatPeopleSql(), $search);
$closed = isTeacher() && currentOrganizationId() === 0 && !(int) (currentUser()['chat_open'] ?? 0);

pageStart(t('Messages'), t('Daily work'), t('Write to teachers and organizers. Only text can be sent, and every message is deleted after one month.'), 'max-w-4xl');
alerts($success, $error);
?>
<?php if ($closed): ?>
    <section class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"><?= t('Messages with other teachers are switched off for you. You can still write to the admin.') ?> <a class="font-bold underline" href="<?= appBaseUrl() ?>/modules/account/index.php#chat"><?= t('Change this in my account') ?></a></section>
<?php endif; ?>
<section class="<?= UI_CARD ?>">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Conversations') ?></h2>
    <?php if (!$threads): ?><p class="mt-3 text-sm text-slate-500"><?= t('No conversation yet. Choose someone below.') ?></p><?php endif; ?>
    <ul class="mt-2 divide-y divide-slate-100">
        <?php foreach ($threads as $row): ?>
            <li><a href="<?= $url ?>/thread.php?id=<?= (int) $row['id'] ?>" class="flex min-h-[60px] items-center gap-3 rounded-lg px-1 py-2 hover:bg-emerald-50">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-emerald-100 font-bold text-emerald-900"><?php if ($row['pair_key'] === null): ?><i data-lucide="users" class="h-5 w-5"></i><?php else: ?><?= e(initial($row['other_name'])) ?><?php endif; ?></span>
                <span class="min-w-0 flex-1"><b class="block truncate text-slate-900"><?= e($row['pair_key'] === null ? $row['title'] : ($row['other_name'] ?? t('Unknown'))) ?></b>
                    <span class="block truncate text-sm text-slate-600"><?= $row['last_body'] !== null ? ((int) $row['last_user'] === (int) $_SESSION['user_id'] ? t('You') . ': ' : '') . e($row['last_body']) : ($row['pair_key'] === null ? t('%s people', num($row['members'])) : t('No message yet')) ?></span></span>
                <span class="shrink-0 text-right text-xs text-slate-500"><?= $row['last_at'] ? dateText($row['last_at']) : '' ?><?php if ($row['unread']): ?><span class="ml-auto mt-1 grid h-6 w-fit min-w-[1.5rem] place-items-center rounded-full bg-emerald-700 px-1.5 font-bold text-white"><?= num($row['unread']) ?></span><?php endif; ?></span>
            </a></li>
        <?php endforeach; ?>
    </ul>
</section>

<section class="<?= UI_CARD ?>" id="people">
    <h2 class="text-lg font-bold text-slate-900"><?= t('Write to someone') ?></h2>
    <form method="get" action="#people" class="mt-3 flex gap-2"><input type="search" name="q" value="<?= e($search) ?>" aria-label="<?= t('Search by name') ?>" placeholder="<?= t('Search by name') ?>" class="<?= UI_INPUT ?>"><button class="shrink-0 <?= UI_BTN_LIGHT ?>"><?= t('Search') ?></button></form>
    <?php if (!$people): ?><p class="mt-3 text-sm text-slate-500"><?= t('Nobody found.') ?></p><?php endif; ?>
    <ul class="mt-3 grid gap-2 sm:grid-cols-2">
        <?php foreach ($people as $person): ?>
            <li><form method="post"><?= csrfField() ?><input type="hidden" name="action" value="start"><input type="hidden" name="user_id" value="<?= (int) $person['id'] ?>">
                <button class="flex min-h-[56px] w-full items-center gap-3 rounded-xl border border-emerald-100 px-3 py-2 text-left hover:bg-emerald-50"><i data-lucide="message-circle" class="h-5 w-5 shrink-0 text-emerald-700"></i><span class="min-w-0"><b class="block truncate text-sm text-slate-900"><?= e($person['name']) ?></b><span class="block truncate text-xs text-slate-600"><?= e(implode(' · ', array_filter([t((string) $person['role']), $person['place']]))) ?></span></span></button></form></li>
        <?php endforeach; ?>
    </ul>
    <?php if (count($people) >= 60): ?><p class="mt-3 text-sm text-slate-600"><?= t('More people are there. Search by name.') ?></p><?php endif; ?>
</section>

<?php if (mayMakeGroups()): ?>
    <?php $candidates = chatPeople(chatGroupSql(), '', 500); ?>
    <details class="<?= UI_CARD ?>">
        <summary class="min-h-[44px] cursor-pointer text-lg font-bold text-slate-900"><?= t('Make a group') ?></summary>
        <p class="mt-1 text-sm text-slate-600"><?= isAdmin() ? t('People of different organizations can talk with each other only in a group that you make.') : t('A group for people of your organization.') ?></p>
        <?php $group = null; require __DIR__ . '/group_form.php'; ?>
    </details>
<?php endif; ?>
<?php if (isAdmin()): ?>
    <form method="post" class="<?= UI_CARD ?> flex flex-wrap items-center justify-between gap-3"><?= csrfField() ?><input type="hidden" name="action" value="heads">
        <label class="flex min-h-[44px] items-center gap-3 text-sm font-semibold text-slate-800"><input type="checkbox" name="chat_heads" value="1" class="h-5 w-5" <?= setting('chat_heads', '1') === '1' ? 'checked' : '' ?>> <span><?= t('Organization heads can write to each other') ?></span></label>
        <button class="<?= UI_BTN_LIGHT ?>"><?= t('Save') ?></button>
    </form>
<?php endif; ?>
<?php pageEnd(); ?>
