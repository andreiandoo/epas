<?php
/**
 * Common head section for all pages with complete SEO
 *
 * Variables to set before including:
 * - $pageTitle (required): Page title
 * - $pageDescription (optional): Meta description
 * - $bodyClass (optional): Additional body classes
 * - $canonicalUrl (optional): Canonical URL for the page
 * - $pageImage (optional): Open Graph/Twitter image URL
 * - $pageType (optional): Page type for Schema.org (website, event, venue, artist, category)
 * - $pageData (optional): Array of structured data for the specific page type
 * - $noIndex (optional): Set to true to prevent indexing
 * - $headExtra (optional): Additional head content
 */

// Defaults
if (!isset($pageTitle)) $pageTitle = SITE_NAME;
if (!isset($pageDescription)) $pageDescription = 'Cumpără bilete online pentru concerte, festivaluri, teatru, sport si multe altele. Platforma de bilete AmBilet.ro, din 2017.';
if (!isset($canonicalUrl)) $canonicalUrl = SITE_URL . ($_SERVER['REQUEST_URI'] ?? '/');
if (!isset($pageImage)) $pageImage = SITE_URL . '/assets/images/og-default.jpg';
if (!isset($pageType)) $pageType = 'website';

// Clean canonical URL (remove query params for non-search pages)
$canonicalUrl = strtok($canonicalUrl, '?');

// Combined site + organization schema as @graph (single JSON-LD block).
// publisher on the WebSite node references the Organization node by @id, so
// the organization data lives in a single place and search engines link them.
$siteAndOrgSchema = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'Organization',
            '@id' => SITE_URL . '/#organization',
            'name' => SITE_NAME,
            'legalName' => COMPANY_LEGAL_NAME,
            'url' => SITE_URL,
            'foundingDate' => COMPANY_FOUNDED,
            'vatID' => COMPANY_VAT_ID,
            'identifier' => COMPANY_REG_NO,
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => 'Str. Dimitrie Cantemir nr. 17, bl. 10, sc. 1, ap. 25, Sector 4',
                'addressLocality' => 'București',
                'addressCountry' => 'RO'
            ],
            'logo' => [
                '@type' => 'ImageObject',
                'url' => SITE_URL . '/assets/images/ambilet-logo-512.png',
                'width' => 512,
                'height' => 512
            ],
            'image' => SITE_URL . '/assets/images/og-default.jpg',
            'sameAs' => [
                'https://www.facebook.com/AmBilet/',
                'https://www.instagram.com/ambilet.ro/'
            ],
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'email' => SUPPORT_EMAIL,
                'telephone' => SUPPORT_PHONE,
                'contactType' => 'customer service',
                'availableLanguage' => ['Romanian', 'English']
            ]
        ],
        [
            '@type' => 'WebSite',
            '@id' => SITE_URL . '/#website',
            'name' => SITE_NAME,
            'url' => SITE_URL,
            'description' => 'Cumpără bilete online pentru concerte, festivaluri, teatru, sport si multe altele.',
            'publisher' => ['@id' => SITE_URL . '/#organization'],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => SITE_URL . '/cauta?q={search_term_string}'
                ],
                'query-input' => 'required name=search_term_string'
            ]
        ]
    ]
];

// Build page-specific schema
$pageSchema = null;

