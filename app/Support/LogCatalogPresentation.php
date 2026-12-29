<?php

namespace App\Support;

class LogCatalogPresentation
{
    private const BRANDS = [
        'tiktok' => ['label' => 'TikTok', 'terms' => ['tiktok']],
        'facebook' => ['label' => 'Facebook', 'terms' => ['facebook']],
        'instagram' => ['label' => 'Instagram', 'terms' => ['instagram']],
        'youtube' => ['label' => 'YouTube', 'terms' => ['youtube']],
        'whatsapp' => ['label' => 'WhatsApp', 'terms' => ['whatsapp']],
        'telegram' => ['label' => 'Telegram', 'terms' => ['telegram']],
        'twitter' => ['label' => 'X / Twitter', 'terms' => ['twitter', 'x.com']],
        'snapchat' => ['label' => 'Snapchat', 'terms' => ['snapchat']],
        'discord' => ['label' => 'Discord', 'terms' => ['discord']],
        'spotify' => ['label' => 'Spotify', 'terms' => ['spotify']],
        'twitch' => ['label' => 'Twitch', 'terms' => ['twitch']],
        'linkedin' => ['label' => 'LinkedIn', 'terms' => ['linkedin']],
        'pinterest' => ['label' => 'Pinterest', 'terms' => ['pinterest']],
        'reddit' => ['label' => 'Reddit', 'terms' => ['reddit']],
        'google' => ['label' => 'Google', 'terms' => ['google']],
        'netflix' => ['label' => 'Netflix', 'terms' => ['netflix']],
        'amazon' => ['label' => 'Amazon', 'terms' => ['amazon']],
        'apple' => ['label' => 'Apple', 'terms' => ['apple', 'icloud', 'itunes']],
        'microsoft' => ['label' => 'Microsoft', 'terms' => ['microsoft', 'outlook', 'hotmail']],
        'roblox' => ['label' => 'Roblox', 'terms' => ['roblox']],
        'steam' => ['label' => 'Steam', 'terms' => ['steam']],
        'openai' => ['label' => 'OpenAI', 'terms' => ['openai', 'chatgpt']],
        'paypal' => ['label' => 'PayPal', 'terms' => ['paypal']],
        'uber' => ['label' => 'Uber', 'terms' => ['uber']],
        'airbnb' => ['label' => 'Airbnb', 'terms' => ['airbnb']],
        'binance' => ['label' => 'Binance', 'terms' => ['binance']],
        'line' => ['label' => 'LINE', 'terms' => ['line']],
        'viber' => ['label' => 'Viber', 'terms' => ['viber']],
        'weibo' => ['label' => 'Weibo', 'terms' => ['weibo']],
        'yahoo' => ['label' => 'Yahoo', 'terms' => ['yahoo']],
    ];

    private const PRIORITY = [
        'tiktok', 'facebook', 'instagram', 'youtube', 'whatsapp',
        'telegram', 'twitter', 'snapchat', 'discord', 'google',
    ];

    private const COUNTRY_CODES = [
        'united states' => 'US', 'united states of america' => 'US', 'usa' => 'US', 'us' => 'US',
        'united kingdom' => 'GB', 'great britain' => 'GB', 'britain' => 'GB', 'uk' => 'GB',
        'canada' => 'CA', 'india' => 'IN', 'nigeria' => 'NG', 'germany' => 'DE', 'france' => 'FR',
        'australia' => 'AU', 'south africa' => 'ZA', 'united arab emirates' => 'AE', 'uae' => 'AE',
        'brazil' => 'BR', 'japan' => 'JP', 'italy' => 'IT', 'spain' => 'ES', 'turkey' => 'TR',
        'indonesia' => 'ID', 'vietnam' => 'VN', 'mexico' => 'MX', 'argentina' => 'AR',
        'philippines' => 'PH', 'egypt' => 'EG', 'kenya' => 'KE', 'ghana' => 'GH',
        'pakistan' => 'PK', 'bangladesh' => 'BD', 'poland' => 'PL', 'netherlands' => 'NL',
        'singapore' => 'SG', 'thailand' => 'TH', 'malaysia' => 'MY', 'saudi arabia' => 'SA',
        'israel' => 'IL', 'ukraine' => 'UA', 'russia' => 'RU', 'china' => 'CN',
        'sweden' => 'SE', 'switzerland' => 'CH', 'austria' => 'AT', 'belgium' => 'BE',
        'portugal' => 'PT', 'south korea' => 'KR', 'korea' => 'KR', 'taiwan' => 'TW',
        'new zealand' => 'NZ', 'ireland' => 'IE', 'norway' => 'NO', 'denmark' => 'DK',
        'finland' => 'FI', 'greece' => 'GR', 'romania' => 'RO', 'czech republic' => 'CZ',
        'czechia' => 'CZ', 'hong kong' => 'HK', 'colombia' => 'CO', 'chile' => 'CL',
        'peru' => 'PE', 'morocco' => 'MA', 'tanzania' => 'TZ', 'uganda' => 'UG',
        'sri lanka' => 'LK', 'nepal' => 'NP', 'serbia' => 'RS', 'croatia' => 'HR',
        'bulgaria' => 'BG', 'swaziland' => 'SZ', 'eswatini' => 'SZ', 'jamaica' => 'JM',
        'puerto rico' => 'PR', 'europe' => 'EU', 'european union' => 'EU',
    ];

