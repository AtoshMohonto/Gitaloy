<?php
/** The home page picture: a teacher and children sitting under a tree on a Friday morning. */
$child = function (int $x, int $y, string $hair, string $dress, string $skin, bool $girl = false): string {
    $braids = $girl ? '<path d="M-17-34q-7 12-3 24M17-34q7 12 3 24" fill="none" stroke="' . $hair . '" stroke-width="6" stroke-linecap="round"/>' : '';
    return '<g transform="translate(' . $x . ' ' . $y . ')">' . $braids
        . '<path d="M-24 34q-4-38 24-38t24 38z" fill="' . $dress . '"/>'
        . '<ellipse cx="0" cy="36" rx="34" ry="10" fill="' . $dress . '"/>'
        . '<circle cx="0" cy="-22" r="17" fill="' . $skin . '"/>'
        . '<path d="M-18-22a18 18 0 0 1 36 0q-6-9-18-9t-18 9z" fill="' . $hair . '"/>'
        . '<path d="M-6-19v3M6-19v3" stroke="#3b1f12" stroke-width="3" stroke-linecap="round"/><path d="M-5-11q5 4 10 0" fill="none" stroke="#3b1f12" stroke-width="2" stroke-linecap="round"/>'
        . '<path d="M-17 22q9-6 17 0 8-6 17 0v13q-9-5-17 1-8-6-17-1z" fill="#fff" stroke="#d6a968" stroke-width="1.500"/><path d="M0 22v14" stroke="#d6a968" stroke-width="1.500"/></g>';
};
?>
<svg viewBox="0 0 640 520" class="h-auto w-full" role="img" aria-label="<?= tr('গাছতলায় শিক্ষকের কাছে বসে শিশুরা গীতা পড়ছে, পাশে হারমোনিয়াম ও তবলা', 'Children reading the Gita with their teacher under a tree, with a harmonium and tabla beside them') ?>">
    <defs><clipPath id="hero-clip"><rect width="640" height="520" rx="28"/></clipPath></defs>
    <g clip-path="url(#hero-clip)">
        <rect width="640" height="520" fill="#fdecc8"/>
        <circle cx="468" cy="176" r="92" fill="#fbd38d"/><circle cx="468" cy="176" r="62" fill="#f59e0b"/>
        <path d="M0 262q110-60 230-22t220-10 190 16v274H0z" fill="#a7d7b8"/>
        <path d="M0 312q150-46 330-14t310-12v234H0z" fill="#6fbf8f"/>
        <!-- temple -->
        <g transform="translate(498 176)"><path d="M0 128V62h92v66z" fill="#fff7e6"/><path d="M8 62q6-52 38-74 32 22 38 74z" fill="#c2553a"/><path d="M22 62q4-36 24-54 20 18 24 54z" fill="#d9704f"/><path d="M46-12v-28" stroke="#7c2d12" stroke-width="3"/><path d="M46-40l22 8-22 8z" fill="#f59e0b"/><path d="M32 128V96a14 14 0 0 1 28 0v32z" fill="#7c2d12"/><path d="M0 74h92" stroke="#e5c9a0" stroke-width="5"/></g>
        <!-- hut -->
        <g transform="translate(330 232)"><path d="M10 72V36h78v36z" fill="#e9c79b"/><path d="M0 40L49 4l49 36z" fill="#a3683b"/><path d="M40 72V48h18v24z" fill="#6b3f22"/></g>
        <!-- tree -->
        <path d="M108 402q18-90 4-180h40q-8 96 22 180z" fill="#7a4a2b"/><path d="M134 262q30-30 62-38" fill="none" stroke="#7a4a2b" stroke-width="13" stroke-linecap="round"/>
        <g fill="#0f7a53"><circle cx="70" cy="152" r="74"/><circle cx="154" cy="106" r="88"/><circle cx="228" cy="166" r="66"/><circle cx="122" cy="196" r="64"/></g>
        <g fill="#17986a"><circle cx="92" cy="118" r="42"/><circle cx="176" cy="84" r="46"/><circle cx="222" cy="148" r="34"/></g>
        <!-- mat -->
        <path d="M54 414h540l46 106H0z" fill="#d9704f"/><path d="M48 428h552M36 452h580M22 484h604" stroke="#f3b38f" stroke-width="4"/>
        <!-- teacher -->
        <g transform="translate(168 344)">
            <path d="M-46 74q-6-84 46-84t46 84z" fill="#fffdf7"/><path d="M-18-6q30 34 28 82h20q0-62-34-86z" fill="#f59e0b"/>
            <ellipse cx="0" cy="78" rx="66" ry="17" fill="#fffdf7"/><path d="M-60 80q60 16 120 0" fill="none" stroke="#e8d9b8" stroke-width="3"/>
            <circle cx="0" cy="-40" r="28" fill="#c98a5b"/><path d="M-29-40a29 29 0 0 1 58 0q-8-16-29-16t-29 16z" fill="#2b1a12"/>
            <path d="M0-55v13" stroke="#f59e0b" stroke-width="4" stroke-linecap="round"/><path d="M-10-37v4M10-37v4" stroke="#2b1a12" stroke-width="4" stroke-linecap="round"/><path d="M-8-23q8 6 16 0" fill="none" stroke="#2b1a12" stroke-width="2.500" stroke-linecap="round"/>
            <path d="M42 22q26-10 42-36" fill="none" stroke="#c98a5b" stroke-width="13" stroke-linecap="round"/>
            <path d="M-32 44q16-10 32 0 16-10 32 0v24q-16-9-32 1-16-10-32-1z" fill="#c2410c"/><path d="M-27 43q14-7 27 1 13-8 27-1v18q-14-7-27 1-13-8-27-1z" fill="#fff"/><path d="M0 44v18" stroke="#d6a968" stroke-width="2"/>
        </g>
        <!-- harmonium and tabla -->
        <g transform="translate(262 410)"><path d="M0 4h82v36H0z" fill="#8a4b24"/><path d="M0 4h82v9H0z" fill="#5c2f14"/><path d="M6 17h70v11H6z" fill="#fff"/><path d="M13 17v7M20 17v7M31 17v7M38 17v7M45 17v7M56 17v7M63 17v7" stroke="#1f2937" stroke-width="4"/><path d="M0 4l10-16h62l10 16z" fill="#a85f31"/></g>
        <g transform="translate(76 436)"><path d="M0 8q-3 32 8 36h26q11-4 8-36z" fill="#a85f31"/><ellipse cx="21" cy="8" rx="21" ry="8" fill="#fff7e6"/><ellipse cx="21" cy="8" rx="9" ry="3.500" fill="#2b1a12"/></g>
        <g transform="translate(26 446)"><path d="M0 8q-2 28 24 30 26-2 24-30z" fill="#94a3b8"/><ellipse cx="24" cy="8" rx="24" ry="8" fill="#fff7e6"/><ellipse cx="29" cy="8" rx="10" ry="3.500" fill="#2b1a12"/></g>
        <!-- children -->
        <?= $child(392, 384, '#2b1a12', '#2563a8', '#d49a6a') ?>
        <?= $child(476, 376, '#2b1a12', '#be3b5e', '#c98a5b', true) ?>
        <?= $child(560, 388, '#3b1f12', '#0f7a53', '#dba77a') ?>
        <?= $child(432, 454, '#2b1a12', '#b7791f', '#c98a5b', true) ?>
        <?= $child(526, 458, '#2b1a12', '#5b4bb5', '#d49a6a') ?>
        <?= $child(334, 470, '#3b1f12', '#0e7490', '#dba77a', true) ?>
    </g>
</svg>
