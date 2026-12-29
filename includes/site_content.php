<?php
/**
 * First texts of the public pages, in both languages. The admin can replace each
 * one under Admin > Frontend Content; until then these are shown.
 */
function siteDefaults(): array
{
    return [
        'login_title' => tr('গীতালয়ে স্বাগতম', 'Welcome to Gitaloy'),
        'login_subtitle' => tr('আপনার ইউজারনেম আর পাসওয়ার্ড দিয়ে প্রবেশ করুন।', 'Sign in with your username and password.'),
        'login_button' => tr('প্রবেশ করুন', 'Sign in'),
        'announcement' => '',
        'hero_title' => tr('প্রতি শুক্রবার, পাড়ায় পাড়ায় গীতা শিক্ষা', 'Gita lessons every Friday, in every neighbourhood'),
        'hero_subtitle' => tr(
            'গ্রামের শিশুরা একসঙ্গে বসে গীতার শ্লোক, তার অর্থ, ভজন আর নৈতিকতা শেখে। গীতালয় সেই স্কুলগুলোর হাজিরা, পাঠ, প্রণামি ও খরচের হিসাব এক জায়গায় রাখে।',
            'Village children sit together to learn verses of the Gita, their meaning, bhajans and good conduct. Gitaloy keeps the attendance, lessons, offerings and expenses of those schools in one place.'
        ),
        'hero_image' => '',
        'notice' => '',
        'notice_active' => '1',
        'weekly_program_title' => tr('শুক্রবারের ক্লাস', 'The Friday class'),
        'weekly_program_body' => '',
        'weekly_program_active' => '0',
        'site_logo' => '',
        'site_favicon' => '',
        'about_title' => tr('গীতালয় কী?', 'What is Gitaloy?'),
        'about_body' => tr(
            "গীতালয় বাংলাদেশের গ্রাম ও পাড়াভিত্তিক গীতা স্কুলের জন্য তৈরি একটি সফটওয়্যার। মন্দিরের আঙিনা, নাটমন্দির বা কারও উঠানে শিশুরা জড়ো হয়, একজন শিক্ষক তাদের গীতা পড়ান।\n\nকে এল, কোন পাড়া থেকে এল, কী শেখানো হলো, কে প্রণামি বা চাল দিল, হারমোনিয়াম-তবলা বা খাতা-কলমে কত খরচ হলো—শিক্ষক মোবাইলেই সব লিখে রাখেন। সংগঠন আর ফিল্ড পরিদর্শক দূর থেকেও দেখতে পান কোন স্কুল কেমন চলছে।",
            "Gitaloy is software for neighbourhood Gita schools in Bangladesh. Children gather in a temple courtyard or someone's yard, and a teacher teaches them the Gita.\n\nWho came, from which para, what was taught, who offered pranami or rice, and what was spent on a harmonium, tabla or notebooks: the teacher writes it all down on a phone. The organization and its field inspectors can see from anywhere how each school is doing."
        ),
        'about_image' => '',
        'about_active' => '1',
        'learning_intro_active' => '1',
        'stats_active' => '1',
        'people_active' => '1',
        'map_active' => '1',
        'spending_active' => '1',
        'join_active' => '1',
        'programs_title' => tr('শিশুরা যা শেখে', 'What the children learn'),
        'programs_subtitle' => '',
        'programs_active' => '1',
        'gallery_title' => tr('স্কুলের ছবি', 'Photos from the schools'),
        'gallery_subtitle' => '',
        'gallery_active' => '1',
        'updates_title' => tr('নতুন খবর', 'Latest news'),
        'updates_subtitle' => '',
        'updates_active' => '1',
        'testimonials_title' => tr('তাঁরা যা বলেন', 'What people say'),
        'testimonials_subtitle' => '',
        'testimonials_active' => '1',
        'faq_title' => tr('সাধারণ প্রশ্ন', 'Common questions'),
        'faq_active' => '1',
        'support_title' => tr('পাশে দাঁড়ান', 'Support a school'),
        'support_body' => tr(
            'আপনার সহায়তায় গীতা বই, খাতা-কলম, হারমোনিয়াম আর তবলা কেনা হয়।',
            'Your support buys Gita books, notebooks, pens, harmoniums and tablas.'
        ),
        'support_bkash' => '',
        'support_bank' => '',
        'support_active' => '0',
        'contact_address' => '',
        'social_facebook' => '',
        'social_youtube' => '',
        'social_whatsapp' => '',
        'social_instagram' => '',
    ];
}

/** Text of the public site: what the admin wrote, or the first text. */
function siteText(string $key): string
{
    return setting($key, siteDefaults()[$key] ?? '');
}

/** Switches keep "0" as a real answer, so they cannot go through setting(). */
function siteFlag(string $key): bool
{
    return (getSettings()[$key] ?? siteDefaults()[$key] ?? '0') === '1';
}

