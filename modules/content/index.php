<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/site_content.php';

requirePermission('content.manage');

$defaults = siteDefaults();

$toggleKeys = ['notice_active', 'weekly_program_active', 'about_active', 'learning_intro_active', 'stats_active', 'programs_active', 'gallery_active', 'updates_active', 'testimonials_active', 'faq_active', 'support_active', 'people_active', 'map_active', 'spending_active', 'join_active'];

$success = null;
$error = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!validateCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request. Please refresh and try again.';
    } else {
        $current = getSettings();
        foreach ($defaults as $key => $default) {
            if (in_array($key, ['hero_image', 'about_image', 'site_logo', 'site_favicon'], true)) {
                continue;
            }
            if (in_array($key, $toggleKeys, true)) {
                saveSetting($key, isset($_POST[$key]) ? '1' : '0');
                continue;
            }
            $value = trim((string) ($_POST[$key] ?? ($current[$key] ?? '')));
            // An unchanged first text is not stored, so it keeps following the reader's language.
            saveSetting($key, str_replace("\r\n", "\n", $value) === $default ? '' : $value);
        }

        if (isset($_POST['remove_hero_image'])) {
            saveSetting('hero_image', '');
        }
        if (!empty($_FILES['hero_image']['name'])) {
            try {
                saveSetting('hero_image', handleContentImageUpload($_FILES['hero_image'], 'hero'));
            } catch (RuntimeException $e) {
                $error = $e->getMessage();
            }
        }

        if (isset($_POST['remove_about_image'])) {
            saveSetting('about_image', '');
        }
        if (!empty($_FILES['about_image']['name'])) {
            try {
                saveSetting('about_image', handleContentImageUpload($_FILES['about_image'], 'about'));
            } catch (RuntimeException $e) {
                $error = $e->getMessage();
            }
        }

        foreach (['site_logo' => 'logo', 'site_favicon' => 'favicon'] as $settingKey => $fileKey) {
            if (isset($_POST['remove_' . $fileKey])) {
                saveSetting($settingKey, '');
            }
            if (!empty($_FILES[$fileKey]['name'])) {
                try {
                    saveSetting($settingKey, handleContentImageUpload($_FILES[$fileKey], $fileKey));
                } catch (RuntimeException $e) {
                    $error = $e->getMessage();
                }
            }
        }

        logActivity('Updated frontend content', 'content');
        if ($error === null) {
            $success = 'Frontend content saved successfully.';
        }
    }
}

$settings = getSettings();

