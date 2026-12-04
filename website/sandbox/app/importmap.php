<?php

/*
 * The importmap of the sandbox app: assets/app.js, Stimulus, Turbo and the phem controller, and
 * assets/ui.js for the previews of the Base UI examples.
 * `php index.php importmap:install` downloads the packages to assets/vendor/.
 */

return [
    'app' => [
        'path' => './assets/app.js',
        'entrypoint' => true,
    ],
    'ui' => [
        'path' => './assets/ui.js',
        'entrypoint' => true,
    ],
    '@hotwired/stimulus' => [
        'version' => '3.2.2',
    ],
    '@hotwired/turbo' => [
        'version' => '8.0.23',
    ],
    '@symfony/stimulus-bundle' => [
        'path' => './vendor/symfony/stimulus-bundle/assets/dist/loader.js',
    ],
];
