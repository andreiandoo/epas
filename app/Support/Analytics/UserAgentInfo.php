<?php

namespace App\Support\Analytics;

/**
 * Device / browser / OS of a visitor's User-Agent for the analytics tables, plus a bot check.
 *
 * The older parsers left a third of the traffic without a browser: Facebook and Instagram
 * in-app browsers on iPhone (no "Safari/…Version/"), Chrome and Firefox on iOS (CriOS / FxiOS)
 * and Android WebViews. In-app browsers are reported under the app's name ("Facebook",
 * "Instagram"…), since that is what matters for the funnel (3-D Secure trouble, handoff).
 */
class UserAgentInfo
{
    /** Crawlers, link previews, monitors and scripts: not visitors. */
    private const BOT_PATTERN = '/bot\b|bot\/|crawl|spider|slurp|facebookexternalhit|facebookcatalog|Facebot|meta-externalagent|'
        . 'WhatsApp|TelegramBot|Twitterbot|Discordbot|Slackbot|LinkedInBot|Pinterestbot|SkypeUriPreview|Embedly|'
        . 'HeadlessChrome|Lighthouse|PageSpeed|GTmetrix|Pingdom|UptimeRobot|StatusCake|Google-InspectionTool|'
        . 'Google-Read-Aloud|APIs-Google|Mediapartners-Google|AdsBot|bingpreview|AhrefsBot|SemrushBot|MJ12bot|'
        . 'DotBot|PetalBot|YandexBot|Bytespider|GPTBot|ClaudeBot|PerplexityBot|CCBot|Amazonbot|python-requests|'
        . 'python-urllib|curl\/|wget\/|Go-http-client|okhttp|axios\/|node-fetch|Java\/|libwww|Scrapy|'
        . 'Ambilet Marketplace|Tixello-Tracking-Proxy/i';

    /** In-app browsers, checked before the engine (they all also say "Chrome" or "AppleWebKit"). */
    private const IN_APP = [
        'Instagram' => '/Instagram/i',
        'Facebook' => '/FBAN|FBAV|FB_IAB|FBIOS|FB4A|FBSS/',
        'TikTok' => '/musical_ly|BytedanceWebview|TikTok|trill_/i',
        'Messenger' => '/MessengerForiOS|Orca-Android/i',
        'Snapchat' => '/Snapchat/i',
        'LinkedIn' => '/LinkedInApp/i',
        'Pinterest' => '/Pinterest/i',
        'Google App' => '/ GSA\//',
    ];

    public static function isBot(?string $ua): bool
    {
        $ua = trim((string) $ua);

        return $ua === '' || (bool) preg_match(self::BOT_PATTERN, $ua);
    }

    /**
     * @return array{device_type: string, device_brand: ?string, browser: ?string, browser_version: ?string, os: ?string, os_version: ?string, in_app: ?string}
     */
    public static function parse(?string $ua): array
    {
        $ua = (string) $ua;

        $deviceType = 'desktop';
        // Android tablets have no "Mobile" anywhere (an app's suffix can end in "Android")
        if (preg_match('/iPad|Tablet/i', $ua) || (stripos($ua, 'Android') !== false && stripos($ua, 'Mobile') === false)) {
            $deviceType = 'tablet';
        } elseif (preg_match('/Mobile|iPhone|iPod|Android.*Mobile|webOS|BlackBerry|Opera Mini|IEMobile/i', $ua)) {
            $deviceType = 'mobile';
        }

        $deviceBrand = null;
        if (preg_match('/iPhone|iPad|iPod|Macintosh/i', $ua)) {
            $deviceBrand = 'Apple';
        } elseif (preg_match('/Samsung|SM-[A-Z]\d/i', $ua)) {
            $deviceBrand = 'Samsung';
        } elseif (preg_match('/Huawei|HONOR/i', $ua)) {
            $deviceBrand = 'Huawei';
        } elseif (preg_match('/Xiaomi|Redmi|POCO/i', $ua)) {
            $deviceBrand = 'Xiaomi';
        }

        $inApp = null;
        foreach (self::IN_APP as $name => $pattern) {
            if (preg_match($pattern, $ua)) {
                $inApp = $name;
                break;
            }
        }

        $browser = $inApp;
        $version = null;
        if ($browser === null) {
            $engines = [
                'Edge' => '/Edg(?:e|A|iOS)?\/([\d.]+)/',
                'Opera' => '/(?:OPR|OPiOS)\/([\d.]+)/',
                'Samsung Internet' => '/SamsungBrowser\/([\d.]+)/',
                'Yandex' => '/YaBrowser\/([\d.]+)/',
                'Chrome' => '/(?:CriOS|Chrome)\/([\d.]+)/',
                'Firefox' => '/(?:FxiOS|Firefox)\/([\d.]+)/',
            ];
            foreach ($engines as $name => $pattern) {
                if (preg_match($pattern, $ua, $m)) {
                    $browser = $name;
                    $version = $m[1];
                    break;
                }
            }
            // An Android app's embedded browser says Chrome too, but carries "; wv)"
            if ($browser === 'Chrome' && preg_match('/; wv\)/', $ua)) {
                $browser = 'Android WebView';
            }
            if ($browser === null && preg_match('/Version\/([\d.]+).*Safari\//', $ua, $m)) {
                $browser = 'Safari';
                $version = $m[1];
            }
            if ($browser === null && preg_match('/iPhone|iPad|iPod/', $ua) && str_contains($ua, 'AppleWebKit')) {
                $browser = 'iOS WebView';
            }
        }

        $os = null;
        $osVersion = null;
        if (preg_match('/Windows NT (\d+\.\d+)/i', $ua, $m)) {
            $os = 'Windows';
            $osVersion = $m[1];
        } elseif (preg_match('/(?:iPhone|CPU) OS (\d+[._]\d+)/i', $ua, $m)) {
            $os = 'iOS';
            $osVersion = str_replace('_', '.', $m[1]);
        } elseif (preg_match('/Android (\d+[\.\d]*)/i', $ua, $m)) {
            $os = 'Android';
            $osVersion = $m[1];
        } elseif (preg_match('/Mac OS X (\d+[._]\d+[._]?\d*)/i', $ua, $m)) {
            $os = 'macOS';
            $osVersion = str_replace('_', '.', $m[1]);
        } elseif (preg_match('/CrOS/i', $ua)) {
            $os = 'ChromeOS';
        } elseif (preg_match('/Linux/i', $ua)) {
            $os = 'Linux';
        }

        return [
            'device_type' => $deviceType,
            'device_brand' => $deviceBrand,
            'browser' => $browser,
            'browser_version' => $version ? explode('.', $version)[0] . '.' . (explode('.', $version)[1] ?? '0') : null,
            'os' => $os,
            'os_version' => $osVersion,
            'in_app' => $inApp,
        ];
    }
}
