<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/ui.php';
require_once __DIR__ . '/includes/site_content.php';

$base = appBaseUrl();
$signedIn = !empty($_SESSION['user_id']);
$counts = homeCounts();
$programs = getContentBlocks('program', true) ?: defaultPrograms();
$faqs = siteFlag('faq_active') ? (getContentBlocks('faq', true) ?: defaultFaqs()) : [];
$stats = getContentBlocks('stat', true);
$levels = siteFlag('learning_intro_active') ? getContentBlocks('level', true) : [];
$gallery = siteFlag('gallery_active') ? array_slice(getContentBlocks('gallery', true), 0, 12) : [];
$news = siteFlag('updates_active') ? array_slice(getContentBlocks('update', true), 0, 6) : [];
$voices = siteFlag('testimonials_active') ? array_slice(getContentBlocks('testimonial', true), 0, 6) : [];
$isWebLink = fn(?string $url): bool => preg_match('~^https?://~i', (string) $url) === 1;

$people = [
    ['building-2', tr('সংগঠন', 'Organization'), tr('নিজের সব গীতা স্কুল, শিক্ষক আর তহবিল দেখে।', 'Sees all of its Gita schools, teachers and funds.')],
    ['clipboard-check', tr('ফিল্ড পরিদর্শক', 'Field inspector'), tr('স্কুলে গিয়ে পড়ানোর মান দেখেন, কী ঠিক করতে হবে লিখে দেন।', 'Visits schools, rates the teaching and notes what to fix.')],
    ['presentation', tr('শিক্ষক', 'Teacher'), tr('হাজিরা নেন, পাঠ লেখেন, কাজ দেন আর নম্বর দেন।', 'Takes attendance, records lessons, gives tasks and marks.')],
    ['graduation-cap', tr('শিক্ষার্থী', 'Student'), tr('নিজের হাজিরা, নম্বর আর ধাপে ধাপে শেখার পাঠ দেখে।', 'Sees attendance, marks and step-by-step lessons.')],
];
$spending = [
    ['music', tr('হারমোনিয়াম ও তবলা', 'Harmonium and tabla')],
    ['volume-2', tr('সাউন্ড সিস্টেম', 'Sound system')],
    ['pencil', tr('খাতা ও কলম', 'Notebooks and pens')],
    ['copy', tr('ফটোকপি শিট', 'Photocopied sheets')],
];