    private const COUNTRY_NAMES = [
        'US' => 'United States', 'GB' => 'United Kingdom', 'CA' => 'Canada', 'IN' => 'India',
        'NG' => 'Nigeria', 'DE' => 'Germany', 'FR' => 'France', 'AU' => 'Australia',
        'ZA' => 'South Africa', 'AE' => 'United Arab Emirates', 'BR' => 'Brazil', 'JP' => 'Japan',
        'IT' => 'Italy', 'ES' => 'Spain', 'TR' => 'Turkey', 'ID' => 'Indonesia', 'VN' => 'Vietnam',
        'MX' => 'Mexico', 'AR' => 'Argentina', 'PH' => 'Philippines', 'EG' => 'Egypt', 'KE' => 'Kenya',
        'GH' => 'Ghana', 'PK' => 'Pakistan', 'BD' => 'Bangladesh', 'PL' => 'Poland', 'NL' => 'Netherlands',
        'SG' => 'Singapore', 'TH' => 'Thailand', 'MY' => 'Malaysia', 'SA' => 'Saudi Arabia',
        'IL' => 'Israel', 'UA' => 'Ukraine', 'RU' => 'Russia', 'CN' => 'China', 'SE' => 'Sweden',
        'CH' => 'Switzerland', 'AT' => 'Austria', 'BE' => 'Belgium', 'PT' => 'Portugal',
        'KR' => 'South Korea', 'TW' => 'Taiwan', 'NZ' => 'New Zealand', 'IE' => 'Ireland',
        'NO' => 'Norway', 'DK' => 'Denmark', 'FI' => 'Finland', 'GR' => 'Greece', 'RO' => 'Romania',
        'CZ' => 'Czechia', 'HK' => 'Hong Kong', 'CO' => 'Colombia', 'CL' => 'Chile', 'PE' => 'Peru',
        'MA' => 'Morocco', 'TZ' => 'Tanzania', 'UG' => 'Uganda', 'LK' => 'Sri Lanka', 'NP' => 'Nepal',
        'RS' => 'Serbia', 'HR' => 'Croatia', 'BG' => 'Bulgaria', 'SZ' => 'Eswatini', 'JM' => 'Jamaica',
        'PR' => 'Puerto Rico', 'EU' => 'Europe',
    ];

    public static function cleanText(?string $value): string
    {
        $text = trim((string) $value);

        for ($i = 0; $i < 3; $i++) {
            $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($decoded === $text) {
                break;
            }
            $text = $decoded;
        }

        return trim($text);
    }

    public static function presentation(
        string $name,
        ?string $description,
        ?string $country,
        ?string $countryCode,
        ?string $providerImage = null,
        ?string $brandHint = null
    ): array {
        $name = self::cleanText($name);
        $description = self::cleanText($description);
        $country = self::cleanText($country);
        $brandHint = self::cleanText($brandHint);
        $brand = self::brandFor($name)
            ?? self::brandFor($brandHint)
            ?? self::brandFor($description);
        [$country, $countryCode] = self::countryFor($country, $countryCode, $name . ' ' . $description);

        $image = self::httpsImage($providerImage);

        return [
            'name' => $name,
            'description' => $description,
            'country' => $country,
            'country_code' => $countryCode,
            'service_name' => $brand['label'] ?? self::fallbackLabel($name),
            'service_logo_url' => $image ?? ($brand ? 'https://cdn.simpleicons.org/' . $brand['slug'] : null),
            'service_initial' => self::initial($brand['label'] ?? $name),
        ];
    }

