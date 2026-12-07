<?php

/*
 * The importmap of the e2e app. `bin/console importmap:install` downloads the packages to
 * assets/vendor/.
 */

return [
    'app' => [
        'path' => './assets/app.js',
        'entrypoint' => true,
    ],
    // The pages of the Phem\Ui examples (src/BaseUi/).
    'base-ui' => [
        'path' => './assets/base-ui.js',
        'entrypoint' => true,
    ],
    // The page of the agent bridge (src/Ui/Agent/).
    'agent' => [
        'path' => './assets/agent.js',
        'entrypoint' => true,
    ],
    // The agent bridge of phem (docs/agents-in-the-page.md).
    '@phem/phem/agent' => [
        'path' => 'phemjs/phem_agent.js',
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
