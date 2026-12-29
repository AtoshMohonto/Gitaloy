<?php
$base = appBaseUrl();
$social = array_filter(SOCIAL_LINKS, fn($name) => preg_match('~^https?://~i', setting('social_' . $name)) === 1, ARRAY_FILTER_USE_KEY);
$whatsapp = adminWhatsapp();
$phone = setting('contact_whatsapp') ?: setting('contact_phone');
$developer = setting('developer_name', 'SohojWeb');
$developerUrl = setting('developer_url', 'https://sohojweb.com');
$developerLogo = str_contains($developerUrl, 'sohojweb.com');
$owner = setting('copyright_owner', tr('সনাতনী সাহিত্য সমাজ', 'Sanatani Sahitto Samaj'));
?>
        <footer class="site-footer no-print border-t border-emerald-100 bg-white px-4 py-6 text-center text-sm text-slate-600">
            <p class="font-bold text-emerald-950"><?= htmlspecialchars(appName()) ?></p>
            <?php if (setting('footer_text') !== ''): ?><p class="mt-1"><?= htmlspecialchars(setting('footer_text')) ?></p><?php endif; ?>
            <nav class="mt-2 flex flex-wrap items-center justify-center" aria-label="<?= t('Footer') ?>">
                <a href="<?= $base ?>/privacy.php" class="inline-flex min-h-[44px] items-center px-3 hover:text-emerald-800 hover:underline"><?= t('Privacy') ?></a>
                <a href="<?= $base ?>/terms.php" class="inline-flex min-h-[44px] items-center px-3 hover:text-emerald-800 hover:underline"><?= t('Terms') ?></a>
                <?php if (empty($_SESSION['user_id'])): ?>
                    <a href="<?= $base ?>/modules/auth/login.php" class="inline-flex min-h-[44px] items-center px-3 hover:text-emerald-800 hover:underline"><?= t('Admin login') ?></a>
                <?php endif; ?>
                <button type="button" data-install class="inline-flex min-h-[44px] items-center gap-2 px-3 font-semibold text-emerald-800 hover:underline"><i data-lucide="smartphone" class="h-4 w-4"></i><?= t('Download the app') ?></button>
            </nav>
            <?php if ($social): ?>
                <div class="flex flex-wrap items-center justify-center gap-1">
                    <?php foreach ($social as $name => [$label, $icon]): ?><a href="<?= htmlspecialchars(setting('social_' . $name)) ?>" target="_blank" rel="noopener" class="grid h-11 w-11 place-items-center rounded-full text-emerald-800 hover:bg-emerald-50" aria-label="<?= $label ?>" title="<?= $label ?>"><i data-lucide="<?= $icon ?>" class="h-5 w-5"></i></a><?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div class="flex flex-wrap items-center justify-center gap-x-3">
                <p>© <?= num(date('Y')) ?> <?= htmlspecialchars($owner) ?></p>
                <?php if ($whatsapp !== ''): ?><a href="<?= htmlspecialchars($whatsapp) ?>" target="_blank" rel="noopener" class="inline-flex min-h-[44px] items-center gap-2 px-2 font-semibold text-emerald-800 hover:underline" aria-label="<?= t('Write to us on WhatsApp') ?>"><?= whatsappIcon() ?><?= htmlspecialchars(preg_match('~^https?:~i', $phone) ? 'WhatsApp' : num($phone)) ?></a><?php endif; ?>
            </div>
            <?php if (preg_match('~^https?://~i', $developerUrl)): ?>
                <a href="<?= htmlspecialchars($developerUrl) ?>" target="_blank" rel="noopener" class="mt-1 inline-flex min-h-[44px] items-center gap-2 text-xs hover:underline"><?= t('Designed and developed by') ?>
                    <?php if ($developerLogo): ?><img src="<?= asset('assets/img/sohojweb.webp') ?>" alt="" width="44" height="28" loading="lazy" class="h-7 w-auto"><?php endif; ?><b class="text-sm text-emerald-800"><?= htmlspecialchars($developer) ?></b></a>
            <?php else: ?><p class="mt-1 text-xs"><?= t('Designed and developed by') ?> <b><?= htmlspecialchars($developer) ?></b></p><?php endif; ?>
        </footer>
    </div>
    <dialog id="install-help" class="w-[calc(100%-2rem)] max-w-md rounded-2xl bg-white p-6 text-slate-800 shadow-lg backdrop:bg-emerald-950/60">
        <h2 class="text-lg font-bold text-slate-900"><?= t('Keep %s on your phone or computer', htmlspecialchars(appName())) ?></h2>
        <ol data-for="ios" class="mt-3 hidden list-decimal space-y-2 pl-5 text-sm"><li><?= t('Open this site in Safari.') ?></li><li><?= t('Press the Share button (a square with an arrow).') ?></li><li><?= t('Choose “Add to Home Screen”, then “Add”.') ?></li></ol>
        <ol data-for="android" class="mt-3 hidden list-decimal space-y-2 pl-5 text-sm"><li><?= t('Open this site in Chrome.') ?></li><li><?= t('Press the three dots at the top.') ?></li><li><?= t('Choose “Install app” or “Add to Home screen”.') ?></li></ol>
        <ol data-for="desktop" class="mt-3 hidden list-decimal space-y-2 pl-5 text-sm"><li><?= t('Open this site in Chrome or Edge.') ?></li><li><?= t('Press the install sign at the end of the address bar, or open the browser menu.') ?></li><li><?= t('Choose “Install”.') ?></li></ol>
        <form method="dialog" class="mt-5"><button class="inline-flex min-h-[44px] w-full items-center justify-center rounded-xl bg-emerald-700 px-5 text-sm font-bold text-white hover:bg-emerald-800"><?= t('Understood') ?></button></form>
    </dialog>
    <div id="toast-root" class="fixed bottom-24 right-4 z-[60] space-y-2" aria-live="polite"></div>
    <script src="<?= asset('assets/js/icons.js') ?>" data-full="<?= asset('assets/js/vendor/lucide.min.js') ?>" id="icon-script"></script>
    <script src="<?= asset('assets/js/app.js') ?>" data-base="<?= $base ?>" data-user="<?= (int) ($_SESSION['user_id'] ?? 0) ?>" <?= !empty($_SESSION['user_id']) && hasPermission('attendance.manage') ? 'data-offline="' . asset('assets/js/offline.js') . '"' : '' ?> id="app-script"></script>
</body>
</html>
