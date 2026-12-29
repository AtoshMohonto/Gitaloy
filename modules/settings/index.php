<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/ui.php';

requirePermission('settings.manage');

// key => [label, input type, hint]
$fields = [
    'Site' => [
        'app_name' => ['Site name', 'text', appName()],
        'app_tagline' => ['Short description for Google', 'text', ''],
    ],
    'Contact and social media' => [
        'contact_whatsapp' => ['WhatsApp number of the admin', 'tel', '01XXXXXXXXX'],
        'contact_phone' => ['Contact phone', 'tel', ''],
        'contact_email' => ['Contact email', 'email', ''],
        'contact_address' => ['Address', 'text', ''],
    ],
    'Admission' => [
        'admission_fee' => ['Admission fee for all schools (Tk)', 'number', '0'],
    ],
    'Footer' => [
        'footer_text' => ['Line under the site name', 'text', ''],
        'copyright_owner' => ['Copyright owner', 'text', tr('সনাতনী সাহিত্য সমাজ', 'Sanatani Sahitto Samaj')],
        'developer_name' => ['Developer name', 'text', 'SohojWeb'],
        'developer_url' => ['Developer website', 'url', 'https://sohojweb.com'],
    ],
];

foreach (SOCIAL_LINKS as $name => [$label, , $example]) {
    $fields['Contact and social media']['social_' . $name] = [$label, 'url', $example];
}

[$success, $error] = handlePost(function () use ($fields): string {
    if (postText('contact_email') !== '' && !filter_var(postText('contact_email'), FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Please enter a valid email.');
    }
    postAmount('admission_fee');
    if (postText('contact_whatsapp') !== '' && whatsappUrl(postText('contact_whatsapp')) === '') {
        throw new RuntimeException('Please write the WhatsApp number like 01712345678, or with + and the country code.');
    }
    foreach (['developer_url', ...array_map(fn($name) => 'social_' . $name, array_keys(SOCIAL_LINKS))] as $key) {
        if (postText($key) !== '' && !preg_match('~^https?://[^\s"<>]+$~i', postText($key, 255))) {
            throw new RuntimeException('A link must start with https://');
        }
    }
    foreach ($fields as $group) {
        foreach (array_keys($group) as $key) {
            saveSetting($key, postText($key, 255));
        }
    }
    logActivity('Updated site settings', 'settings');
    return 'Settings saved.';
});

$hints = [
    'Admission' => 'A school or organization with its own fee uses that one instead. Write 0 if there is no fee.',
    'Contact and social media' => 'These appear at the bottom of every page. An empty one is not shown. People who ask for an account can write to the WhatsApp number.',
    'Site' => 'An empty box uses the text shown in grey.',
];
pageStart(t('Site settings'), t('Administration'), t('Name, contact, admission fee and footer of the whole site.'), 'max-w-3xl');
alerts($success, $error);
?>
<form method="post" class="space-y-5">
    <?= csrfField() ?>
    <?php foreach ($fields as $title => $group): ?>
        <section class="<?= UI_CARD ?>">
            <h2 class="text-lg font-bold text-slate-900"><?= t($title) ?></h2>
            <?php if (isset($hints[$title])): ?><p class="mt-1 text-sm text-slate-600"><?= t($hints[$title]) ?></p><?php endif; ?>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <?php foreach ($group as $key => [$label, $type, $hint]): ?>
                    <label class="block text-sm font-medium"><?= t($label) ?><input name="<?= $key ?>" type="<?= $type ?>" <?= $type === 'number' ? 'min="0" step="1" inputmode="decimal"' : 'maxlength="255"' ?> placeholder="<?= e($hint) ?>" value="<?= e($error !== null ? postText($key, 255) : setting($key)) ?>" class="mt-1 <?= UI_INPUT ?>"></label>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    <button class="<?= UI_BTN ?>"><?= t('Save settings') ?></button>
</form>
<?php pageEnd(); ?>
