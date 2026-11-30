<?php

/**
 * Returns the importmap for this application.
 *
 * - "path" is a path inside the asset mapper system. Use the
 *     "debug:asset-map" command to see the full list of paths.
 *
 * - "entrypoint" (JavaScript only) set to true for any module that will
 *     be used as an "entrypoint" (and passed to the importmap() Twig function).
 *
 * The "importmap:require" command can be used to add new entries to this file.
 */
return [
    'app' => [
        'path' => './assets/app.js',
        'entrypoint' => true,
    ],
    '@hotwired/stimulus' => [
        'version' => '3.2.2',
    ],
    '@symfony/stimulus-bundle' => [
        'path' => './vendor/symfony/stimulus-bundle/assets/dist/loader.js',
    ],
    '@hotwired/turbo' => [
        'version' => '8.0.23',
    ],
    '@tabler/core' => [
        'version' => '1.7.5',
    ],
    '@tabler/core/dist/css/tabler.min.css' => [
        'version' => '1.7.5',
        'type' => 'css',
    ],
    '@fontsource-variable/plus-jakarta-sans' => [
        'version' => '5.3.0',
    ],
    '@fontsource-variable/plus-jakarta-sans/index.min.css' => [
        'version' => '5.3.0',
        'type' => 'css',
    ],
    'lucide' => [
        'version' => '1.84.0',
    ],
];