if ($pageType === 'event' && isset($pageData)) {
    // Event schema (for event detail pages)
    $organizerNode = [
        '@type' => 'Organization',
        'name' => $pageData['organizer'] ?? SITE_NAME,
        // Prefer the organizer's public profile URL when available so Event.organizer
        // points at the actual organizer page instead of the marketplace homepage.
        'url' => !empty($pageData['organizer_slug'])
            ? SITE_URL . '/organizator/' . $pageData['organizer_slug']
            : SITE_URL,
    ];

    $performers = isset($pageData['artists']) && is_array($pageData['artists'])
        ? array_values(array_filter(array_map(function ($artist) {
            $name = trim((string) ($artist['name'] ?? ''));
            return $name === '' ? null : ['@type' => 'PerformingGroup', 'name' => $name];
        }, $pageData['artists'])))
        : [];

    $pageSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'Event',
        'name' => $pageData['name'] ?? $pageTitle,
        'description' => $pageData['description'] ?? $pageDescription,
        'url' => $canonicalUrl,
        'image' => $pageData['image'] ?? $pageImage,
        'startDate' => $pageData['startDate'] ?? null,
        'endDate' => $pageData['endDate'] ?? null,
        'eventStatus' => 'https://schema.org/EventScheduled',
        'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
        'location' => [
            '@type' => 'Place',
            'name' => $pageData['venue']['name'] ?? '',
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => $pageData['venue']['address'] ?? '',
                'addressLocality' => $pageData['venue']['city'] ?? '',
                'addressCountry' => 'RO'
            ]
        ],
        // Omit performer entirely when there are no artists — Google flags
        // an empty performer array as a structured-data warning.
        'performer' => $performers ?: null,
        'organizer' => $organizerNode,
        'offers' => [
            '@type' => 'AggregateOffer',
            'url' => $canonicalUrl,
            'priceCurrency' => 'RON',
            'lowPrice' => $pageData['minPrice'] ?? null,
            'highPrice' => $pageData['maxPrice'] ?? null,
            'availability' => 'https://schema.org/InStock',
            'validFrom' => $pageData['saleStart'] ?? null
        ]
    ];
    // Remove null values
    $pageSchema = array_filter($pageSchema, fn($v) => $v !== null);
    if (isset($pageSchema['offers'])) {
        $pageSchema['offers'] = array_filter($pageSchema['offers'], fn($v) => $v !== null);
    }
} elseif ($pageType === 'venue' && isset($pageData)) {
    // Venue schema
    $pageSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'EventVenue',
        'name' => $pageData['name'] ?? $pageTitle,
        'description' => $pageData['description'] ?? $pageDescription,
        'url' => $canonicalUrl,
        'image' => $pageData['image'] ?? $pageImage,
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => $pageData['address'] ?? '',
            'addressLocality' => $pageData['city'] ?? '',
            'addressCountry' => 'RO'
        ],
        'maximumAttendeeCapacity' => $pageData['capacity'] ?? null,
        'geo' => isset($pageData['lat']) && isset($pageData['lng']) ? [
            '@type' => 'GeoCoordinates',
            'latitude' => $pageData['lat'],
            'longitude' => $pageData['lng']
        ] : null
    ];
    $pageSchema = array_filter($pageSchema, fn($v) => $v !== null);
} elseif ($pageType === 'artist' && isset($pageData)) {
    // Artist/Performer schema
    $pageSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'PerformingGroup',
        'name' => $pageData['name'] ?? $pageTitle,
        'description' => $pageData['description'] ?? $pageDescription,
        'url' => $canonicalUrl,
        'image' => $pageData['image'] ?? $pageImage,
        'genre' => $pageData['genre'] ?? null
    ];
    $pageSchema = array_filter($pageSchema, fn($v) => $v !== null);
} elseif ($pageType === 'category' && isset($pageData)) {
    // Category/Collection schema
    $pageSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'CollectionPage',
        'name' => $pageData['name'] ?? $pageTitle,
        'description' => $pageDescription,
        'url' => $canonicalUrl,
        'mainEntity' => [
            '@type' => 'ItemList',
            'itemListElement' => isset($pageData['events']) ? array_map(function($event, $index) {
                return [
                    '@type' => 'ListItem',
                    'position' => $index + 1,
                    'url' => SITE_URL . '/bilete/' . $event['slug']
                ];
            }, $pageData['events'], array_keys($pageData['events'])) : []
        ]
    ];
}