$pageTitle = 'Frontend Content';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex bg-emerald-50/40">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="min-w-0 flex-1 p-4 sm:p-6 lg:p-10">
        <div class="max-w-7xl mx-auto space-y-6">
            <section>
                <div>
                    <h1 class="text-2xl font-extrabold text-slate-900"><?= t('Frontend Content') ?></h1>
                    <p class="mt-1 max-w-2xl text-sm text-slate-600"><?= t('Control what visitors see on the landing page, the login screen, and the dashboard.') ?></p>
                </div>
            </section>

            <?php if ($success !== null): ?>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800"><?= htmlspecialchars(t($success)) ?></div>
            <?php endif; ?>
            <?php if ($error !== null): ?>
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700"><?= htmlspecialchars(t($error)) ?></div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" class="space-y-6">
                <?= csrfField() ?>
                <nav class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" aria-label="<?= t('Home page content') ?>">
                    <?php foreach (['modules/settings/index.php' => 'Site name, contact and social media', '#identity' => 'Logo', '#hero' => 'Main picture and heading', 'modules/content/blocks.php?section=gallery' => 'Photo gallery', 'modules/content/blocks.php?section=update' => 'News', 'modules/content/blocks.php?section=faq' => 'Common questions'] as $path => $label): ?>
                        <a href="<?= $path[0] === '#' ? $path : appBaseUrl() . '/' . $path ?>" class="inline-flex min-h-[44px] shrink-0 items-center rounded-xl border border-emerald-200 bg-white px-4 text-sm font-semibold text-emerald-900 hover:bg-emerald-50"><?= t($label) ?></a>
                    <?php endforeach; ?>
                </nav>
                <section class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                    <h2 class="text-base font-bold text-slate-800"><?= t('What the home page shows') ?></h2>
                    <p class="mt-1 text-sm text-slate-600"><?= t('Untick a part to hide it, then press Save. Parts without any content stay hidden by themselves.') ?></p>
                    <div class="mt-3 grid gap-x-6 sm:grid-cols-2 lg:grid-cols-3">
                        <?php foreach (['notice_active' => 'Notice board', 'stats_active' => 'Numbers', 'about_active' => 'About section', 'programs_active' => 'What the children learn', 'weekly_program_active' => 'Weekly programs', 'people_active' => 'Who does what',
                            'learning_intro_active' => 'Learning step by step', 'map_active' => 'Map of Bangladesh', 'spending_active' => 'What the admission fee buys', 'gallery_active' => 'Photo gallery', 'updates_active' => 'News', 'testimonials_active' => 'Testimonials',
                            'faq_active' => 'Common questions', 'support_active' => 'Support / Donate', 'join_active' => 'Invitation to add a school'] as $key => $label): ?>
                            <label class="flex min-h-[44px] items-center gap-3 text-sm font-semibold text-slate-800"><input type="checkbox" name="<?= $key ?>" value="1" class="h-5 w-5" <?= siteFlag($key) ? 'checked' : '' ?>> <span><?= t($label) ?></span></label>
                        <?php endforeach; ?>
                    </div>
                </section>                <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                        <h2 id="hero" class="text-base font-bold text-slate-800"><?= t('Landing page hero') ?></h2>
                        <p class="ml-auto text-xs font-medium text-slate-500"><?= t('Shown on the main page everyone sees first') ?></p>
                    </header>
                    <div class="p-5 space-y-4">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500" for="hero_title"><?= t('Hero heading') ?></label>
                            <input id="hero_title" name="hero_title" type="text" value="<?= htmlspecialchars(siteText('hero_title')) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500" for="hero_subtitle"><?= t('Hero subtitle') ?></label>
                            <textarea id="hero_subtitle" name="hero_subtitle" rows="3" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"><?= htmlspecialchars(siteText('hero_subtitle')) ?></textarea>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500" for="hero_image"><?= t('Hero picture') ?></label>
                            <?php if (!empty($settings['hero_image'])): ?>
                                <div class="flex flex-wrap items-center gap-4">
                                    <img src="<?= appBaseUrl() ?>/<?= htmlspecialchars($settings['hero_image']) ?>" alt="<?= t('Current hero picture') ?>" class="h-28 w-48 rounded-xl border border-emerald-100 object-cover">
                                    <label class="inline-flex items-center gap-2 text-sm text-slate-600">
                                        <input type="checkbox" name="remove_hero_image" value="1" class="rounded border-emerald-300 text-emerald-700 focus:ring-emerald-200">
                                        <?= t('Remove current picture') ?>

                                    </label>
                                </div>
                                <p class="mt-2 text-xs text-slate-500"><?= t('Uploading a new picture replaces the current one.') ?></p>
                            <?php else: ?>
                                <p class="mb-2 text-xs text-slate-500"><?= t('No picture yet — upload a JPG, PNG, WebP or GIF.') ?></p>
                            <?php endif; ?>
                            <input id="hero_image" name="hero_image" type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="mt-1 block w-full max-w-sm text-sm text-slate-500 file:mr-3 file:rounded-lg file:border-0 file:bg-emerald-900 file:px-3 file:py-2 file:text-xs file:font-bold file:text-white hover:file:bg-emerald-700">
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                        <h2 class="text-base font-bold text-slate-800"><?= t('About section') ?></h2>
                        <p class="ml-auto text-xs font-medium text-slate-500"><?= t('Tells visitors what the program is') ?></p>
                    </header>
                    <div class="p-5 space-y-4">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500" for="about_title"><?= t('Heading') ?></label>
                            <input id="about_title" name="about_title" type="text" value="<?= htmlspecialchars(siteText('about_title')) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500" for="about_body"><?= t('Body text') ?></label>
                            <textarea id="about_body" name="about_body" rows="5" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"><?= htmlspecialchars(siteText('about_body')) ?></textarea>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500" for="about_image"><?= t('Picture') ?></label>
                            <?php if (!empty($settings['about_image'])): ?>
                                <div class="flex flex-wrap items-center gap-4">
                                    <img src="<?= appBaseUrl() ?>/<?= htmlspecialchars($settings['about_image']) ?>" alt="<?= t('Current about picture') ?>" class="h-28 w-40 rounded-xl border border-emerald-100 object-cover">
                                    <label class="inline-flex items-center gap-2 text-sm text-slate-600">
                                        <input type="checkbox" name="remove_about_image" value="1" class="rounded border-emerald-300 text-emerald-700 focus:ring-emerald-200">
                                        <?= t('Remove current picture') ?>

                                    </label>
                                </div>
                                <p class="mt-2 text-xs text-slate-500"><?= t('Uploading a new picture replaces the current one.') ?></p>
                            <?php else: ?>
                                <p class="mb-2 text-xs text-slate-500"><?= t('No picture yet — upload a JPG, PNG, WebP or GIF.') ?></p>
                            <?php endif; ?>
                            <input id="about_image" name="about_image" type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="mt-1 block w-full max-w-sm text-sm text-slate-500 file:mr-3 file:rounded-lg file:border-0 file:bg-emerald-900 file:px-3 file:py-2 file:text-xs file:font-bold file:text-white hover:file:bg-emerald-700">
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                        <h2 class="text-base font-bold text-slate-800"><?= t('Step-by-Step Learning intro') ?></h2>
                        <a href="<?= appBaseUrl() ?>/modules/content/blocks.php?section=level" class="ml-auto inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 px-3 py-1.5 text-xs font-bold text-emerald-800 hover:bg-emerald-50"><i data-lucide="footprints" class="h-3.5 w-3.5"></i><?= t('Manage the 5 levels') ?></a>
                    </header>
                    <div class="p-5">
                        <p class="mt-2 text-xs text-slate-500"><?= t('Add the 5 level cards (Concept Explorer &rarr; Exam Challenger) from the Content Blocks manager.') ?></p>
                    </div>
                </section>

                <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                        <h2 class="text-base font-bold text-slate-800"><?= t('Stats &amp; counters') ?></h2>
                        <a href="<?= appBaseUrl() ?>/modules/content/blocks.php?section=stat" class="ml-auto inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 px-3 py-1.5 text-xs font-bold text-emerald-800 hover:bg-emerald-50"><i data-lucide="bar-chart-3" class="h-3.5 w-3.5"></i><?= t('Manage stat items') ?></a>
                    </header>
                    <div class="p-5">
                        <p class="mt-2 text-xs text-slate-500"><?= t('Real numbers of schools, teachers and students are always shown. You can add more numbers here.') ?></p>
                    </div>
                </section>

                <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                        <h2 class="text-base font-bold text-slate-800"><?= t('Programs &amp; causes') ?></h2>
                        <a href="<?= appBaseUrl() ?>/modules/content/blocks.php?section=program" class="ml-auto inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 px-3 py-1.5 text-xs font-bold text-emerald-800 hover:bg-emerald-50"><i data-lucide="heart-handshake" class="h-3.5 w-3.5"></i><?= t('Manage program cards') ?></a>
                    </header>
                    <div class="p-5 space-y-4">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-500" for="programs_title"><?= t('Heading') ?></label>
                                <input id="programs_title" name="programs_title" type="text" value="<?= htmlspecialchars(siteText('programs_title')) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-500" for="programs_subtitle"><?= t('Subtitle') ?></label>
                                <input id="programs_subtitle" name="programs_subtitle" type="text" value="<?= htmlspecialchars(siteText('programs_subtitle')) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                            </div>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                        <h2 class="text-base font-bold text-slate-800"><?= t('Gallery') ?></h2>
                        <a href="<?= appBaseUrl() ?>/modules/content/blocks.php?section=gallery" class="ml-auto inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 px-3 py-1.5 text-xs font-bold text-emerald-800 hover:bg-emerald-50"><i data-lucide="image" class="h-3.5 w-3.5"></i><?= t('Manage photos') ?></a>
                    </header>
                    <div class="p-5 space-y-4">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-500" for="gallery_title"><?= t('Heading') ?></label>
                                <input id="gallery_title" name="gallery_title" type="text" value="<?= htmlspecialchars(siteText('gallery_title')) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-500" for="gallery_subtitle"><?= t('Subtitle') ?></label>
                                <input id="gallery_subtitle" name="gallery_subtitle" type="text" value="<?= htmlspecialchars(siteText('gallery_subtitle')) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                            </div>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                        <h2 class="text-base font-bold text-slate-800"><?= t('Latest updates') ?></h2>
                        <a href="<?= appBaseUrl() ?>/modules/content/blocks.php?section=update" class="ml-auto inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 px-3 py-1.5 text-xs font-bold text-emerald-800 hover:bg-emerald-50"><i data-lucide="newspaper" class="h-3.5 w-3.5"></i><?= t('Manage update posts') ?></a>
                    </header>
                    <div class="p-5 space-y-4">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-500" for="updates_title"><?= t('Heading') ?></label>
                                <input id="updates_title" name="updates_title" type="text" value="<?= htmlspecialchars(siteText('updates_title')) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-500" for="updates_subtitle"><?= t('Subtitle') ?></label>
                                <input id="updates_subtitle" name="updates_subtitle" type="text" value="<?= htmlspecialchars(siteText('updates_subtitle')) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                            </div>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                        <h2 class="text-base font-bold text-slate-800"><?= t('Common questions') ?></h2>
                        <a href="<?= appBaseUrl() ?>/modules/content/blocks.php?section=faq" class="ml-auto inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 px-3 py-1.5 text-xs font-bold text-emerald-800 hover:bg-emerald-50"><i data-lucide="circle-help" class="h-3.5 w-3.5"></i><?= t('Manage questions') ?></a>
                    </header>
                    <div class="p-5">
                        <p class="mt-2 text-xs text-slate-500"><?= t('Six ready-made questions are shown until you add your own.') ?></p>
                    </div>
                </section>

                <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                        <h2 class="text-base font-bold text-slate-800"><?= t('Testimonials') ?></h2>
                        <a href="<?= appBaseUrl() ?>/modules/content/blocks.php?section=testimonial" class="ml-auto inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 px-3 py-1.5 text-xs font-bold text-emerald-800 hover:bg-emerald-50"><i data-lucide="quote" class="h-3.5 w-3.5"></i><?= t('Manage testimonials') ?></a>
                    </header>
                    <div class="p-5 space-y-4">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-500" for="testimonials_title"><?= t('Heading') ?></label>
                                <input id="testimonials_title" name="testimonials_title" type="text" value="<?= htmlspecialchars(siteText('testimonials_title')) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-500" for="testimonials_subtitle"><?= t('Subtitle') ?></label>
                                <input id="testimonials_subtitle" name="testimonials_subtitle" type="text" value="<?= htmlspecialchars(siteText('testimonials_subtitle')) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                            </div>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                        <h2 class="text-base font-bold text-slate-800"><?= t('Support / Donate') ?></h2>
                        <p class="ml-auto text-xs font-medium text-slate-500"><?= t('A call-to-action for contributions') ?></p>
                    </header>
                    <div class="p-5 space-y-4">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500" for="support_title"><?= t('Heading') ?></label>
                            <input id="support_title" name="support_title" type="text" value="<?= htmlspecialchars(siteText('support_title')) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500" for="support_body"><?= t('Body text') ?></label>
                            <textarea id="support_body" name="support_body" rows="3" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"><?= htmlspecialchars(siteText('support_body')) ?></textarea>
                        </div>
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-500" for="support_bkash"><?= t('bKash / mobile banking number') ?></label>
                                <input id="support_bkash" name="support_bkash" type="text" value="<?= htmlspecialchars($settings['support_bkash'] ?? '') ?>" placeholder="<?= t('e.g. 01XXXXXXXXX (Personal)') ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-500" for="support_bank"><?= t('Bank account details') ?></label>
                                <input id="support_bank" name="support_bank" type="text" value="<?= htmlspecialchars($settings['support_bank'] ?? '') ?>" placeholder="<?= t('Bank name, account name, account number') ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                            </div>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                        <h2 id="identity" class="text-base font-bold text-slate-800"><?= t('Site identity') ?></h2>
                        <p class="ml-auto text-xs font-medium text-slate-500"><?= t('Logo shown in the header, favicon in the browser tab') ?></p>
                    </header>
                    <div class="p-5 space-y-5">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500"><?= t('Site logo') ?></label>
                            <div class="flex flex-wrap items-center gap-4">
                                <?php if (!empty($settings['site_logo'])): ?>
                                    <img src="<?= appBaseUrl() ?>/<?= htmlspecialchars($settings['site_logo']) ?>" alt="<?= t('Current site logo') ?>" class="h-16 w-16 rounded-xl border border-emerald-100 object-cover">
                                    <label class="inline-flex items-center gap-2 text-sm text-slate-600">
                                        <input type="checkbox" name="remove_logo" value="1" class="rounded border-emerald-300 text-emerald-700 focus:ring-emerald-200">
                                        <?= t('Remove current logo') ?>

                                    </label>
                                <?php else: ?>
                                    <p class="text-xs text-slate-500"><?= t('No logo yet. The standard one is shown.') ?></p>
                                <?php endif; ?>
                                <input aria-label="<?= t('Site logo') ?>" type="file" name="logo" accept="image/jpeg,image/png,image/webp,image/gif" class="rounded-xl border border-emerald-200 px-3 py-2 text-sm text-slate-500">
                            </div>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500"><?= t('Site favicon') ?></label>
                            <div class="flex flex-wrap items-center gap-4">
                                <?php if (!empty($settings['site_favicon'])): ?>
                                    <img src="<?= appBaseUrl() ?>/<?= htmlspecialchars($settings['site_favicon']) ?>" alt="<?= t('Current favicon') ?>" class="h-10 w-10 rounded-lg border border-emerald-100 object-cover">
                                    <label class="inline-flex items-center gap-2 text-sm text-slate-600">
                                        <input type="checkbox" name="remove_favicon" value="1" class="rounded border-emerald-300 text-emerald-700 focus:ring-emerald-200">
                                        <?= t('Remove current favicon') ?>

                                    </label>
                                <?php else: ?>
                                    <p class="text-xs text-slate-500"><?= t('No favicon yet — upload a small square image (PNG).') ?></p>
                                <?php endif; ?>
                                <input aria-label="<?= t('Site favicon') ?>" type="file" name="favicon" accept="image/jpeg,image/png,image/webp,image/gif" class="rounded-xl border border-emerald-200 px-3 py-2 text-sm text-slate-500">
                            </div>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                        <h2 class="text-base font-bold text-slate-800"><?= t('Notice board') ?></h2>
                        <p class="ml-auto text-xs font-medium text-slate-500"><?= t('Shown on the landing page') ?></p>
                    </header>
                    <div class="p-5 space-y-4">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500" for="notice"><?= t('Notice text') ?></label>
                            <textarea id="notice" name="notice" rows="4" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"><?= htmlspecialchars($settings['notice'] ?? '') ?></textarea>
                            <p class="mt-1 text-xs text-slate-500"><?= t('Leave empty to hide the notice board.') ?></p>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                        <h2 class="text-base font-bold text-slate-800"><?= t('Weekly programs') ?></h2>
                        <p class="ml-auto text-xs font-medium text-slate-500"><?= t('Shown on the landing page') ?></p>
                    </header>
                    <div class="p-5 space-y-4">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500" for="weekly_program_title"><?= t('Section heading') ?></label>
                            <input id="weekly_program_title" name="weekly_program_title" type="text" value="<?= htmlspecialchars(siteText('weekly_program_title')) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500" for="weekly_program_body"><?= t('Content') ?></label>
                            <textarea id="weekly_program_body" name="weekly_program_body" rows="4" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"><?= htmlspecialchars($settings['weekly_program_body'] ?? '') ?></textarea>
                            <p class="mt-1 text-xs text-slate-500"><?= t('Describe the weekly program schedule and activities. Leave empty to hide the section.') ?></p>
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                        <h2 class="text-base font-bold text-slate-800"><?= t('Login screen') ?></h2>
                        <p class="ml-auto text-xs font-medium text-slate-500"><?= t('Shown on the sign-in page') ?></p>
                    </header>
                    <div class="p-5 space-y-4">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500" for="login_title"><?= t('Login heading') ?></label>
                            <input id="login_title" name="login_title" type="text" value="<?= htmlspecialchars(siteText('login_title')) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500" for="login_subtitle"><?= t('Login subtitle') ?></label>
                            <input id="login_subtitle" name="login_subtitle" type="text" value="<?= htmlspecialchars(siteText('login_subtitle')) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500" for="login_button"><?= t('Sign-in button label') ?></label>
                            <input id="login_button" name="login_button" type="text" value="<?= htmlspecialchars(siteText('login_button')) ?>" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        </div>
                    </div>
                </section>

                <section class="rounded-2xl border border-emerald-100 bg-white shadow-sm">
                    <header class="flex flex-wrap items-center gap-2 border-b border-emerald-100 px-5 py-4">
                        <h2 class="text-base font-bold text-slate-800"><?= t('Dashboard announcement') ?></h2>
                        <p class="ml-auto text-xs font-medium text-slate-500"><?= t('Shown at the top of the dashboard') ?></p>
                    </header>
                    <div class="p-5 space-y-4">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500" for="announcement"><?= t('Announcement text') ?></label>
                            <textarea id="announcement" name="announcement" rows="4" class="w-full rounded-xl border border-emerald-200 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"><?= htmlspecialchars($settings['announcement'] ?? '') ?></textarea>
                            <p class="mt-1 text-xs text-slate-500"><?= t('Leave empty to hide the announcement banner.') ?></p>
                        </div>
                    </div>
                </section>

                <div class="flex flex-wrap items-center justify-end gap-2 rounded-2xl border border-emerald-100 bg-white px-5 py-4 shadow-sm">
                    <a href="<?= appBaseUrl() ?>/modules/content/blocks.php" class="inline-flex items-center gap-2 rounded-lg border border-emerald-200 px-4 py-2 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-50">
                        <i data-lucide="layout-grid" class="h-4 w-4"></i><?= t('Manage content blocks') ?>

                    </a>
                    <a href="<?= appBaseUrl() ?>/index.php" target="_blank" class="inline-flex items-center gap-2 rounded-lg border border-emerald-200 px-4 py-2 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-50">
                        <i data-lucide="eye" class="h-4 w-4"></i><?= t('Preview landing page') ?>

                    </a>
                    <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-emerald-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-700">
                        <i data-lucide="save" class="h-4 w-4"></i><?= t('Save all content') ?>

                    </button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
