<?php
/** Building blocks shared by the signed-in pages. All text passed in is escaped here. */
require_once __DIR__ . '/helpers.php';

const UI_INPUT = 'w-full rounded-xl border border-emerald-200 bg-white px-3 py-2.5 text-base sm:text-sm';
const UI_CARD = 'rounded-2xl border border-emerald-100 bg-white p-4 shadow-sm sm:p-5';
const UI_BTN = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-emerald-800';
const UI_BTN_LIGHT = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl border border-emerald-200 bg-white px-4 py-2.5 text-sm font-semibold text-emerald-900 transition hover:bg-emerald-50';
const UI_BTN_DANGER = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl border border-rose-200 bg-white px-4 py-2.5 text-sm font-semibold text-rose-700 transition hover:bg-rose-50';

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES);
}

function pageStart(string $title, string $eyebrow = '', string $intro = '', string $width = 'max-w-6xl'): void
{
    $pageTitle = $title;
    require __DIR__ . '/header.php';
    echo '<div class="flex-1 flex bg-emerald-50/40">';
    require __DIR__ . '/sidebar.php';
    echo '<main class="min-w-0 flex-1 p-4 sm:p-6 lg:p-10"><div class="' . $width . ' mx-auto space-y-5">';
    echo '<section class="page-head"><h1 class="text-2xl font-extrabold text-slate-900">' . e($title) . '</h1>';
    if ($intro !== '') {
        echo '<p class="mt-1 max-w-2xl text-sm text-slate-600">' . e($intro) . '</p>';
    }
    echo '</section>';
}

function pageEnd(): void
{
    echo '</div></main></div>';
    require __DIR__ . '/footer.php';
}

function alerts(?string $success, ?string $error): void
{
    if ($success !== null) {
        echo '<div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">' . e(t($success)) . '</div>';
    }
    if ($error !== null) {
        echo '<div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">' . e(t($error)) . '</div>';
    }
}

function statCard(string $label, string $value, string $icon = '', string $hint = ''): void
{
    echo '<div class="' . UI_CARD . '"><p class="flex items-center gap-2 text-xs font-semibold text-slate-600">'
        . ($icon !== '' ? '<i data-lucide="' . e($icon) . '" class="h-4 w-4 text-emerald-700"></i>' : '') . e($label)
        . '</p><p class="mt-1.5 text-2xl font-extrabold text-slate-900">' . e($value) . '</p>'
        . ($hint !== '' ? '<p class="mt-0.5 text-xs text-slate-500">' . e($hint) . '</p>' : '') . '</div>';
}

/** <option> list from rows with id and name. */
function options(array $rows, int|string|null $selected, string $first = ''): string
{
    $html = $first !== '' ? '<option value="">' . e($first) . '</option>' : '';
    foreach ($rows as $row) {
        $html .= '<option value="' . (int) $row['id'] . '"' . ((string) $row['id'] === (string) $selected ? ' selected' : '') . '>'
            . e($row['name']) . (!empty($row['village_name']) ? ' — ' . e($row['village_name']) : '') . '</option>';
    }
    return $html;
}

/** Runs $work for a valid POST and turns the outcome into [success, error]. */
function handlePost(callable $work): array
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return [null, null];
    }
    try {
        if (!validateCsrf($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Invalid request. Please refresh and try again.');
        }
        return [$work($_POST['action'] ?? ''), null];
    } catch (PDOException $e) {
        error_log('Gitaloy: ' . $e->getMessage());
        $inUse = ($e->errorInfo[1] ?? 0) === 1451;
        return [null, $inUse ? 'This is in use and cannot be deleted. Make it inactive instead.' : 'Please check the information and try again.'];
    } catch (RuntimeException $e) {
        return [null, $e->getMessage()];
    }
}

/** The seven days as buttons; a school may have class on several of them. */
function classDayBoxes(?string $stored): void
{
    echo '<fieldset><legend class="text-sm font-medium">' . t('Class days') . '</legend><div class="mt-1 flex flex-wrap gap-2">';
    foreach (WEEK_DAYS as $day) {
        echo '<label class="cursor-pointer"><input type="checkbox" name="class_days[]" value="' . $day . '" class="peer sr-only"' . (in_array($day, classDays($stored), true) ? ' checked' : '') . '>'
            . '<span class="inline-flex min-h-[44px] items-center rounded-xl border border-emerald-200 px-4 text-sm font-semibold text-slate-700 peer-checked:border-emerald-700 peer-checked:bg-emerald-700 peer-checked:text-white peer-focus-visible:ring-4 peer-focus-visible:ring-emerald-300">' . t($day) . '</span></label>';
    }
    echo '</div></fieldset>';
}

function postedClassDays(): string
{
    $days = array_intersect(WEEK_DAYS, array_filter((array) ($_POST['class_days'] ?? []), 'is_string'));
    if (!$days) {
        throw new RuntimeException('Please choose at least one class day.');
    }
    return implode(',', $days);
}

function postText(string $key, int $max = 150): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
}

function postAmount(string $key): ?float
{
    $value = trim((string) ($_POST[$key] ?? ''));
    if ($value === '') {
        return null;
    }
    if (!is_numeric($value) || (float) $value < 0 || (float) $value > 9999999) {
        throw new RuntimeException('Please enter a valid amount.');
    }
    return round((float) $value, 2);
}