// Breadcrumb schema (if breadcrumbs provided)
$breadcrumbSchema = null;
if (isset($breadcrumbs) && is_array($breadcrumbs) && count($breadcrumbs) > 0) {
    $breadcrumbSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => array_map(function($crumb, $index) {
            return [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $crumb['name'],
                'item' => isset($crumb['url']) ? SITE_URL . $crumb['url'] : null
            ];
        }, $breadcrumbs, array_keys($breadcrumbs))
    ];
}
?>
<!DOCTYPE html>
<html lang="<?= SITE_LOCALE ?>" prefix="og: https://ogp.me/ns#">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">

    <style>
        img[data-qr],
        img[src*="qrserver.com"],
        img[src*="/qr-code"],
        img[src*="qrcode"],
        img[alt*="QR" i],
        img[alt*="cod" i],
        .qr-modal-qr,
        .ticket-qr,
        #qr-code,
        #qr-section > div:first-child {
            color-scheme: light !important;
            background-color: #ffffff !important;
            forced-color-adjust: none !important;
            -webkit-forced-color-adjust: none !important;
        }
    </style>

    <!-- Preconnect to API/storage origins for faster first call -->
    <link rel="preconnect" href="https://core.tixello.com" crossorigin>
    <link rel="dns-prefetch" href="https://core.tixello.com">

    <!-- Primary Meta Tags -->
    <title><?= htmlspecialchars($pageTitle) ?> — <?= SITE_NAME ?></title>
    <meta name="title" content="<?= htmlspecialchars($pageTitle) ?> — <?= SITE_NAME ?>">
    <meta name="description" content="<?= htmlspecialchars($pageDescription) ?>">
    <meta name="author" content="<?= SITE_NAME ?>">
    <meta name="keywords" content="bilete, evenimente, concerte, festivaluri, teatru, sport, romania, <?= strtolower(htmlspecialchars($pageTitle)) ?>">
    <?php if (!empty($noIndex)): ?>
    <meta name="robots" content="noindex, nofollow">
    <?php else: ?>
    <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
    <?php endif; ?>
    <link rel="canonical" href="<?= htmlspecialchars($canonicalUrl) ?>">

    <!-- Language & Locale -->
    <meta property="og:locale" content="ro_RO">
    <meta name="language" content="Romanian">
    <link rel="alternate" hreflang="ro" href="<?= htmlspecialchars($canonicalUrl) ?>">
    <link rel="alternate" hreflang="x-default" href="<?= htmlspecialchars($canonicalUrl) ?>">

    <!-- Favicons -->
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/images/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/assets/images/favicon-16x16.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/assets/images/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">
    <meta name="theme-color" content="<?= $THEME['primary'] ?>">
    <meta name="msapplication-TileColor" content="<?= $THEME['primary'] ?>">

    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="<?= $pageType === 'event' ? 'event' : 'website' ?>">
    <meta property="og:url" content="<?= htmlspecialchars($canonicalUrl) ?>">
    <meta property="og:title" content="<?= htmlspecialchars($pageTitle) ?>">
    <meta property="og:description" content="<?= htmlspecialchars($pageDescription) ?>">
    <meta property="og:image" content="<?= htmlspecialchars($pageImage) ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="<?= htmlspecialchars($pageTitle) ?>">
    <meta property="og:site_name" content="<?= SITE_NAME ?>">
    <?php if ($pageType === 'event' && isset($pageData['startDate'])): ?>
    <meta property="event:start_time" content="<?= htmlspecialchars($pageData['startDate']) ?>">
    <?php if (isset($pageData['endDate'])): ?>
    <meta property="event:end_time" content="<?= htmlspecialchars($pageData['endDate']) ?>">
    <?php endif; ?>
    <?php endif; ?>

    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:url" content="<?= htmlspecialchars($canonicalUrl) ?>">
    <meta name="twitter:title" content="<?= htmlspecialchars($pageTitle) ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars($pageDescription) ?>">
    <meta name="twitter:image" content="<?= htmlspecialchars($pageImage) ?>">
    <meta name="twitter:image:alt" content="<?= htmlspecialchars($pageTitle) ?>">
    <meta name="twitter:site" content="@ambilet">
    <meta name="twitter:creator" content="@ambilet">

    <?php
        $schemaGraph = $siteAndOrgSchema['@graph'];
        if ($pageSchema) {
            $node = $pageSchema;
            unset($node['@context']);
            $schemaGraph[] = $node;
        }
        if ($breadcrumbSchema) {
            $node = $breadcrumbSchema;
            unset($node['@context']);
            $schemaGraph[] = $node;
        }
        $schemaPayload = ['@context' => 'https://schema.org', '@graph' => $schemaGraph];
    ?>
    <script type="application/ld+json"><?= json_encode($schemaPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?></script>

    <!-- Critical CSS (inline above-the-fold styles) -->
    <style>
    :root{--color-primary:#A51C30;--color-primary-dark:#8B1728;--color-primary-light:#C41E3A;--color-secondary:#1E293B;--color-accent:#E67E22;--color-surface:#F8FAFC;--color-muted:#64748B;--color-border:#E2E8F0;--color-success:#10B981;--color-warning:#F59E0B;--color-error:#EF4444}*,::after,::before{box-sizing:border-box;border:0 solid #e5e7eb;margin:0;padding:0}html{line-height:1.5;-webkit-text-size-adjust:100%;font-family:'Plus Jakarta Sans',sans-serif;scroll-behavior:smooth}body{margin:0;line-height:inherit;background:#fff;color:#1e293b;-webkit-font-smoothing:antialiased}img,video{max-width:100%;height:auto;display:block}a{color:inherit;text-decoration:inherit}button,[role=button]{cursor:pointer}h1,h2,h3,h4,h5,h6{font-size:inherit;font-weight:inherit}ul,ol,menu{list-style:none;margin:0;padding:0}.hidden{display:none}.flex{display:flex}.block{display:block}.relative{position:relative}.absolute{position:absolute}.fixed{position:fixed}.sticky{position:sticky}.items-center{align-items:center}.justify-between{justify-content:space-between}.justify-center{justify-content:center}.gap-2{gap:.5rem}.gap-4{gap:1rem}.w-full{width:100%}.h-full{height:100%}.overflow-hidden{overflow:hidden}.bg-white{background-color:#fff}.bg-secondary{background-color:#1e293b}.text-white{color:#fff}.text-gray-900{color:#111827}.font-bold{font-weight:700}.font-semibold{font-weight:600}.font-medium{font-weight:500}.text-sm{font-size:.875rem;line-height:1.25rem}.text-xs{font-size:.75rem;line-height:1rem}.text-lg{font-size:1.125rem;line-height:1.75rem}.rounded-xl{border-radius:.75rem}.rounded-lg{border-radius:.5rem}.rounded-full{border-radius:9999px}.p-4{padding:1rem}.px-4{padding-left:1rem;padding-right:1rem}.px-5{padding-left:1.25rem;padding-right:1.25rem}.px-6{padding-left:1.5rem;padding-right:1.5rem}.py-2{padding-top:.5rem;padding-bottom:.5rem}.py-3{padding-top:.75rem;padding-bottom:.75rem}.py-4{padding-top:1rem;padding-bottom:1rem}.mb-2{margin-bottom:.5rem}.mb-4{margin-bottom:1rem}.mb-6{margin-bottom:1.5rem}.mt-18{margin-top:4.5rem}.mx-auto{margin-left:auto;margin-right:auto}.max-w-7xl{max-width:80rem}.border{border-width:1px}.border-b{border-bottom-width:1px}.border-border{border-color:#e2e8f0}.shadow-sm{box-shadow:0 1px 2px 0 rgb(0 0 0/.05)}.transition-all{transition-property:all;transition-timing-function:cubic-bezier(.4,0,.2,1);transition-duration:.15s}.opacity-0{opacity:0}.z-\[1000\]{z-index:1000}.z-\[2000\]{z-index:2000}.inset-0{inset:0}.top-0{top:0}.left-0{left:0}.right-0{right:0}.object-cover{object-fit:cover}.bg-gradient-to-b{background-image:linear-gradient(to bottom,var(--tw-gradient-stops))}.text-primary{color:#a51c30}.bg-primary{background-color:#a51c30}.bg-surface{background-color:#F8FAFC}.container{width:100%;margin-left:auto;margin-right:auto}@media(min-width:782px){.container{max-width:782px}.md\:flex{display:flex}}@media(min-width:1024px){.container{max-width:1024px}.lg\:flex{display:flex}.lg\:hidden{display:none}}@media(min-width:1280px){.container{max-width:1280px}}@media(min-width:1440px){.container{max-width:1440px}}@media(max-width:768px){.mobile\:hidden{display:none}.mobile\:px-4{padding-left:1rem;padding-right:1rem}}
    .invisible{visibility:hidden}.-translate-y-full{transform:translateY(-100%)}.translate-y-0{transform:translateY(0)}.translate-x-full{transform:translateX(100%)}.translate-x-0{transform:translateX(0)}.z-\[2001\]{z-index:2001}.z-\[1001\]{z-index:1001}.z-\[1002\]{z-index:1002}
    .site-header{position:fixed;top:0;left:0;right:0;z-index:1000;transition:all .3s ease}.site-header.scrolled{background:rgba(255,255,255,.98);backdrop-filter:blur(12px);box-shadow:0 1px 3px rgba(0,0,0,.08)}.mega-menu{position:absolute;top:100%;left:50%;transform:translateX(-50%);opacity:0;visibility:hidden;pointer-events:none;transition:all .2s ease}.nav-item:hover .mega-menu{opacity:1;visibility:visible;pointer-events:auto}.btn{display:inline-flex;align-items:center;justify-content:center;gap:.5rem;font-weight:600;border-radius:.75rem;transition:all .2s ease;cursor:pointer;border:none;text-decoration:none}.btn-primary{background:linear-gradient(135deg,#a51c30,#c41e3a);color:#fff;padding:.625rem 1.25rem;font-size:.875rem}.btn-primary:hover{background:linear-gradient(135deg,#8b1728,#a51c30);box-shadow:0 4px 12px rgba(165,28,48,.3)}
    </style>
    <?php if (!empty($extraHead)) echo $extraHead . "\n"; ?>
    <!-- Full CSS (preload for early discovery, render-blocking to prevent CLS) -->
    <link rel="preload" as="style" href="<?= asset('assets/css/styles.css') ?>">
    <link rel="stylesheet" href="<?= asset('assets/css/styles.css') ?>">

    <!-- Preconnect for Performance -->
    <link rel="preconnect" href="https://core.tixello.com">
    <link rel="dns-prefetch" href="https://core.tixello.com">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="dns-prefetch" href="//images.unsplash.com">

    <!-- Fonts (non-render-blocking: preload + print swap) -->
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"></noscript>

    <!-- Google Consent Mode v2 — MUST be before any tracking scripts -->
    <script>
    window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}
    (function(){
        var c=null;
        try{c=JSON.parse(localStorage.getItem('ambilet_cookie_consent'))}catch(e){}
        var m=c&&c.marketing,a=c&&c.analytics,f=c&&c.functional;
        gtag('consent','default',{
            'ad_storage':m?'granted':'denied',
            'ad_user_data':m?'granted':'denied',
            'ad_personalization':m?'granted':'denied',
            'analytics_storage':a?'granted':'denied',
            'functionality_storage':f?'granted':'denied',
            'personalization_storage':f?'granted':'denied',
            'security_storage':'granted',
            'wait_for_update':c?0:500
        });
        gtag('set','ads_data_redaction',true);
        gtag('set','url_passthrough',true);
    })();
    </script>

    <?php
    if (!isset($trackingHeadScripts)) {
        require_once __DIR__ . '/tracking.php';
    }
    if (!empty($trackingHeadScripts)): ?>
    <script>
    (function(){
        var h=<?= json_encode($trackingHeadScripts) ?>;
        var done=false;
        // Meta advanced matching for a logged-in customer who accepted marketing cookies:
        // the pixel snippet passes this to fbq('init') and hashes it before sending.
        try{
            var cc=JSON.parse(localStorage.getItem('ambilet_cookie_consent')||'null');
            if(cc&&cc.marketing&&localStorage.getItem('ambilet_user_type')==='customer'){
                var cu=JSON.parse(localStorage.getItem('ambilet_customer_data')||'null')||{},am={};
                if(cu.email)am.em=String(cu.email).trim().toLowerCase();
                if(cu.first_name)am.fn=String(cu.first_name).trim().toLowerCase();
                if(cu.last_name)am.ln=String(cu.last_name).trim().toLowerCase();
                var ph=String(cu.phone||'').replace(/\D/g,'');
                if(ph.length===10&&ph.charAt(0)==='0')ph='40'+ph.slice(1);
                ph=ph.replace(/^0+/,'');
                if(ph.length>=9)am.ph=ph;
                window.__fbAdvancedMatching=am;
            }
        }catch(e){}
        function go(){
            if(done)return;done=true;
            var d=document.createElement('div');d.innerHTML=h;
            d.querySelectorAll('script').forEach(function(s){
                var n=document.createElement('script');
                if(s.src){n.src=s.src;n.async=true}else{n.textContent=s.textContent}
                document.head.appendChild(n);
            });
        }
        // Any real interaction fires immediately — no reason to keep waiting.
        ['scroll','click','touchstart','mousemove','keydown'].forEach(function(e){
            window.addEventListener(e,go,{once:true,passive:true});
        });
        // Otherwise: shortly after load. Guard on readyState because `load` has
        // already fired by the time a cached page runs this, and a listener
        // added afterwards would never be called — the tag would then depend
        // entirely on the visitor interacting.
        function afterLoad(){setTimeout(go,1000);}
        if(document.readyState==='complete'){afterLoad();}
        else{window.addEventListener('load',afterLoad,{once:true});}
        // Hard backstop: if `load` stalls on a slow third-party resource we
        // still want the pageview.
        setTimeout(go,5000);
    })();
    </script>
    <?php endif; ?>

    <!-- Clean tracking params from URL after GA has read them -->
    <script>
    setTimeout(function(){
        if(!window.location.search)return;
        var p=new URLSearchParams(window.location.search),del=[];
        p.forEach(function(v,k){if(/^(_gl|_ga|_up|_gac|utm_)/.test(k))del.push(k)});
        if(del.length){
            del.forEach(function(k){p.delete(k)});
            var s=p.toString();
            history.replaceState(null,'',location.pathname+(s?'?'+s:'')+location.hash);
        }
    },15000);
    </script>

    <!-- Iconite SVG comune: ambIcon('ticket', 'w-4 h-4') -->
    <style>:where(.amb-icon){display:inline-block;width:1em;height:1em;vertical-align:-0.125em;flex-shrink:0}</style>
    <script src="<?= asset('assets/js/utils/icons.js') ?>"></script>

    <!-- Page-specific head content -->
    <?php if (isset($headExtra)) echo $headExtra; ?>
</head>
<?php
    $bgMap = ['bg-surface' => '#F8FAFC', 'bg-white' => '#fff', 'bg-slate-100' => '#f1f5f9', 'flex min-h-screen' => '#fff'];
    $bgClass = isset($bodyClass) ? $bodyClass : 'bg-white';
    $bgColor = $bgMap[$bgClass] ?? '#F8FAFC';
?>
<body class="<?= htmlspecialchars($bgClass) ?>" style="background:<?= $bgColor ?>">
<script>
(function(){
    var p=new URLSearchParams(window.location.search);
    var t=p.get('_admin_token');
    var ct=p.get('_admin_customer_token');
    // Venue owner impersonation (super-admin / marketplace admin
    // logging in as a venue-owner via /marketplace/tenants). Same
    // cookie mechanism the /venue/* shell reads at every request, so
    // after this handler runs the current page is fully authenticated
    // as that venue owner without any further round-trip.
    var vt=p.get('_admin_venue_token');
    if(t||ct||vt||p.get('_admin_artist_token')){try{sessionStorage.setItem('ambilet_impersonating','1');}catch(e){}}
    if(vt){
        try{
            var maxAge=60*60*24*30; // 30 days
            var secureFlag=window.location.protocol==='https:'?'; Secure':'';
            document.cookie='ambilet_venue_token='+encodeURIComponent(vt)+'; Path=/; Max-Age='+maxAge+'; SameSite=Lax'+secureFlag;
            document.cookie='ambilet_active_role=venue-owner; Path=/; Max-Age='+maxAge+'; SameSite=Lax'+secureFlag;
            // Wipe the "other role" markers so the switcher doesn't
            // confuse the admin into thinking the impersonated account
            // holds multi-role state.
            document.cookie='ambilet_token=; Path=/; Max-Age=-1';
            document.cookie='ambilet_organizer_token=; Path=/; Max-Age=-1';
        }catch(e){}
        p.delete('_admin_venue_token');
        history.replaceState(null,'',location.pathname+(p.toString()?'?'+p.toString():'')+location.hash);
        return;
    }
    if(ct){
        try{
            localStorage.setItem('ambilet_customer_token',ct);
            localStorage.setItem('ambilet_user_type','customer');
            localStorage.removeItem('ambilet_organizer_token');
            localStorage.removeItem('ambilet_organizer_data');
            // Stale customer_data from a previous customer (or demo) would render
            // first and confuse the admin doing impersonation. auth.js init()
            // self-heals by fetching /customer/me when data is missing.
            localStorage.removeItem('ambilet_customer_data');
        }catch(e){}
        p.delete('_admin_customer_token');
        history.replaceState(null,'',location.pathname+(p.toString()?'?'+p.toString():'')+location.hash);
        return;
    }
    var at=p.get('_admin_artist_token');
    if(at){
        try{
            localStorage.setItem('ambilet_artist_token',at);
            localStorage.setItem('ambilet_user_type','artist');
            localStorage.removeItem('ambilet_customer_token');
            localStorage.removeItem('ambilet_customer_data');
            localStorage.removeItem('ambilet_organizer_token');
            localStorage.removeItem('ambilet_organizer_data');
            localStorage.removeItem('ambilet_artist_data');
        }catch(e){}
        p.delete('_admin_artist_token');
        history.replaceState(null,'',location.pathname+(p.toString()?'?'+p.toString():'')+location.hash);
        return;
    }
    if(!t)return;
    try{
        localStorage.setItem('ambilet_organizer_token',t);
        localStorage.setItem('ambilet_user_type','organizer');
        localStorage.removeItem('ambilet_customer_token');
        localStorage.removeItem('ambilet_customer_data');
    }catch(e){}
    p.delete('_admin_token');
    history.replaceState(null,'',location.pathname+(p.toString()?'?'+p.toString():'')+location.hash);
})();
</script>
