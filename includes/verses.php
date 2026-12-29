<?php
/** The Gita has 18 chapters and 700 verses; a teacher marks which ones each student knows by heart. */
require_once __DIR__ . '/helpers.php';

/** [chapter => [name in Bangla, name in English, number of verses]] */
const GITA_CHAPTERS = [
    1 => ['অর্জুনবিষাদ যোগ', 'Arjuna Vishada Yoga', 47],
    2 => ['সাংখ্য যোগ', 'Sankhya Yoga', 72],
    3 => ['কর্ম যোগ', 'Karma Yoga', 43],
    4 => ['জ্ঞান যোগ', 'Jnana Yoga', 42],
    5 => ['কর্মসন্ন্যাস যোগ', 'Karma Sannyasa Yoga', 29],
    6 => ['ধ্যান যোগ', 'Dhyana Yoga', 47],
    7 => ['জ্ঞান-বিজ্ঞান যোগ', 'Jnana Vijnana Yoga', 30],
    8 => ['অক্ষরব্রহ্ম যোগ', 'Akshara Brahma Yoga', 28],
    9 => ['রাজবিদ্যা-রাজগুহ্য যোগ', 'Raja Vidya Raja Guhya Yoga', 34],
    10 => ['বিভূতি যোগ', 'Vibhuti Yoga', 42],
    11 => ['বিশ্বরূপদর্শন যোগ', 'Vishvarupa Darshana Yoga', 55],
    12 => ['ভক্তি যোগ', 'Bhakti Yoga', 20],
    13 => ['ক্ষেত্র-ক্ষেত্রজ্ঞ বিভাগ যোগ', 'Kshetra Kshetrajna Vibhaga Yoga', 34],
    14 => ['গুণত্রয় বিভাগ যোগ', 'Gunatraya Vibhaga Yoga', 27],
    15 => ['পুরুষোত্তম যোগ', 'Purushottama Yoga', 20],
    16 => ['দৈবাসুর সম্পদ বিভাগ যোগ', 'Daivasura Sampad Vibhaga Yoga', 24],
    17 => ['শ্রদ্ধাত্রয় বিভাগ যোগ', 'Shraddhatraya Vibhaga Yoga', 28],
    18 => ['মোক্ষ যোগ', 'Moksha Yoga', 78],
];
const GITA_VERSES = 700;

function chapterName(int $chapter): string
{
    return tr(GITA_CHAPTERS[$chapter][0], GITA_CHAPTERS[$chapter][1]);
}

/** A chapter number from the address, kept between 1 and 18. */
function chapterFrom(mixed $value): int
{
    return max(1, min(18, (int) $value));
}

/** [chapter => number of verses this student knows] */
function versesByChapter(int $studentId): array
{
    $stmt = getDbConnection()->prepare('SELECT chapter, COUNT(*) FROM student_verses WHERE student_id = ? GROUP BY chapter');
    $stmt->execute([$studentId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
}

/** [verse => date it was marked] of one chapter. */
function versesKnown(int $studentId, int $chapter): array
{
    $stmt = getDbConnection()->prepare('SELECT verse, known_on FROM student_verses WHERE student_id = ? AND chapter = ? ORDER BY verse');
    $stmt->execute([$studentId, $chapter]);
    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Makes the known verses of one chapter exactly $verses; verses already marked keep their date. */
function saveChapterVerses(int $studentId, int $chapter, array $verses): void
{
    $wanted = array_filter(array_unique(array_map('intval', $verses)), fn($v) => $v >= 1 && $v <= GITA_CHAPTERS[$chapter][2]);
    $had = array_keys(versesKnown($studentId, $chapter));
    foreach (array_diff($wanted, $had) as $verse) {
        setVerseKnown($studentId, $chapter, $verse, true);
    }
    foreach (array_diff($had, $wanted) as $verse) {
        setVerseKnown($studentId, $chapter, $verse, false);
    }
}

function setVerseKnown(int $studentId, int $chapter, int $verse, bool $known): void
{
    if ($known) {
        getDbConnection()->prepare('INSERT IGNORE INTO student_verses (student_id, chapter, verse, known_on, marked_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$studentId, $chapter, $verse, date('Y-m-d'), (int) ($_SESSION['user_id'] ?? 0) ?: null]);
    } else {
        getDbConnection()->prepare('DELETE FROM student_verses WHERE student_id = ? AND chapter = ? AND verse = ?')->execute([$studentId, $chapter, $verse]);
    }
}

/** 18 bars: how much of each chapter the student knows. $link(chapter) makes them tappable. */
function chapterBars(array $counts, ?callable $link = null): void
{
    echo '<ul class="grid gap-x-6 gap-y-3 sm:grid-cols-2">';
    foreach (GITA_CHAPTERS as $chapter => [, , $total]) {
        $known = $counts[$chapter] ?? 0;
        $inside = '<span class="flex justify-between gap-3 text-sm"><span class="min-w-0 truncate"><b>' . num($chapter) . '.</b> ' . htmlspecialchars(chapterName($chapter)) . '</span><span class="shrink-0 font-semibold">' . num($known) . '/' . num($total) . '</span></span>'
            . '<span class="mt-1.5 block h-2 rounded bg-slate-100"><span class="block h-2 rounded bg-emerald-600" style="width:' . round($known / $total * 100) . '%"></span></span>';
        echo '<li>' . ($link ? '<a href="' . htmlspecialchars($link($chapter)) . '" class="block rounded-lg p-1.5 hover:bg-emerald-50">' . $inside . '</a>' : $inside) . '</li>';
    }
    echo '</ul>';
}