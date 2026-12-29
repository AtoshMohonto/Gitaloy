<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

$pageTitle = tr('ব্যবহারের শর্ত', 'Terms of use');
$canonical = '/terms.php';
$metaDescription = tr('গীতালয় ব্যবহার করার নিয়ম: অ্যাকাউন্ট, শিশুদের তথ্য, ভর্তি ফি ও প্রণামি।', 'The rules for using Gitaloy: accounts, children’s data, admission fees and offerings.');
$updated = '2026-12-29';
$sections = [
    [tr('অ্যাকাউন্ট', 'Accounts'), tr('শিক্ষক ও সংগঠনের অ্যাকাউন্ট অ্যাডমিনের অনুমোদনের পর চালু হয়। নিজের পাসওয়ার্ড কাউকে দেবেন না। ভুল ব্যবহার হলে অ্যাডমিন অ্যাকাউন্ট বন্ধ করতে পারেন।', 'Teacher and organization accounts open after the admin approves them. Do not share your password. The admin may close an account that is misused.')],
    [tr('সঠিক তথ্য', 'Correct information'), tr('হাজিরা, ফি, প্রণামি ও খরচ যা ঘটেছে ঠিক তাই লিখতে হবে। শিশুর তথ্য ও ছবি দেওয়ার আগে অভিভাবকের সম্মতি নিতে হবে।', 'Attendance, fees, offerings and expenses must be recorded as they happened. Get the guardian’s consent before adding a child’s details or photo.')],
    [tr('ক্লাস ও ফি', 'Classes and fees'), tr('শুক্রবারের ক্লাস বিনামূল্যে। স্কুল বা সংগঠন বছরে একবার ভর্তি ফি নিতে পারে। টাকা স্কুল নিজে হাতে নেয়, গীতালয় শুধু হিসাব রাখে; অনলাইনে কোনো টাকা নেওয়া হয় না।', 'Friday classes are free. A school or organization may charge an admission fee once a year. The school collects the money itself; Gitaloy only keeps the account and takes no online payment.')],
    [tr('প্রণামি ও চাল', 'Pranami and rice'), tr('প্রণামি, চাল বা অন্য কিছু দেওয়া সম্পূর্ণ ইচ্ছার ব্যাপার। না দেওয়ার কারণে কোনো শিশুকে ক্লাস থেকে বাদ দেওয়া যাবে না।', 'Giving pranami, rice or anything else is entirely voluntary. No child may be kept out of class for not giving.')],
    [tr('সেবা', 'The service'), tr('সাইট চালু রাখার চেষ্টা করা হয়, তবে রক্ষণাবেক্ষণের জন্য কখনও বন্ধ থাকতে পারে। দরকারি রিপোর্ট প্রিন্ট বা PDF করে রাখুন।', 'We try to keep the site running, but it may be down for maintenance. Keep printed or PDF copies of important reports.')],
    [tr('পরিবর্তন', 'Changes'), tr('শর্ত বদলালে এই পাতায় নতুন তারিখসহ লেখা হবে।', 'If these terms change, the new text and date will appear on this page.')],
];
require __DIR__ . '/includes/legal_page.php';
