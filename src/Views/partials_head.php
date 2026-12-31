<?php /** Shared <head>. Expects $title. */ ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Syntax Pay') ?> · Syntax Pay</title>
<link rel="icon" type="image/png" sizes="32x32" href="<?= asset_url('img/favicon-32.png') ?>">
<link rel="icon" type="image/png" sizes="16x16" href="<?= asset_url('img/favicon-16.png') ?>">
<link rel="apple-touch-icon" href="<?= asset_url('img/apple-touch-icon.png') ?>">
<style>img{max-width:100%;height:auto}svg{flex:none}</style>
<meta name="theme-color" content="#0b1e5b">
<?php if (($lang ?? '') === 'bn'): ?><link rel="preload" href="<?= asset_url('fonts/anek-bangla-bengali.woff2') ?>" as="font" type="font/woff2" crossorigin><?php endif; ?>
<link rel="preload" href="<?= asset_url('fonts/noto-sans-latin.woff2') ?>" as="font" type="font/woff2" crossorigin>
<style>
@font-face{font-family:'Anek Bangla';font-style:normal;font-weight:400 800;font-display:swap;
src:url('<?= asset_url('fonts/anek-bangla-bengali.woff2') ?>') format('woff2');
unicode-range:U+0951-0952,U+0964-0965,U+0980-09FE,U+1CD0,U+1CD2,U+1CD5-1CD6,U+1CD8,U+1CE1,U+1CEA,U+1CED,U+1CF2,U+1CF5-1CF7,U+200C-200D,U+20B9,U+25CC,U+A8F1,U+11DF0-11DF1}
@font-face{font-family:'Noto Sans';font-style:normal;font-weight:400 800;font-display:swap;
src:url('<?= asset_url('fonts/noto-sans-latin.woff2') ?>') format('woff2');
unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD}
@font-face{font-family:'Noto Sans';font-style:normal;font-weight:400 800;font-display:swap;
src:url('<?= asset_url('fonts/noto-sans-latin-ext.woff2') ?>') format('woff2');
unicode-range:U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+0304,U+0308,U+0329,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C4,U+2113,U+2C60-2C7F,U+A720-A7FF}
</style>
<script src="<?= asset_url('js/tailwind.js') ?>"></script>
<link rel="stylesheet" href="<?= asset_url('css/app.css') ?>">
