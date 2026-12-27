<?php

date_default_timezone_set('Europe/Paris');

define('NEWS_DIR', __DIR__ . '/data/fichiers');
define('NEWS_JSON', __DIR__ . '/data/actualites.json');

define('MAX_AGE', 18 * 3600);
define('RETENTION', 7 * 24 * 3600);

$feeds = [
    'Journal 6h' =>
        'https://rss-rf.aerion.me/rss/4b0707cb-6152-4301-9107-b591bb3b14c1',

    'Journal 7h' =>
        'https://rss-rf.aerion.me/rss/4029a3c9-3a0c-4b2c-b2e9-a800ed32bdf2',

    'Journal 8h' =>
        'https://rss-rf.aerion.me/rss/89ddf0e1-1b2f-49f3-bebf-b1fc05e7a84a',

    'Journal 23h' =>
        'https://rss-rf.aerion.me/rss/30454964-54da-4269-a0b4-cfdea83e9bb4',
];
