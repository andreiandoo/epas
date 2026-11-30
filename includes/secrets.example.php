<?php
/**
 * Template for the secrets file. Copy it to the server as secrets.php, into the data/ folder of the site
 * (data/secrets.php; deploys never touch data/), and fill in the values. Never commit the real file.
 */
return [
    'api_key' => 'mpc_...',              // marketplace client API key from Tixello core
    'cache_bust_token' => 'cb_...',      // same value as AMBILET_CACHE_BUST_TOKEN in the core .env
    'live_password_hash' => '',          // /live/ password: php -r "echo password_hash('...', PASSWORD_DEFAULT);"
    'live_token' => '',                  // same value as LIVE_DASHBOARD_TOKEN in the core .env
];
