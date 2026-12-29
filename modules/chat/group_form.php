<?php /** Name and people of a group. The page sets $candidates and $group (null = new). */ ?>
<?php $in = $group ? array_map('intval', array_column($group['people'], 'id')) : []; ?>
<form method="post" class="mt-3 space-y-3">
    <?= csrfField() ?><input type="hidden" name="action" value="group">
    <label class="block text-sm font-medium"><?= t('Name of the group') ?><input name="title" required maxlength="100" value="<?= e($group['title'] ?? '') ?>" class="mt-1 <?= UI_INPUT ?>"></label>
    <fieldset><legend class="text-sm font-medium"><?= t('Who is in the group') ?></legend>
        <?php if (!$candidates): ?><p class="mt-2 text-sm text-slate-500"><?= t('Nobody found.') ?></p><?php endif; ?>
        <div class="mt-2 grid max-h-80 gap-x-4 overflow-y-auto rounded-xl border border-emerald-100 p-3 sm:grid-cols-2">
            <?php foreach ($candidates as $person): ?>
                <label class="flex min-h-[44px] items-center gap-3 text-sm"><input type="checkbox" name="users[]" value="<?= (int) $person['id'] ?>" class="h-5 w-5 shrink-0" <?= in_array((int) $person['id'], $in, true) ? 'checked' : '' ?>> <span class="min-w-0"><b class="text-slate-900"><?= e($person['name']) ?></b> <span class="text-xs text-slate-600"><?= e(implode(' · ', array_filter([t((string) $person['role']), $person['place']]))) ?></span></span></label>
            <?php endforeach; ?>
        </div>
    </fieldset>
    <button class="<?= UI_BTN ?>"><?= $group ? t('Save') : t('Make a group') ?></button>
</form>
