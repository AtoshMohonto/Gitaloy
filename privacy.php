<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

$pageTitle = tr('গোপনীয়তা নীতি', 'Privacy policy');
$canonical = '/privacy.php';
$metaDescription = tr('গীতালয় শিশু, অভিভাবক ও শিক্ষকের কোন তথ্য রাখে, কেন রাখে এবং কে দেখতে পারে।', 'What Gitaloy stores about children, guardians and teachers, why, and who can see it.');
$updated = '2026-12-30';
$sections = [
    [tr('কোন তথ্য রাখা হয়', 'What we store'), tr(
        "শিক্ষার্থী: নাম, অভিভাবকের নাম ও ফোন, জন্মতারিখ, গ্রাম ও পাড়া, শ্রেণি, ছবি (দিলে), হাজিরা, মুখস্থ শ্লোক, নম্বর, ফি ও প্রণামি।\nদাতা: নাম, ফোন, ঠিকানা ও দানের হিসাব।\nশিক্ষক ও কর্মী: নাম, ইউজারনেম, ফোন, ইমেইল এবং তাঁরা কী কাজ করেছেন তার তালিকা (সময় ও আইপি ঠিকানাসহ)।",
        "Students: name, guardian's name and phone, date of birth, village and para, class, photo (if given), attendance, verses known, marks, fees and offerings.\nDonors: name, phone, address and what they gave.\nTeachers and staff: name, username, phone, email and a log of what they did, with the time and IP address."
    )],
    [tr('কেন রাখা হয়', 'Why we store it'), tr('গীতা স্কুলের হাজিরা, পাঠ, তহবিল ও অগ্রগতির হিসাব রাখতে। তথ্য বিক্রি করা হয় না, বিজ্ঞাপনের কাজেও ব্যবহার করা হয় না।', 'To keep the attendance, lessons, funds and progress of the Gita school. We do not sell the data or use it for advertising.')],
    [tr('কে দেখতে পারেন', 'Who can see it'), tr('শিক্ষক শুধু নিজের স্কুলের তথ্য দেখেন। সংগঠনের প্রধান ও পরিদর্শক দেখেন নিজের সংগঠন বা এলাকার স্কুল। শিক্ষার্থী দেখে শুধু নিজের তথ্য। সাইটের অ্যাডমিন সব দেখতে পারেন। হোমপেজে শুধু মোট সংখ্যা দেখানো হয়, কোনো শিশুর নাম নয়।', 'A teacher sees only their own school. Organization heads and inspectors see the schools of their organization or area. A student sees only their own record. The site admin can see everything. The home page shows totals only, never a child’s name.')],
    [tr('শিশুদের তথ্য', 'Children’s data'), tr('শিশুর তথ্য ও ছবি অভিভাবকের সম্মতিতে নেওয়া উচিত। অভিভাবক চাইলে শিক্ষককে বলে তথ্য দেখতে, ঠিক করাতে বা মুছে ফেলতে পারেন।', 'A child’s details and photo should be taken with the guardian’s consent. A guardian may ask the teacher to show, correct or delete them.')],
    [tr('বার্তা', 'Messages'), tr('শিক্ষক ও সংগঠকেরা একে অন্যকে শুধু লেখা পাঠাতে পারেন। কথোপকথনে যাঁরা আছেন, সাইটে শুধু তাঁরাই তা পড়তে পারেন। এক মাস পর বার্তা মুছে যায় এবং ব্যাকআপে রাখা হয় না। শিক্ষার্থীরা এই বার্তায় থাকে না।', 'Teachers and organizers can send each other text only. On the site only the people in a conversation can read it. Messages are deleted after one month and are not kept in backups. Students do not take part.')],
    [tr('ফোনে রাখা তথ্য', 'Data kept on the phone'), tr('ইন্টারনেট ছাড়া হাজিরা নেওয়ার জন্য শিক্ষকের ফোনে শিক্ষার্থীদের নামের তালিকা রাখা হয়। লগআউট করলে তালিকাটি মুছে যায়। না-পাঠানো হাজিরা পাঠানো পর্যন্ত ফোনে থাকে।', 'To take attendance without internet, the list of student names is kept on the teacher’s phone. It is removed at sign-out. Attendance that has not been sent stays on the phone until it is sent.')],
    [tr('কুকি', 'Cookies'), tr('তিনটি কুকি ব্যবহার করা হয়: একটি আপনাকে লগইন রাখে, একটি আপনার ভাষা আর একটি ডার্ক বা লাইট মোড মনে রাখে। অন্য কোনো প্রতিষ্ঠানের ট্র্যাকিং কুকি নেই।', 'We use three cookies: one keeps you signed in, one remembers your language and one remembers dark or light mode. There are no third-party tracking cookies.')],
    [tr('নিরাপত্তা', 'Security'), tr('পাসওয়ার্ড এমনভাবে রাখা হয় যে অ্যাডমিনও তা পড়তে পারেন না। শিক্ষার্থীর কাগজপত্র খুলতে লগইন লাগে।', 'Passwords are stored so that not even the admin can read them. Opening a student’s documents requires signing in.')],
];
require __DIR__ . '/includes/legal_page.php';
