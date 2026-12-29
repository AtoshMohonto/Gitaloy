<?php
/**
 * Bangla / English text. Pages are written in English inside t('...');
 * lang/bn.php holds the Bangla. A text without a translation stays English.
 */
function lang(): string
{
    static $lang = null;
    if ($lang === null) {
        $pick = $_GET['lang'] ?? '';
        if ($pick === 'bn' || $pick === 'en') {
            $lang = $pick;
            if (!headers_sent()) {
                setcookie('lang', $lang, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax']);
            }
        } else {
            $lang = ($_COOKIE['lang'] ?? 'bn') === 'en' ? 'en' : 'bn';
        }
    }
    return $lang;
}

function t(?string $text, mixed ...$args): string
{
    static $bn = null;
    $text = (string) $text;
    if (lang() === 'bn') {
        $bn ??= require dirname(__DIR__) . '/lang/bn.php';
        $text = $bn[$text] ?? $text;
    }
    return $args ? vsprintf($text, $args) : $text;
}

/** t() for use inside JavaScript that sits in an HTML attribute, e.g. confirm(...). */
function tj(string $text): string
{
    return htmlspecialchars(json_encode(t($text), JSON_UNESCAPED_UNICODE), ENT_QUOTES);
}

/** Picks one of two texts, for long passages that are clearer side by side. */
function tr(string $bn, string $en): string
{
    return lang() === 'bn' ? $bn : $en;
}

/** Number in the digits of the current language. */
function num(int|float|string $value, int $decimals = 0): string
{
    $text = is_string($value) ? $value : number_format($value, $decimals);
    return lang() === 'bn' ? strtr($text, array_combine(range('0', '9'), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'])) : $text;
}

/** Link to the same page in the other language. */
function langSwitchUrl(): string
{
    $query = $_GET;
    $query['lang'] = lang() === 'bn' ? 'en' : 'bn';
    return '?' . htmlspecialchars(http_build_query($query));
}

/** Dark or light pages; the button in the header stores the choice in a cookie. */
function isDark(): bool
{
    return ($_COOKIE['theme'] ?? '') === 'dark';
}
