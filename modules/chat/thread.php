<?php
/** One conversation. With ?after=ID it answers only the newer messages (app.js asks for them). */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';
require_once __DIR__ . '/chat_db.php';

requirePermission('chat.use');
$url = appBaseUrl() . '/modules/chat';
$id = (int) ($_GET['id'] ?? 0);
$thread = canChat() ? chatThread($id) : null;
if (!$thread) {
    header("Location: $url/index.php");
    exit;
}
$showMessages = function (array $rows): void {
    foreach ($rows as $row) {
        $mine = (int) $row['user_id'] === (int) $_SESSION['user_id'];
        echo '<li data-id="' . (int) $row['id'] . '" class="flex ' . ($mine ? 'justify-end' : 'justify-start') . '"><div class="max-w-[85%] rounded-2xl px-4 py-2 ' . ($mine ? 'bg-emerald-100 text-emerald-950' : 'bg-slate-100 text-slate-900') . '">'
            . ($mine ? '' : '<p class="text-xs font-bold text-emerald-800">' . e($row['name'] ?? t('Unknown')) . '</p>')
            . '<p class="whitespace-pre-line break-words text-sm">' . e($row['body']) . '</p>'
            . '<p class="mt-0.5 flex items-center justify-end gap-2 text-xs text-slate-600">' . dateText($row['created_at']) . ', ' . num(date('H:i', strtotime($row['created_at'])))
            . ($mine ? '<button form="chat-delete" name="message_id" value="' . (int) $row['id'] . '" class="-my-2 min-h-[44px] px-1 font-semibold underline">' . t('Delete') . '</button>' : '') . '</p></div></li>';
    }
};
if (isset($_GET['after'])) {
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    $showMessages(readChat($id, max(0, (int) $_GET['after'])));
    exit;
}

[$success, $error] = handlePost(function (string $action) use ($thread, $id, $url): string {
    $pdo = getDbConnection();
    $back = "$url/thread.php?id=$id";
    if ($action === 'send') {
        sendChat($thread, is_string($_POST['body'] ?? null) ? $_POST['body'] : '');
    } elseif ($action === 'delete_message') {
        $pdo->prepare('DELETE FROM chat_messages WHERE id = ? AND thread_id = ? AND user_id = ?')->execute([(int) ($_POST['message_id'] ?? 0), $id, (int) $_SESSION['user_id']]);
    } elseif ($action === 'group') {
        saveGroup($thread, postText('title', 100), (array) ($_POST['users'] ?? []));
    } elseif ($action === 'delete_group' && mayEditGroup($thread)) {
        $pdo->exec("DELETE FROM chat_threads WHERE id = $id");
        logActivity('Deleted a message group', 'chat');
        $back = "$url/index.php";
    } elseif ($action === 'leave' && $thread['pair_key'] === null) {
        $pdo->exec("DELETE FROM chat_members WHERE thread_id = $id AND user_id = " . (int) $_SESSION['user_id']);
        $back = "$url/index.php";
    } else {
        throw new RuntimeException('Invalid request. Please refresh and try again.');
    }
    header("Location: $back");
    exit;
});
$messages = readChat($id);
$isGroup = $thread['pair_key'] === null;

pageStart($thread['title'], t('Messages'), $isGroup ? implode(', ', array_slice(array_column($thread['people'], 'name'), 0, 12)) . (count($thread['people']) > 12 ? ' …' : '') : '', 'max-w-3xl');
alerts($success, $error);
?>
<a href="<?= $url ?>/index.php" class="<?= UI_BTN_LIGHT ?>"><i data-lucide="arrow-left" class="h-4 w-4"></i><?= t('All messages') ?></a>
<section class="<?= UI_CARD ?>">
    <p class="text-center text-xs text-slate-500"><?= t('Messages are deleted after one month.') ?></p>
    <form method="post" id="chat-delete" onsubmit="return confirm(<?= tj('Delete this message?') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="delete_message"></form>
    <ol data-chat="<?= $url ?>/thread.php?id=<?= $id ?>" aria-live="polite" class="mt-3 max-h-[60vh] space-y-3 overflow-y-auto"><?php $showMessages($messages); ?></ol>
    <?php if ($thread['can_send']): ?>
        <form method="post" class="mt-4 flex items-end gap-2 border-t border-slate-100 pt-4">
            <?= csrfField() ?><input type="hidden" name="action" value="send">
            <label class="min-w-0 flex-1 text-sm font-medium"><?= t('Your message') ?><textarea name="body" required rows="2" maxlength="<?= CHAT_LENGTH ?>" class="mt-1 <?= UI_INPUT ?>"><?= $error !== null ? e(postText('body', CHAT_LENGTH)) : '' ?></textarea></label>
            <button class="<?= UI_BTN ?>"><?= t('Send') ?></button>
        </form>
    <?php else: ?>
        <p class="mt-4 rounded-xl bg-slate-50 p-3 text-sm text-slate-600"><?= t('You cannot write to this person now.') ?></p>
    <?php endif; ?>
</section>
<?php if ($isGroup): ?>
    <?php if (mayEditGroup($thread)): ?>
        <?php $candidates = chatPeople(chatGroupSql(), '', 500); $group = $thread; ?>
        <details class="<?= UI_CARD ?>"><summary class="min-h-[44px] cursor-pointer text-lg font-bold text-slate-900"><?= t('Change the group') ?></summary>
            <?php require __DIR__ . '/group_form.php'; ?>
            <form method="post" class="mt-3" onsubmit="return confirm(<?= tj('Delete this group and its messages?') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="delete_group"><button class="<?= UI_BTN_DANGER ?>"><?= t('Delete the group') ?></button></form>
        </details>
    <?php else: ?>
        <form method="post" onsubmit="return confirm(<?= tj('Leave this group?') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="leave"><button class="<?= UI_BTN_LIGHT ?>"><?= t('Leave the group') ?></button></form>
    <?php endif; ?>
<?php endif; ?>
<?php pageEnd(); ?>