/** Cards shown until the admin adds their own under Content Blocks. */
function defaultPrograms(): array
{
    return [
        ['icon' => 'book-open', 'title' => tr('গীতা পাঠ', 'Reading the Gita'), 'body' => tr('শুদ্ধ উচ্চারণে শ্লোক পড়া আর মুখস্থ করা।', 'Reading and memorising verses with correct pronunciation.')],
        ['icon' => 'lightbulb', 'title' => tr('শ্লোকের অর্থ', 'Meaning of the verses'), 'body' => tr('সহজ বাংলায় অর্থ, আর রোজকার জীবনে তার ব্যবহার।', 'The meaning in simple words, and how to use it in daily life.')],
        ['icon' => 'music', 'title' => tr('ভজন ও কীর্তন', 'Bhajan and kirtan'), 'body' => tr('হারমোনিয়াম আর তবলার সঙ্গে একসঙ্গে গান।', 'Singing together with harmonium and tabla.')],
        ['icon' => 'heart-handshake', 'title' => tr('নৈতিক শিক্ষা', 'Good conduct'), 'body' => tr('সত্য বলা, বড়দের সম্মান, সবার প্রতি দয়া।', 'Truthfulness, respect for elders and kindness to all.')],
    ];
}

function defaultFaqs(): array
{
    return [
        ['title' => tr('গীতা স্কুলে পড়তে কি টাকা লাগে?', 'Does a Gita school cost money?'),
            'body' => tr('শুক্রবারের ক্লাস বিনামূল্যে। ২০২৭ সাল থেকে বছরে একবার ভর্তি ফি নেওয়া হতে পারে; ফি কত হবে, তা স্কুল বা সংগঠন ঠিক করে।', 'The Friday class is free. From 2027 there may be an admission fee once a year; the school or its organization decides the amount.')],
        ['title' => tr('ভর্তি ফির টাকা কোথায় খরচ হয়?', 'Where does the admission fee go?'),
            'body' => tr('হারমোনিয়াম, তবলা, সাউন্ড সিস্টেম, খাতা-কলম আর ফটোকপি শিট কেনায়। প্রতিটি খরচ গীতালয়ে লেখা থাকে।', 'It buys harmoniums, tablas, a sound system, notebooks, pens and photocopied sheets. Every expense is written down in Gitaloy.')],
        ['title' => tr('প্রণামি বা চাল দেওয়া কি বাধ্যতামূলক?', 'Must children give pranami or rice?'),
            'body' => tr('না। যার ইচ্ছা সে দেয়, না দিলেও ক্লাসে কোনো অসুবিধা নেই।', 'No. Only those who wish to give do so, and nobody misses class for not giving.')],
        ['title' => tr('আমার পাড়ায় গীতা স্কুল চালাই, কীভাবে যোগ দেব?', 'I run a Gita school. How do I join?'),
            'body' => tr('“স্কুল যুক্ত করুন” চেপে শিক্ষক বা সংগঠন হিসেবে আবেদন করুন। অ্যাডমিন অনুমোদন দিলে মোবাইল থেকেই হাজিরা নেওয়া শুরু করতে পারবেন।', 'Press “Add your school” and apply as a teacher or an organization. Once the admin approves, you can start taking attendance from your phone.')],
        ['title' => tr('একটি সংগঠন কি অনেকগুলো স্কুল চালাতে পারে?', 'Can one organization run many schools?'),
            'body' => tr('হ্যাঁ। সংগঠনের প্রধান নিজের সব স্কুল, শিক্ষক ও পরিদর্শককে এক অ্যাকাউন্ট থেকে দেখেন। অন্য সংগঠনের তথ্য তিনি দেখতে পান না।', 'Yes. The organization head sees all of their own schools, teachers and inspectors from one account, and cannot see the data of other organizations.')],
        ['title' => tr('অভিভাবক কি সন্তানের অগ্রগতি দেখতে পারেন?', 'Can guardians see how their child is doing?'),
            'body' => tr('পারেন। শিক্ষক শিক্ষার্থীর জন্য লগইন তৈরি করে দিলে হাজিরা, নম্বর আর ফির হিসাব দেখা যায়।', 'Yes. When the teacher creates a login for the student, attendance, marks and fees can be seen there.')],
    ];
}

/** Numbers for the home page, counted at most once every ten minutes. */
function homeCounts(): array
{
    $cached = json_decode(getSettings()['cache_home'] ?? '', true);
    if (is_array($cached) && ($cached['time'] ?? 0) > time() - 600) {
        return $cached;
    }
    $pdo = getDbConnection();
    $counts = [
        'time' => time(),
        'schools' => (int) $pdo->query('SELECT COUNT(*) FROM centers WHERE is_active = 1')->fetchColumn(),
        'students' => (int) $pdo->query("SELECT COUNT(*) FROM students WHERE status = 'Active'")->fetchColumn(),
        'teachers' => (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 1 AND role_id = ' . ROLE_TEACHER)->fetchColumn(),
        'classes' => (int) $pdo->query('SELECT COUNT(*) FROM sessions')->fetchColumn(),
        'week' => (int) $pdo->query('SELECT COUNT(DISTINCT center_id) FROM sessions WHERE session_date BETWEEN CURDATE() - INTERVAL 6 DAY AND CURDATE()')->fetchColumn(),
        'divisions' => $pdo->query(
            'SELECT dv.code, COUNT(c.id) FROM divisions dv
             LEFT JOIN districts d ON d.division_id = dv.id
             LEFT JOIN upazilas up ON up.district_id = d.id
             LEFT JOIN villages v ON v.upazila_id = up.id
             LEFT JOIN centers c ON c.village_id = v.id AND c.is_active = 1
             WHERE dv.code IS NOT NULL GROUP BY dv.code'
        )->fetchAll(PDO::FETCH_KEY_PAIR),
    ];
    saveSetting('cache_home', json_encode($counts));
    return $counts;
}