$metaDescription = setting('app_tagline', tr(
    'বাংলাদেশের গ্রাম ও পাড়ার গীতা স্কুলের জন্য সফটওয়্যার: শুক্রবারের ক্লাস, হাজিরা, পাঠ, প্রণামি, ভর্তি ফি, পরিদর্শন ও বিভাগভিত্তিক মানচিত্র।',
    'Software for neighbourhood Gita schools in Bangladesh: Friday classes, attendance, lessons, offerings, admission fees, inspections and a map by division.'
));
$pageTitle = appName() . ' | ' . tr('গীতা স্কুল পরিচালনার সফটওয়্যার', 'Gita school management software');
$publicPage = true;
$jsonLd = ['@context' => 'https://schema.org', '@graph' => array_values(array_filter([
    ['@type' => 'Organization', '@id' => siteUrl('/#org'), 'name' => setting('copyright_owner', tr('সনাতনী সাহিত্য সমাজ', 'Sanatani Sahitto Samaj')), 'url' => siteUrl('/'), 'logo' => siteUrl('/assets/img/icon-512.png')],
    ['@type' => 'WebSite', 'name' => appName(), 'url' => siteUrl('/'), 'inLanguage' => lang(), 'publisher' => ['@id' => siteUrl('/#org')]],
    ['@type' => 'SoftwareApplication', 'name' => appName(), 'applicationCategory' => 'EducationalApplication', 'operatingSystem' => 'Web', 'description' => $metaDescription, 'areaServed' => 'Bangladesh'],
    $faqs ? ['@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f['title'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['body']]], $faqs)] : null,
]))];
require __DIR__ . '/includes/header.php';
?>
<main class="public flex-1 bg-white">
    <section class="bg-emerald-950 text-white">
        <div class="mx-auto grid max-w-6xl gap-8 px-4 pb-12 pt-8 sm:px-6 lg:grid-cols-2 lg:items-center lg:gap-12 lg:py-16">
            <div class="order-2 lg:order-1">
                <h1 class="text-3xl font-extrabold leading-snug sm:text-4xl sm:leading-snug lg:text-5xl lg:leading-snug"><?= e(siteText('hero_title')) ?></h1>
                <p class="mt-4 max-w-xl text-base leading-relaxed text-emerald-100 sm:text-lg"><?= e(siteText('hero_subtitle')) ?></p>
                <div class="mt-7 flex flex-col gap-3 sm:flex-row">
                    <?php if ($signedIn): ?>
                        <a href="<?= $base ?>/modules/dashboard/index.php" class="btn-saffron"><i data-lucide="layout-dashboard" class="h-5 w-5"></i><?= t('Go to dashboard') ?></a>
                    <?php else: ?>
                        <a href="<?= $base ?>/modules/auth/register.php" class="btn-saffron"><i data-lucide="school" class="h-5 w-5"></i><?= t('Add your school') ?></a>
                        <a href="<?= $base ?>/modules/auth/login.php" class="btn-outline"><i data-lucide="log-in" class="h-5 w-5"></i><?= t('Sign in') ?></a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="order-1 lg:order-2">
                <?php if (setting('hero_image') !== ''): ?>
                    <img src="<?= $base ?>/<?= e(setting('hero_image')) ?>" alt="<?= e(siteText('hero_title')) ?>" fetchpriority="high" class="aspect-[4/3] w-full rounded-3xl object-cover">
                <?php else: ?><?php require __DIR__ . '/includes/hero_art.php'; ?><?php endif; ?>
            </div>
        </div>
    </section>

    <?php if (siteFlag('notice_active') && setting('notice') !== ''): ?>
        <section class="mx-auto max-w-6xl px-4 pt-6 sm:px-6"><div class="flex gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-amber-950"><i data-lucide="megaphone" class="mt-0.5 h-5 w-5 shrink-0"></i><p class="whitespace-pre-line"><?= e(setting('notice')) ?></p></div></section>
    <?php endif; ?>

    <?php if (siteFlag('stats_active') && ($counts['schools'] > 0 || $stats)): ?>
        <section class="mx-auto max-w-6xl px-4 pt-10 sm:px-6" aria-label="<?= t('Numbers') ?>">
            <dl class="grid grid-cols-2 gap-x-4 gap-y-6 text-center sm:grid-cols-4">
                <?php foreach (['schools' => 'Gita schools', 'teachers' => 'Teachers', 'students' => 'Students', 'classes' => 'Classes held', 'week' => 'Schools with a class this week'] as $key => $label): if (($counts[$key] ?? 0) < 1) { continue; } ?>
                    <div class="flex flex-col-reverse"><dt class="text-sm text-slate-600"><?= t($label) ?></dt><dd class="text-3xl font-extrabold text-emerald-900 sm:text-4xl"><?= num($counts[$key]) ?></dd></div>
                <?php endforeach; ?>
                <?php foreach ($stats as $stat): ?><div class="flex flex-col-reverse"><dt class="text-sm text-slate-600"><?= e($stat['title']) ?></dt><dd class="text-3xl font-extrabold text-emerald-900 sm:text-4xl"><?= e($stat['stat_value']) ?></dd></div><?php endforeach; ?>
            </dl>
        </section>
    <?php endif; ?>

    <?php if (siteFlag('about_active')): ?>
        <section class="mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:py-20">
            <div class="grid gap-8 lg:grid-cols-2 lg:items-center">
                <div><h2><?= e(siteText('about_title')) ?></h2><p class="mt-4 whitespace-pre-line leading-relaxed text-slate-700"><?= e(siteText('about_body')) ?></p></div>
                <?php if (setting('about_image') !== ''): ?>
                    <img src="<?= $base ?>/<?= e(setting('about_image')) ?>" alt="<?= e(siteText('about_title')) ?>" loading="lazy" class="aspect-[4/3] w-full rounded-3xl object-cover">
                <?php else: ?>
                    <!-- A sample of the attendance page -->
                    <figure class="mx-auto w-full max-w-sm rounded-3xl border border-emerald-200 bg-emerald-50 p-4" aria-label="<?= tr('হাজিরা পাতার নমুনা', 'Sample of the attendance page') ?>">
                        <div class="rounded-2xl bg-white p-4 shadow-sm">
                            <p class="font-bold text-slate-900"><?= tr('শুক্রবারের হাজিরা', 'Friday attendance') ?></p>
                            <p class="text-sm text-slate-600"><?= tr('আজকের পাঠ: অধ্যায় ২, শ্লোক ৪৭', 'Today: chapter 2, verse 47') ?></p>
                            <ul class="mt-3 divide-y divide-slate-100">
                                <?php foreach ([[tr('শিশু ১', 'Child 1'), tr('পূর্ব পাড়া', 'Purba Para'), true, tr('প্রণামি ৳ ১০', 'Pranami ৳ 10')], [tr('শিশু ২', 'Child 2'), tr('উত্তর পাড়া', 'Uttar Para'), true, tr('চাল আধা কেজি', 'Rice 0.5 kg')], [tr('শিশু ৩', 'Child 3'), tr('পূর্ব পাড়া', 'Purba Para'), false, '']] as [$name, $para, $present, $gift]): ?>
                                    <li class="flex items-center gap-3 py-2.5"><span class="grid h-9 w-9 shrink-0 place-items-center rounded-full border-2 <?= $present ? 'border-emerald-700 bg-emerald-700 text-white' : 'border-slate-300 text-transparent' ?>"><i data-lucide="check" class="h-4 w-4"></i></span><span class="min-w-0 flex-1"><b class="block text-sm"><?= $name ?></b><span class="text-xs text-slate-600"><?= $para ?></span></span><span class="text-xs font-semibold text-amber-800"><?= $gift ?></span></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <figcaption class="mt-3 text-center text-sm text-emerald-900"><?= tr('নামে চাপ দিলেই হাজিরা হয়ে যায়', 'One tap on a name marks the child present') ?></figcaption>
                    </figure>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (siteFlag('programs_active')): ?>
        <section class="bg-amber-50"><div class="mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:py-20">
            <h2><?= e(siteText('programs_title')) ?></h2>
            <?php if (siteText('programs_subtitle') !== ''): ?><p class="mt-2 text-slate-700"><?= e(siteText('programs_subtitle')) ?></p><?php endif; ?>
            <ul class="mt-7 grid gap-x-8 gap-y-6 sm:grid-cols-2">
                <?php foreach ($programs as $item): ?><li class="flex gap-4"><span class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-amber-400 text-[#022c22]"><i data-lucide="<?= e($item['icon'] ?: 'book-open') ?>" class="h-6 w-6"></i></span><div><h3><?= e($item['title']) ?></h3><p class="mt-1 text-slate-700"><?= e($item['body']) ?></p></div></li><?php endforeach; ?>
            </ul>
        </div></section>
    <?php endif; ?>

    <?php if (siteFlag('weekly_program_active') && setting('weekly_program_body') !== ''): ?>
        <section class="mx-auto max-w-6xl px-4 pt-14 sm:px-6"><h2><?= e(siteText('weekly_program_title')) ?></h2><p class="mt-3 whitespace-pre-line leading-relaxed text-slate-700"><?= e(setting('weekly_program_body')) ?></p></section>
    <?php endif; ?>

    <?php if (siteFlag('people_active')): ?>
    <section class="mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:py-20">
        <h2><?= tr('কে কী করেন', 'Who does what') ?></h2>
        <p class="mt-2 max-w-2xl text-slate-700"><?= tr('প্রত্যেকে শুধু নিজের অংশটুকু দেখেন। এক সংগঠনের তথ্য অন্য সংগঠন দেখতে পায় না।', 'Everyone sees only their own part. One organization cannot see the data of another.') ?></p>
        <ol class="people mt-7 grid gap-4 lg:grid-cols-4">
            <?php foreach ($people as [$icon, $name, $text]): ?><li class="relative flex gap-4 rounded-2xl border border-emerald-200 p-4 lg:block"><span class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-emerald-800 text-white"><i data-lucide="<?= $icon ?>" class="h-6 w-6"></i></span><div class="lg:mt-3"><h3><?= $name ?></h3><p class="mt-1 text-slate-700"><?= $text ?></p></div></li><?php endforeach; ?>
        </ol>
    </section>
    <?php endif; ?>

    <?php if ($levels): ?>
        <section class="bg-emerald-50"><div class="mx-auto max-w-6xl px-4 py-14 sm:px-6"><h2><?= tr('ধাপে ধাপে শেখা', 'Learning step by step') ?></h2><ol class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-5"><?php foreach ($levels as $i => $level): ?><li class="rounded-2xl bg-white p-4"><span class="text-2xl font-extrabold text-amber-700"><?= num($i + 1) ?></span><h3 class="mt-1"><?= e($level['title']) ?></h3><p class="mt-1 text-sm text-slate-700"><?= e($level['body']) ?></p></li><?php endforeach; ?></ol></div></section>
    <?php endif; ?>

    <?php if (siteFlag('map_active') && $counts['schools'] > 0): ?>
        <?php $map = require __DIR__ . '/data/bd_map.php'; $names = array_column(getDivisions(), null, 'code'); ?>
        <section class="bg-emerald-50"><div class="mx-auto grid max-w-6xl gap-8 px-4 py-14 sm:px-6 lg:grid-cols-2 lg:items-center lg:py-20">
            <div><h2><?= tr('বাংলাদেশের কোথায় কয়টি গীতা স্কুল', 'Gita schools across Bangladesh') ?></h2>
                <table class="keep-table mt-5 w-full max-w-md text-left"><thead class="text-sm text-slate-600"><tr><th class="py-2 font-semibold"><?= t('Division') ?></th><th class="py-2 text-right font-semibold"><?= t('Gita schools') ?></th></tr></thead><tbody class="divide-y divide-emerald-200">
                    <?php $rows = $counts['divisions']; arsort($rows); foreach ($rows as $code => $n): ?><tr><td class="py-2.5"><?= e(tr($names[$code]['name'] ?? $code, $names[$code]['name_en'] ?? $code)) ?></td><td class="py-2.5 text-right font-bold"><?= num($n) ?></td></tr><?php endforeach; ?>
                </tbody></table></div>
            <svg viewBox="0 0 <?= $map['width'] ?> <?= $map['height'] ?>" class="mx-auto h-auto w-full max-w-sm" role="img" aria-label="<?= tr('বিভাগভিত্তিক গীতা স্কুলের মানচিত্র', 'Map of Gita schools by division') ?>">
                <?php foreach ($map['shapes'] as $code => $shape): ?><path d="<?= $shape['d'] ?>" fill="<?= ($counts['divisions'][$code] ?? 0) > 0 ? '#1d8a60' : '#cfe0d7' ?>" stroke="#fff" stroke-width="1.5"/><?php endforeach; ?>
                <?php foreach ($map['shapes'] as $code => $shape): $n = (int) ($counts['divisions'][$code] ?? 0); if ($n): ?><circle cx="<?= $shape['x'] ?>" cy="<?= $shape['y'] ?>" r="17" fill="#fbbf24"/><text x="<?= $shape['x'] ?>" y="<?= $shape['y'] + 6 ?>" text-anchor="middle" font-size="16" font-weight="700" fill="#0f2d22"><?= num($n) ?></text><?php endif; endforeach; ?>
            </svg>
        </div></section>
    <?php endif; ?>

    <?php if (siteFlag('spending_active')): ?>
    <section class="mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:py-20">
        <h2><?= tr('ভর্তি ফির টাকায় যা কেনা হয়', 'What the admission fee buys') ?></h2>
        <p class="mt-2 max-w-2xl text-slate-700"><?= tr('ক্লাস বিনামূল্যে। ২০২৭ সাল থেকে বছরে একবার ভর্তি ফি থাকতে পারে, আর তার প্রতিটি খরচের হিসাব লেখা থাকে।', 'Classes are free. From 2027 there may be an admission fee once a year, and every expense from it is recorded.') ?></p>
        <ul class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4"><?php foreach ($spending as [$icon, $name]): ?><li class="flex flex-col items-center gap-3 rounded-2xl bg-amber-50 px-3 py-6 text-center font-semibold text-emerald-950"><i data-lucide="<?= $icon ?>" class="h-8 w-8 text-amber-700"></i><?= $name ?></li><?php endforeach; ?></ul>
    </section>
    <?php endif; ?>

    <?php if ($gallery): ?>
        <section class="mx-auto max-w-6xl px-4 pb-14 sm:px-6"><h2><?= e(siteText('gallery_title')) ?></h2><?php if (siteText('gallery_subtitle') !== ''): ?><p class="mt-2 text-slate-700"><?= e(siteText('gallery_subtitle')) ?></p><?php endif; ?><div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4"><?php foreach ($gallery as $photo): ?><figure><img src="<?= $base ?>/<?= e($photo['image']) ?>" alt="<?= e($photo['title']) ?>" loading="lazy" class="aspect-square w-full rounded-2xl object-cover"><?php if ($photo['title']): ?><figcaption class="mt-1.5 text-sm text-slate-700"><?= e($photo['title']) ?></figcaption><?php endif; ?></figure><?php endforeach; ?></div></section>
    <?php endif; ?>

    <?php if ($news): ?>
        <section class="mx-auto max-w-6xl px-4 pb-14 sm:px-6"><h2><?= e(siteText('updates_title')) ?></h2><?php if (siteText('updates_subtitle') !== ''): ?><p class="mt-2 text-slate-700"><?= e(siteText('updates_subtitle')) ?></p><?php endif; ?><div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3"><?php foreach ($news as $item): ?><article class="overflow-hidden rounded-2xl border border-emerald-200"><?php if ($item['image']): ?><img src="<?= $base ?>/<?= e($item['image']) ?>" alt="" loading="lazy" class="aspect-video w-full object-cover"><?php endif; ?><div class="p-4"><p class="text-sm text-slate-600"><?= dateText($item['created_at']) ?></p><h3 class="mt-1"><?= e($item['title']) ?></h3><p class="mt-1 whitespace-pre-line text-slate-700"><?= e($item['body']) ?></p><?php if ($isWebLink($item['link_url'])): ?><a href="<?= e($item['link_url']) ?>" target="_blank" rel="noopener" class="mt-2 inline-flex min-h-[44px] items-center font-semibold text-emerald-800 underline"><?= t('Read more') ?></a><?php endif; ?></div></article><?php endforeach; ?></div></section>
    <?php endif; ?>

    <?php if ($voices): ?>
        <section class="bg-amber-50"><div class="mx-auto max-w-6xl px-4 py-14 sm:px-6"><h2><?= e(siteText('testimonials_title')) ?></h2><?php if (siteText('testimonials_subtitle') !== ''): ?><p class="mt-2 text-slate-700"><?= e(siteText('testimonials_subtitle')) ?></p><?php endif; ?><div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3"><?php foreach ($voices as $item): ?><figure class="rounded-2xl bg-white p-5"><blockquote class="leading-relaxed text-slate-800"><?= e($item['body']) ?></blockquote><figcaption class="mt-4 flex items-center gap-3"><?php if ($item['image']): ?><img src="<?= $base ?>/<?= e($item['image']) ?>" alt="" loading="lazy" class="h-11 w-11 rounded-full object-cover"><?php endif; ?><span><b class="block"><?= e($item['title']) ?></b><span class="text-sm text-slate-600"><?= e($item['subtitle']) ?></span></span></figcaption></figure><?php endforeach; ?></div></div></section>
    <?php endif; ?>

    <?php if ($faqs): ?>
        <section class="mx-auto max-w-3xl px-4 pb-14 pt-4 sm:px-6 <?= $voices ? 'pt-14' : '' ?>"><h2><?= e(siteText('faq_title')) ?></h2><div class="mt-5 divide-y divide-emerald-200 border-y border-emerald-200"><?php foreach ($faqs as $faq): ?><details class="faq group"><summary class="flex min-h-[56px] cursor-pointer items-center justify-between gap-3 py-3 font-bold text-emerald-950"><?= e($faq['title']) ?><i data-lucide="chevron-down" class="h-5 w-5 shrink-0 transition group-open:rotate-180"></i></summary><p class="whitespace-pre-line pb-5 leading-relaxed text-slate-700"><?= e($faq['body']) ?></p></details><?php endforeach; ?></div></section>
    <?php endif; ?>

    <?php if (siteFlag('support_active')): ?>
        <section class="bg-amber-50"><div class="mx-auto max-w-3xl px-4 py-14 text-center sm:px-6"><h2><?= e(siteText('support_title')) ?></h2><p class="mt-3 whitespace-pre-line text-slate-700"><?= e(siteText('support_body')) ?></p><?php if (setting('support_bkash') !== ''): ?><p class="mt-4 text-lg font-bold"><?= t('bKash') ?>: <?= e(setting('support_bkash')) ?></p><?php endif; ?><?php if (setting('support_bank') !== ''): ?><p class="mt-2 font-semibold"><?= e(setting('support_bank')) ?></p><?php endif; ?></div></section>
    <?php endif; ?>

    <?php if (!$signedIn && siteFlag('join_active')): ?>
        <section class="bg-emerald-950 text-white"><div class="mx-auto max-w-3xl px-4 py-14 text-center sm:px-6"><h2 class="!text-white"><?= tr('আপনার পাড়াতেও কি গীতা স্কুল আছে?', 'Is there a Gita school in your neighbourhood?') ?></h2><p class="mt-3 text-emerald-100"><?= tr('শিক্ষক বা সংগঠন, যে কেউ আবেদন করতে পারেন।', 'Teachers and organizations can both apply.') ?></p><a href="<?= $base ?>/modules/auth/register.php" class="btn-saffron mt-6"><i data-lucide="school" class="h-5 w-5"></i><?= t('Add your school') ?></a></div></section>
    <?php endif; ?>

    <?php if (setting('contact_address') . setting('contact_phone') . setting('contact_email') !== ''): ?>
        <section class="mx-auto max-w-6xl px-4 py-12 sm:px-6"><h2><?= t('Contact') ?></h2><address class="mt-4 flex flex-col gap-2 not-italic text-slate-800 sm:flex-row sm:flex-wrap sm:gap-8">
            <?php if (setting('contact_phone') !== ''): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', setting('contact_phone'))) ?>" class="inline-flex min-h-[44px] items-center gap-2"><i data-lucide="phone" class="h-5 w-5 text-emerald-700"></i><?= e(setting('contact_phone')) ?></a><?php endif; ?>
            <?php if (setting('contact_email') !== ''): ?><a href="mailto:<?= e(setting('contact_email')) ?>" class="inline-flex min-h-[44px] items-center gap-2"><i data-lucide="mail" class="h-5 w-5 text-emerald-700"></i><?= e(setting('contact_email')) ?></a><?php endif; ?>
            <?php if (setting('contact_address') !== ''): ?><span class="inline-flex min-h-[44px] items-center gap-2"><i data-lucide="map-pin" class="h-5 w-5 text-emerald-700"></i><?= e(setting('contact_address')) ?></span><?php endif; ?>
        </address></section>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
