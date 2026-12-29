<?php
/** Account requests with one-tap approval. The page sets $requests; used on the dashboard and the accounts page. */
if (!isset($requests)) {
    http_response_code(404);
    exit;
}
if (!$requests) {
    return;
}
$approveUrl = appBaseUrl() . '/modules/users/index.php';
$allCenters = getScopedCenters();
$allOrganizations = isAdmin() ? getDbConnection()->query('SELECT id, name FROM organizations ORDER BY name')->fetchAll() : [];
?>
<section id="pending" class="rounded-2xl border-2 border-amber-300 bg-amber-50 p-4 sm:p-5">
    <h2 class="flex items-center gap-2 text-lg font-bold text-amber-950"><i data-lucide="user-check" class="h-5 w-5"></i><?= t('%s people are waiting for approval', num(count($requests))) ?></h2>
    <ul class="mt-3 space-y-3">
        <?php foreach ($requests as $person): ?>
            <?php
            $asked = requestDetails($person);
            $isTeacherRequest = (int) $person['role_id'] === ROLE_TEACHER;
            $needsPlace = $isTeacherRequest ? empty($person['center_id']) : (int) $person['role_id'] === ROLE_ORG_HEAD && empty($person['organization_id']);
            $newLabel = $isTeacherRequest ? t('Open a new school: %s', $asked['school']) : t('Open a new organization: %s', $asked['school']);
            ?>
            <li class="rounded-xl border border-amber-200 bg-white p-4">
                <p class="font-bold text-slate-900"><?= e($person['name']) ?> <span class="font-normal text-slate-600">· <?= e(t($person['role_name'])) ?></span></p>
                <p class="mt-0.5 text-sm text-slate-600"><?= e(implode(' · ', array_filter([$asked['school'], $asked['place'], dateText($person['created_at'])]))) ?></p>
                <?php if ($person['phone']): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $person['phone'])) ?>" class="inline-flex min-h-[44px] items-center gap-2 text-sm font-semibold text-emerald-800"><i data-lucide="phone" class="h-4 w-4"></i><?= e($person['phone']) ?></a><?php endif; ?>
                <form method="post" action="<?= $approveUrl ?>" class="mt-1">
                    <?= csrfField() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= (int) $person['id'] ?>">
                    <?php if ($needsPlace): ?>
                        <p class="text-sm text-slate-700"><?= $isTeacherRequest ? t('Approving also opens the school “%s”.', e($asked['school'])) : t('Approving also opens the organization “%s”.', e($asked['school'])) ?></p>
                        <details class="mt-1">
                            <summary class="cursor-pointer py-2 text-sm font-semibold text-emerald-800"><?= t('Change this') ?></summary>
                            <div class="grid gap-3 pb-3 pt-1 sm:grid-cols-3">
                                <label class="text-sm font-medium"><?= t('Name') ?><input name="place_name" maxlength="150" value="<?= e($asked['school']) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                                <?php if ($isTeacherRequest): ?><label class="text-sm font-medium"><?= t('Or an existing school') ?><select name="center_id" class="mt-1 <?= UI_INPUT ?>"><?= options($allCenters, null, $newLabel) ?></select></label><?php endif; ?>
                                <?php if ($allOrganizations): ?><label class="text-sm font-medium"><?= t('Organization') ?><select name="organization_id" class="mt-1 <?= UI_INPUT ?>"><?= options($allOrganizations, null, $isTeacherRequest ? t('None, an independent school') : $newLabel) ?></select></label><?php endif; ?>
                            </div>
                        </details>
                    <?php endif; ?>
                    <button class="mt-2 w-full sm:w-auto <?= UI_BTN ?>"><i data-lucide="check" class="h-5 w-5"></i><?= t('Approve') ?></button>
                </form>
                <form method="post" action="<?= $approveUrl ?>" class="mt-2" onsubmit="return confirm(<?= tj('Refuse this request? It will be deleted.') ?>);"><?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $person['id'] ?>"><button class="w-full sm:w-auto <?= UI_BTN_DANGER ?>"><?= t('Refuse') ?></button></form>
            </li>
        <?php endforeach; ?>
    </ul>
</section>