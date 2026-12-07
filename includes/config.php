<?php
/**
 * Ambilet Marketplace Configuration
 *
 * API credentials and site settings
 */

// Prevent direct access
if (!defined('AMBILET_ROOT')) {
    define('AMBILET_ROOT', dirname(__DIR__));
}

// Iconite SVG comune: amb_icon('ticket', 'w-4 h-4')
require_once __DIR__ . '/icons.php';

// API Configuration
// Switch between core (production) and stage (testing) by changing USE_STAGE_API
// Set via query param: ?use_stage=1 to enable, ?use_stage=0 to disable
// Or set directly: define('USE_STAGE_API', true);
$useStage = false;
if (isset($_GET['use_stage'])) {
    $useStage = $_GET['use_stage'] === '1';
    setcookie('use_stage_api', $useStage ? '1' : '0', time() + 86400, '/');
} elseif (isset($_COOKIE['use_stage_api'])) {
    $useStage = $_COOKIE['use_stage_api'] === '1';
}
define('USE_STAGE_API', $useStage);

if (USE_STAGE_API) {
    define('CORE_URL', 'https://stage.tixello.com');
    define('API_BASE_URL', 'https://stage.tixello.com/api/marketplace-client');
    define('STORAGE_URL', 'https://stage.tixello.com/storage');
} else {
    define('CORE_URL', 'https://core.tixello.com');
    define('API_BASE_URL', 'https://core.tixello.com/api/marketplace-client');
    define('STORAGE_URL', 'https://core.tixello.com/storage');
}
// The API key and the cache-bust token live only in data/secrets.php on the server (data/ is never touched by a
// deploy); see includes/secrets.example.php. No fallback here: the repository is public.
$ambiletSecrets = is_file(AMBILET_ROOT . '/data/secrets.php') ? (array) require AMBILET_ROOT . '/data/secrets.php' : [];
define('API_KEY', (string) ($ambiletSecrets['api_key'] ?? ''));
define('API_ENV', USE_STAGE_API ? 'stage' : 'production');

// Shared secret for /api/cache-bust.php — verifies the POST is coming
// from Tixello admin (which has the matching AMBILET_CACHE_BUST_TOKEN
// in its env). Rotate by updating both sides simultaneously.
define('CACHE_BUST_TOKEN', (string) ($ambiletSecrets['cache_bust_token'] ?? ''));

// CARTO basemaps (harti). Gol = tile-uri OpenStreetMap, fara cheie.
define('CARTO_API_KEY', 'cb1_3jw5_1_d9521efce19fbe0388edad3c');

// Site Configuration
define('SITE_NAME', 'AmBilet');
// Cardurile cadou apar în meniuri, footer și sitemap după lansare (vânzarea se pornește din panou)
if (!defined('GIFT_CARDS_PUBLIC')) define('GIFT_CARDS_PUBLIC', true);
// Recap-ul anului: linkul din meniul contului apare doar când e pornit; paginile merg oricum (pentru test)
if (!defined('RECAP_PUBLIC')) define('RECAP_PUBLIC', false);
define('SITE_TAGLINE', 'Bilete Evenimente Romania');
define('SITE_URL', 'https://ambilet.ro');
define('SITE_LOCALE', 'ro');

$siteName = SITE_NAME;

// Support Contact
define('SUPPORT_EMAIL', 'contact@ambilet.ro');
define('SUPPORT_PHONE', '+40 726 13 15 16');

// Date firmă (registrul comerțului)
define('COMPANY_LEGAL_NAME', 'AMBILET.RO SRL');
define('COMPANY_REG_NO', 'J40/7859/2017');
define('COMPANY_VAT_ID', 'RO37653424');
define('COMPANY_FOUNDED', '2017-05-25');
define('COMPANY_ADDRESS', 'Str. Dimitrie Cantemir nr. 17, bl. 10, sc. 1, ap. 25, Sector 4, București, România');

// ===========================================
// BREVO (Sendinblue) Email Configuration
// ===========================================
// Get your API key from: https://app.brevo.com/settings/keys/api
define('BREVO_API_KEY', 'xkeysib-YOUR-API-KEY-HERE'); // Replace with actual Brevo API key
define('BREVO_SENDER_NAME', SITE_NAME);
define('BREVO_SENDER_EMAIL', 'noreply@ambilet.ro'); // Must be verified in Brevo

// Email templates directory
define('EMAIL_TEMPLATES_DIR', AMBILET_ROOT . '/emails');

// Email template IDs (for Brevo template-based sending, optional)
$EMAIL_TEMPLATES = [
    'client_welcome' => 1,
    'client_email_confirmation' => 2,
    'client_order_confirmation' => 3,
    'client_referral_invitation' => 4,
    'organizer_welcome' => 5,
    'organizer_email_confirmation' => 6,
    'organizer_payment_confirmation' => 7,
    'organizer_weekly_report' => 8,
    'organizer_monthly_report' => 9,
    'organizer_event_finished_report' => 10,
    'ticket_beneficiary' => 11,
];

// Theme Colors (for PHP-generated content)
$THEME = [
    'primary' => '#A51C30',
    'primary_dark' => '#8B1728',
    'primary_light' => '#C41E3A',
    'secondary' => '#1E293B',
    'accent' => '#E67E22',
    'surface' => '#F8FAFC',
    'muted' => '#64748B',
    'border' => '#E2E8F0',
    'success' => '#10B981',
    'warning' => '#F59E0B',
    'error' => '#EF4444',
];

// Categories with icons
$CATEGORY_ICONS = [
    'concert' => 'music',
    'festival' => 'tent',
    'theater' => 'drama',
    'sport' => 'volleyball',
    'comedy' => 'laugh',
    'conference' => 'mic',
    'exhibition' => 'image',
    'workshop' => 'wrench',
    'default' => 'calendar'
];

/**
 * Get category icon by slug
 */
function getCategoryIcon($slug) {
    global $CATEGORY_ICONS;
    return $CATEGORY_ICONS[$slug] ?? $CATEGORY_ICONS['default'];
}

/**
 * Get asset URL with cache busting
 */
function asset($path) {
    $file = AMBILET_ROOT . '/' . ltrim($path, '/');
    $version = file_exists($file) ? filemtime($file) : time();
    return '/' . ltrim($path, '/') . '?v=' . $version;
}

/**
 * Get the current page name for navigation highlighting
 */
function getCurrentPage() {
    $path = $_SERVER['REQUEST_URI'] ?? '/';
    $path = strtok($path, '?'); // Remove query string
    return basename($path, '.php');
}

/**
 * Check if current page matches
 */
function isCurrentPage($page) {
    return getCurrentPage() === basename($page, '.php');
}
