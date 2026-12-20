<?php

namespace App\Support;

/**
 * The countries a nationality, an address or a certificate can name, as
 * ISO 3166-1 alpha-2 codes.
 *
 * Stored as the code, never as a name, so a record reads the same in Arabic
 * and English and a list can be filtered by it. Names come from the ICU data
 * PHP ships with (`intl`), with the code standing in where that extension is
 * missing. The list follows the usage of the institutions this system is
 * built for: Palestine is named «فلسطين» / "Palestine", and Israel is not
 * offered.
 */
final class Countries
{
    public const CODES = [
        'AD', 'AE', 'AF', 'AG', 'AI', 'AL', 'AM', 'AO', 'AQ', 'AR', 'AS', 'AT', 'AU', 'AW', 'AX', 'AZ',
        'BA', 'BB', 'BD', 'BE', 'BF', 'BG', 'BH', 'BI', 'BJ', 'BL', 'BM', 'BN', 'BO', 'BQ', 'BR', 'BS',
        'BT', 'BV', 'BW', 'BY', 'BZ', 'CA', 'CC', 'CD', 'CF', 'CG', 'CH', 'CI', 'CK', 'CL', 'CM', 'CN',
        'CO', 'CR', 'CU', 'CV', 'CW', 'CX', 'CY', 'CZ', 'DE', 'DJ', 'DK', 'DM', 'DO', 'DZ', 'EC', 'EE',
        'EG', 'EH', 'ER', 'ES', 'ET', 'FI', 'FJ', 'FK', 'FM', 'FO', 'FR', 'GA', 'GB', 'GD', 'GE', 'GF',
        'GG', 'GH', 'GI', 'GL', 'GM', 'GN', 'GP', 'GQ', 'GR', 'GS', 'GT', 'GU', 'GW', 'GY', 'HK', 'HM',
        'HN', 'HR', 'HT', 'HU', 'ID', 'IE', 'IM', 'IN', 'IO', 'IQ', 'IR', 'IS', 'IT', 'JE', 'JM', 'JO',
        'JP', 'KE', 'KG', 'KH', 'KI', 'KM', 'KN', 'KP', 'KR', 'KW', 'KY', 'KZ', 'LA', 'LB', 'LC', 'LI',
        'LK', 'LR', 'LS', 'LT', 'LU', 'LV', 'LY', 'MA', 'MC', 'MD', 'ME', 'MF', 'MG', 'MH', 'MK', 'ML',
        'MM', 'MN', 'MO', 'MP', 'MQ', 'MR', 'MS', 'MT', 'MU', 'MV', 'MW', 'MX', 'MY', 'MZ', 'NA', 'NC',
        'NE', 'NF', 'NG', 'NI', 'NL', 'NO', 'NP', 'NR', 'NU', 'NZ', 'OM', 'PA', 'PE', 'PF', 'PG', 'PH',
        'PK', 'PL', 'PM', 'PN', 'PR', 'PS', 'PT', 'PW', 'PY', 'QA', 'RE', 'RO', 'RS', 'RU', 'RW', 'SA',
        'SB', 'SC', 'SD', 'SE', 'SG', 'SH', 'SI', 'SJ', 'SK', 'SL', 'SM', 'SN', 'SO', 'SR', 'SS', 'ST',
        'SV', 'SX', 'SY', 'SZ', 'TC', 'TD', 'TF', 'TG', 'TH', 'TJ', 'TK', 'TL', 'TM', 'TN', 'TO', 'TR',
        'TT', 'TV', 'TW', 'TZ', 'UA', 'UG', 'UM', 'US', 'UY', 'UZ', 'VA', 'VC', 'VE', 'VG', 'VI', 'VN',
        'VU', 'WF', 'WS', 'YE', 'YT', 'ZA', 'ZM', 'ZW',
    ];

    /** Where the ICU name is not the one these institutions use. */
    private const NAMES = [
        'PS' => ['ar' => 'فلسطين', 'en' => 'Palestine'],
    ];

    public static function valid(?string $code): bool
    {
        return $code !== null && in_array(strtoupper($code), self::CODES, true);
    }

    /** The country's name in the language asked for, or its code when no name is known. */
    public static function name(?string $code, string $locale = 'ar'): string
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return '';
        }
        $language = $locale === 'en' ? 'en' : 'ar';
        if (isset(self::NAMES[$code])) {
            return self::NAMES[$code][$language];
        }
        if (class_exists(\Locale::class)) {
            $name = \Locale::getDisplayRegion('-'.$code, $language);
            if (is_string($name) && $name !== '' && $name !== $code) {
                return $name;
            }
        }

        return $code;
    }

    /** The common short forms people type, besides the names themselves. */
    private const ALIASES = [
        'سورية' => 'SY', 'syria' => 'SY', 'السعودية' => 'SA', 'الامارات' => 'AE', 'uae' => 'AE',
        'usa' => 'US', 'امريكا' => 'US', 'uk' => 'GB', 'بريطانيا' => 'GB',
    ];

    /** @var array<string, string>|null folded name => code, built once */
    private static ?array $byName = null;

    /**
     * The code a cell of an import names: the code itself, or the country's
     * name in Arabic or English.
     */
    public static function fromText(string $text): ?string
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        if (self::valid($text)) {
            return strtoupper($text);
        }

        if (self::$byName === null) {
            self::$byName = [];
            foreach (self::CODES as $code) {
                foreach (['ar', 'en'] as $language) {
                    self::$byName[self::fold(self::name($code, $language))] ??= $code;
                }
            }
            foreach (self::ALIASES as $alias => $code) {
                self::$byName[self::fold($alias)] ??= $code;
            }
        }

        return self::$byName[self::fold($text)] ?? null;
    }

    /** Case, the Arabic article's hamza forms and spaces folded, so names compare as people type them. */
    private static function fold(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = str_replace(['أ', 'إ', 'آ', 'ة', 'ى'], ['ا', 'ا', 'ا', 'ه', 'ي'], $text);

        return (string) preg_replace('/\s+/u', ' ', $text);
    }
}