    public static function popularOrderSql(): string
    {
        $parts = [];
        $brandText = "LOWER(CONCAT(COALESCE(name, ''), ' ', COALESCE(category, '')))";
        foreach (self::PRIORITY as $priority => $brandKey) {
            $terms = self::BRANDS[$brandKey]['terms'];
            foreach ($terms as $term) {
                $safeTerm = str_replace("'", "''", $term);
                $parts[] = "WHEN {$brandText} LIKE '%{$safeTerm}%' THEN {$priority}";
            }
        }

        return 'CASE ' . implode(' ', $parts) . ' ELSE 100 END';
    }

    private static function brandFor(string $text): ?array
    {
        $text = strtolower($text);
        foreach (self::BRANDS as $slug => $brand) {
            foreach ($brand['terms'] as $term) {
                if (preg_match('/(?<![a-z0-9])' . preg_quote($term, '/') . '(?![a-z0-9])/', $text)) {
                    return ['slug' => $slug, 'label' => $brand['label']];
                }
            }
        }

        return null;
    }

    private static function countryFor(string $country, ?string $countryCode, string $text): array
    {
        $country = trim($country);
        $countryCode = strtoupper(trim((string) $countryCode));

        if (!preg_match('/^[A-Z]{2}$/', $countryCode)) {
            $countryCode = self::countryCodeFromName($countryCode) ?? self::countryCodeFromName($country);
        }

        if (!$countryCode || $countryCode === 'GL') {
            $countryCode = self::countryCodeFromText($text);
        }

        if ($countryCode) {
            $country = self::COUNTRY_NAMES[$countryCode] ?? ($country !== '' && !preg_match('/^[A-Z]{2,3}$/i', $country)
                ? $country
                : $countryCode);
            return [$country, $countryCode];
        }

        if ($country === '' || in_array(strtolower($country), ['global', 'worldwide', 'mixed', 'mixed ip'], true)) {
            return ['Global / Mixed', null];
        }

        return [$country, null];
    }

    private static function countryCodeFromName(string $name): ?string
    {
        $normalized = strtolower(trim($name));
        if (isset(self::COUNTRY_CODES[$normalized])) {
            return self::COUNTRY_CODES[$normalized];
        }

        if (preg_match('/^[a-z]{2}$/i', $normalized)) {
            return strtoupper($normalized);
        }

        return null;
    }

    private static function countryCodeFromText(string $text): ?string
    {
        $text = self::cleanText($text);
        $aliases = self::COUNTRY_CODES;
        uksort($aliases, fn ($left, $right) => strlen($right) <=> strlen($left));

        foreach ($aliases as $alias => $code) {
            if (strlen($alias) <= 3) {
                continue;
            }
            if (preg_match('/(?<![A-Za-z])' . preg_quote($alias, '/') . '(?![A-Za-z])/i', $text)) {
                return $code;
            }
        }

        if (preg_match('/(?<![A-Za-z])(USA|US|UK|UAE)(?![A-Za-z])/', $text, $match)) {
            return self::COUNTRY_CODES[strtolower($match[1])] ?? null;
        }

        return null;
    }

    private static function httpsImage(?string $url): ?string
    {
        $url = trim((string) $url);
        if (!filter_var($url, FILTER_VALIDATE_URL) || strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            return null;
        }

        return $url;
    }

    private static function fallbackLabel(string $name): string
    {
        $words = preg_split('/[\s|,:–—-]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return implode(' ', array_slice($words, 0, 2)) ?: 'Service';
    }

    private static function initial(string $name): string
    {
        $name = self::cleanText($name);
        if (preg_match('/^[^\p{L}\p{N}]*/u', $name, $match)) {
            $name = substr($name, strlen($match[0]));
        }

        return strtoupper(mb_substr($name !== '' ? $name : 'S', 0, 1));
    }
}
