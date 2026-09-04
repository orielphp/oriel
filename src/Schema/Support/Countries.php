<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Collator;
use InvalidArgumentException;
use Locale;

/**
 * The ISO 3166-1 alpha-2 country vocabulary (ADR-0076): the option source
 * behind `Country::make()`, and the dial-code table behind `Phone::make()`.
 *
 * THE LIST IS DATA, NOT A DERIVATION, and that is a finding rather than a
 * convenience. Neither platform can enumerate ISO 3166-1. The browser cannot
 * enumerate territories at all — ECMA-402 defines six keys for
 * `Intl.supportedValuesOf` and `Intl.supportedValuesOf('region')` throws
 * `RangeError`, while `currency`, `timeZone`, `unit`, `calendar`, `collation`
 * and `numberingSystem` all return arrays in the same call. PHP's
 * `ResourceBundle::create('en', 'ICUDATA-region')['Countries']` does enumerate,
 * but it yields CLDR's TERRITORY set: 295 entries, 31 of them UN M49 numeric
 * macro-regions, and the alpha-2 remainder still carrying `AC`, `CP`, `CQ`,
 * `DG`, `EA`, `EU`, `EZ`, `IC`, `QO`, `TA`, `UN`, `XA`, `XB`, `XK` and `ZZ`,
 * which are exceptionally reserved, user-assigned or macro codes rather than
 * countries. Filtering those leaves exactly the 249 officially assigned codes
 * below, which is the set a `Rule::in()` can be written against.
 *
 * THE NAMES ARE DERIVED, which is the other half. The English name beside each
 * code is a FALLBACK, never the label: `options()` resolves every label through
 * `Locale::getDisplayRegion()`, so a French page reads "Nouvelle-Zélande"
 * without Oriel shipping a translation table. That mirrors
 * `DateConstraint::monthOptions()`, which reads its labels off Carbon's
 * `getTranslatedMonthName()` rather than carrying twelve strings per locale.
 *
 * ext-intl IS NOT REQUIRED, deliberately. Oriel already leans on it through
 * `money()` — `Number::currency()` calls `ensureIntlExtensionIsInstalled()` and
 * throws outright without it — but that dependency is undeclared and reaches
 * only authors who format money. Making a country picker the thing that
 * hard-fails an install would widen an existing implicit requirement into an
 * explicit one for everybody, so the labels degrade to English instead. The
 * CODES, which is what the value contract rests on, never touch the extension.
 *
 * DIAL CODES ARE A SECOND FACET OF THE SAME VOCABULARY, keyed by the same
 * codes, so the two tables cannot drift apart into two country lists. Seven ISO
 * codes have no entry because they have no country calling code of their own —
 * `AQ`, `BV`, `GS`, `HM`, `PN`, `TF` and `UM`, every one of them uninhabited or
 * near-uninhabited — so a phone picker offers 242 countries where a country
 * picker offers 249. THE CODES ARE NOT UNIQUE: eleven are shared, `+1` alone
 * spanning twenty-five countries, which is why `countryForDialCode()` is
 * documented as a longest-prefix best effort that decides a FLAG and never a
 * value.
 */
final class Countries
{
    /**
     * The 249 officially assigned ISO 3166-1 alpha-2 codes with their English
     * names, which are the no-intl fallback. Sorted by code; `options()` sorts
     * the RESOLVED labels, which is the order a reader scans.
     *
     * @var array<string, string>
     */
    private const array NAMES = [
        'AD' => 'Andorra',
        'AE' => 'United Arab Emirates',
        'AF' => 'Afghanistan',
        'AG' => 'Antigua & Barbuda',
        'AI' => 'Anguilla',
        'AL' => 'Albania',
        'AM' => 'Armenia',
        'AO' => 'Angola',
        'AQ' => 'Antarctica',
        'AR' => 'Argentina',
        'AS' => 'American Samoa',
        'AT' => 'Austria',
        'AU' => 'Australia',
        'AW' => 'Aruba',
        'AX' => 'Åland Islands',
        'AZ' => 'Azerbaijan',
        'BA' => 'Bosnia & Herzegovina',
        'BB' => 'Barbados',
        'BD' => 'Bangladesh',
        'BE' => 'Belgium',
        'BF' => 'Burkina Faso',
        'BG' => 'Bulgaria',
        'BH' => 'Bahrain',
        'BI' => 'Burundi',
        'BJ' => 'Benin',
        'BL' => 'St. Barthélemy',
        'BM' => 'Bermuda',
        'BN' => 'Brunei',
        'BO' => 'Bolivia',
        'BQ' => 'Caribbean Netherlands',
        'BR' => 'Brazil',
        'BS' => 'Bahamas',
        'BT' => 'Bhutan',
        'BV' => 'Bouvet Island',
        'BW' => 'Botswana',
        'BY' => 'Belarus',
        'BZ' => 'Belize',
        'CA' => 'Canada',
        'CC' => 'Cocos (Keeling) Islands',
        'CD' => 'Congo - Kinshasa',
        'CF' => 'Central African Republic',
        'CG' => 'Congo - Brazzaville',
        'CH' => 'Switzerland',
        'CI' => 'Côte d’Ivoire',
        'CK' => 'Cook Islands',
        'CL' => 'Chile',
        'CM' => 'Cameroon',
        'CN' => 'China',
        'CO' => 'Colombia',
        'CR' => 'Costa Rica',
        'CU' => 'Cuba',
        'CV' => 'Cape Verde',
        'CW' => 'Curaçao',
        'CX' => 'Christmas Island',
        'CY' => 'Cyprus',
        'CZ' => 'Czechia',
        'DE' => 'Germany',
        'DJ' => 'Djibouti',
        'DK' => 'Denmark',
        'DM' => 'Dominica',
        'DO' => 'Dominican Republic',
        'DZ' => 'Algeria',
        'EC' => 'Ecuador',
        'EE' => 'Estonia',
        'EG' => 'Egypt',
        'EH' => 'Western Sahara',
        'ER' => 'Eritrea',
        'ES' => 'Spain',
        'ET' => 'Ethiopia',
        'FI' => 'Finland',
        'FJ' => 'Fiji',
        'FK' => 'Falkland Islands',
        'FM' => 'Micronesia',
        'FO' => 'Faroe Islands',
        'FR' => 'France',
        'GA' => 'Gabon',
        'GB' => 'United Kingdom',
        'GD' => 'Grenada',
        'GE' => 'Georgia',
        'GF' => 'French Guiana',
        'GG' => 'Guernsey',
        'GH' => 'Ghana',
        'GI' => 'Gibraltar',
        'GL' => 'Greenland',
        'GM' => 'Gambia',
        'GN' => 'Guinea',
        'GP' => 'Guadeloupe',
        'GQ' => 'Equatorial Guinea',
        'GR' => 'Greece',
        'GS' => 'South Georgia & South Sandwich Islands',
        'GT' => 'Guatemala',
        'GU' => 'Guam',
        'GW' => 'Guinea-Bissau',
        'GY' => 'Guyana',
        'HK' => 'Hong Kong SAR China',
        'HM' => 'Heard & McDonald Islands',
        'HN' => 'Honduras',
        'HR' => 'Croatia',
        'HT' => 'Haiti',
        'HU' => 'Hungary',
        'ID' => 'Indonesia',
        'IE' => 'Ireland',
        'IL' => 'Israel',
        'IM' => 'Isle of Man',
        'IN' => 'India',
        'IO' => 'British Indian Ocean Territory',
        'IQ' => 'Iraq',
        'IR' => 'Iran',
        'IS' => 'Iceland',
        'IT' => 'Italy',
        'JE' => 'Jersey',
        'JM' => 'Jamaica',
        'JO' => 'Jordan',
        'JP' => 'Japan',
        'KE' => 'Kenya',
        'KG' => 'Kyrgyzstan',
        'KH' => 'Cambodia',
        'KI' => 'Kiribati',
        'KM' => 'Comoros',
        'KN' => 'St. Kitts & Nevis',
        'KP' => 'North Korea',
        'KR' => 'South Korea',
        'KW' => 'Kuwait',
        'KY' => 'Cayman Islands',
        'KZ' => 'Kazakhstan',
        'LA' => 'Laos',
        'LB' => 'Lebanon',
        'LC' => 'St. Lucia',
        'LI' => 'Liechtenstein',
        'LK' => 'Sri Lanka',
        'LR' => 'Liberia',
        'LS' => 'Lesotho',
        'LT' => 'Lithuania',
        'LU' => 'Luxembourg',
        'LV' => 'Latvia',
        'LY' => 'Libya',
        'MA' => 'Morocco',
        'MC' => 'Monaco',
        'MD' => 'Moldova',
        'ME' => 'Montenegro',
        'MF' => 'St. Martin',
        'MG' => 'Madagascar',
        'MH' => 'Marshall Islands',
        'MK' => 'North Macedonia',
        'ML' => 'Mali',
        'MM' => 'Myanmar (Burma)',
        'MN' => 'Mongolia',
        'MO' => 'Macao SAR China',
        'MP' => 'Northern Mariana Islands',
        'MQ' => 'Martinique',
        'MR' => 'Mauritania',
        'MS' => 'Montserrat',
        'MT' => 'Malta',
        'MU' => 'Mauritius',
        'MV' => 'Maldives',
        'MW' => 'Malawi',
        'MX' => 'Mexico',
        'MY' => 'Malaysia',
        'MZ' => 'Mozambique',
        'NA' => 'Namibia',
        'NC' => 'New Caledonia',
        'NE' => 'Niger',
        'NF' => 'Norfolk Island',
        'NG' => 'Nigeria',
        'NI' => 'Nicaragua',
        'NL' => 'Netherlands',
        'NO' => 'Norway',
        'NP' => 'Nepal',
        'NR' => 'Nauru',
        'NU' => 'Niue',
        'NZ' => 'New Zealand',
        'OM' => 'Oman',
        'PA' => 'Panama',
        'PE' => 'Peru',
        'PF' => 'French Polynesia',
        'PG' => 'Papua New Guinea',
        'PH' => 'Philippines',
        'PK' => 'Pakistan',
        'PL' => 'Poland',
        'PM' => 'St. Pierre & Miquelon',
        'PN' => 'Pitcairn Islands',
        'PR' => 'Puerto Rico',
        'PS' => 'Palestinian Territories',
        'PT' => 'Portugal',
        'PW' => 'Palau',
        'PY' => 'Paraguay',
        'QA' => 'Qatar',
        'RE' => 'Réunion',
        'RO' => 'Romania',
        'RS' => 'Serbia',
        'RU' => 'Russia',
        'RW' => 'Rwanda',
        'SA' => 'Saudi Arabia',
        'SB' => 'Solomon Islands',
        'SC' => 'Seychelles',
        'SD' => 'Sudan',
        'SE' => 'Sweden',
        'SG' => 'Singapore',
        'SH' => 'St. Helena',
        'SI' => 'Slovenia',
        'SJ' => 'Svalbard & Jan Mayen',
        'SK' => 'Slovakia',
        'SL' => 'Sierra Leone',
        'SM' => 'San Marino',
        'SN' => 'Senegal',
        'SO' => 'Somalia',
        'SR' => 'Suriname',
        'SS' => 'South Sudan',
        'ST' => 'São Tomé & Príncipe',
        'SV' => 'El Salvador',
        'SX' => 'Sint Maarten',
        'SY' => 'Syria',
        'SZ' => 'Eswatini',
        'TC' => 'Turks & Caicos Islands',
        'TD' => 'Chad',
        'TF' => 'French Southern Territories',
        'TG' => 'Togo',
        'TH' => 'Thailand',
        'TJ' => 'Tajikistan',
        'TK' => 'Tokelau',
        'TL' => 'Timor-Leste',
        'TM' => 'Turkmenistan',
        'TN' => 'Tunisia',
        'TO' => 'Tonga',
        'TR' => 'Türkiye',
        'TT' => 'Trinidad & Tobago',
        'TV' => 'Tuvalu',
        'TW' => 'Taiwan',
        'TZ' => 'Tanzania',
        'UA' => 'Ukraine',
        'UG' => 'Uganda',
        'UM' => 'U.S. Outlying Islands',
        'US' => 'United States',
        'UY' => 'Uruguay',
        'UZ' => 'Uzbekistan',
        'VA' => 'Vatican City',
        'VC' => 'St. Vincent & Grenadines',
        'VE' => 'Venezuela',
        'VG' => 'British Virgin Islands',
        'VI' => 'U.S. Virgin Islands',
        'VN' => 'Vietnam',
        'VU' => 'Vanuatu',
        'WF' => 'Wallis & Futuna',
        'WS' => 'Samoa',
        'YE' => 'Yemen',
        'YT' => 'Mayotte',
        'ZA' => 'South Africa',
        'ZM' => 'Zambia',
        'ZW' => 'Zimbabwe',
    ];

    /**
     * ITU-T E.164 country calling codes, for the 242 ISO codes that have one.
     *
     * @var array<string, string>
     */
    private const array DIAL_CODES = [
        'AD' => '+376',
        'AE' => '+971',
        'AF' => '+93',
        'AG' => '+1',
        'AI' => '+1',
        'AL' => '+355',
        'AM' => '+374',
        'AO' => '+244',
        'AR' => '+54',
        'AS' => '+1',
        'AT' => '+43',
        'AU' => '+61',
        'AW' => '+297',
        'AX' => '+358',
        'AZ' => '+994',
        'BA' => '+387',
        'BB' => '+1',
        'BD' => '+880',
        'BE' => '+32',
        'BF' => '+226',
        'BG' => '+359',
        'BH' => '+973',
        'BI' => '+257',
        'BJ' => '+229',
        'BL' => '+590',
        'BM' => '+1',
        'BN' => '+673',
        'BO' => '+591',
        'BQ' => '+599',
        'BR' => '+55',
        'BS' => '+1',
        'BT' => '+975',
        'BW' => '+267',
        'BY' => '+375',
        'BZ' => '+501',
        'CA' => '+1',
        'CC' => '+61',
        'CD' => '+243',
        'CF' => '+236',
        'CG' => '+242',
        'CH' => '+41',
        'CI' => '+225',
        'CK' => '+682',
        'CL' => '+56',
        'CM' => '+237',
        'CN' => '+86',
        'CO' => '+57',
        'CR' => '+506',
        'CU' => '+53',
        'CV' => '+238',
        'CW' => '+599',
        'CX' => '+61',
        'CY' => '+357',
        'CZ' => '+420',
        'DE' => '+49',
        'DJ' => '+253',
        'DK' => '+45',
        'DM' => '+1',
        'DO' => '+1',
        'DZ' => '+213',
        'EC' => '+593',
        'EE' => '+372',
        'EG' => '+20',
        'EH' => '+212',
        'ER' => '+291',
        'ES' => '+34',
        'ET' => '+251',
        'FI' => '+358',
        'FJ' => '+679',
        'FK' => '+500',
        'FM' => '+691',
        'FO' => '+298',
        'FR' => '+33',
        'GA' => '+241',
        'GB' => '+44',
        'GD' => '+1',
        'GE' => '+995',
        'GF' => '+594',
        'GG' => '+44',
        'GH' => '+233',
        'GI' => '+350',
        'GL' => '+299',
        'GM' => '+220',
        'GN' => '+224',
        'GP' => '+590',
        'GQ' => '+240',
        'GR' => '+30',
        'GT' => '+502',
        'GU' => '+1',
        'GW' => '+245',
        'GY' => '+592',
        'HK' => '+852',
        'HN' => '+504',
        'HR' => '+385',
        'HT' => '+509',
        'HU' => '+36',
        'ID' => '+62',
        'IE' => '+353',
        'IL' => '+972',
        'IM' => '+44',
        'IN' => '+91',
        'IO' => '+246',
        'IQ' => '+964',
        'IR' => '+98',
        'IS' => '+354',
        'IT' => '+39',
        'JE' => '+44',
        'JM' => '+1',
        'JO' => '+962',
        'JP' => '+81',
        'KE' => '+254',
        'KG' => '+996',
        'KH' => '+855',
        'KI' => '+686',
        'KM' => '+269',
        'KN' => '+1',
        'KP' => '+850',
        'KR' => '+82',
        'KW' => '+965',
        'KY' => '+1',
        'KZ' => '+7',
        'LA' => '+856',
        'LB' => '+961',
        'LC' => '+1',
        'LI' => '+423',
        'LK' => '+94',
        'LR' => '+231',
        'LS' => '+266',
        'LT' => '+370',
        'LU' => '+352',
        'LV' => '+371',
        'LY' => '+218',
        'MA' => '+212',
        'MC' => '+377',
        'MD' => '+373',
        'ME' => '+382',
        'MF' => '+590',
        'MG' => '+261',
        'MH' => '+692',
        'MK' => '+389',
        'ML' => '+223',
        'MM' => '+95',
        'MN' => '+976',
        'MO' => '+853',
        'MP' => '+1',
        'MQ' => '+596',
        'MR' => '+222',
        'MS' => '+1',
        'MT' => '+356',
        'MU' => '+230',
        'MV' => '+960',
        'MW' => '+265',
        'MX' => '+52',
        'MY' => '+60',
        'MZ' => '+258',
        'NA' => '+264',
        'NC' => '+687',
        'NE' => '+227',
        'NF' => '+672',
        'NG' => '+234',
        'NI' => '+505',
        'NL' => '+31',
        'NO' => '+47',
        'NP' => '+977',
        'NR' => '+674',
        'NU' => '+683',
        'NZ' => '+64',
        'OM' => '+968',
        'PA' => '+507',
        'PE' => '+51',
        'PF' => '+689',
        'PG' => '+675',
        'PH' => '+63',
        'PK' => '+92',
        'PL' => '+48',
        'PM' => '+508',
        'PR' => '+1',
        'PS' => '+970',
        'PT' => '+351',
        'PW' => '+680',
        'PY' => '+595',
        'QA' => '+974',
        'RE' => '+262',
        'RO' => '+40',
        'RS' => '+381',
        'RU' => '+7',
        'RW' => '+250',
        'SA' => '+966',
        'SB' => '+677',
        'SC' => '+248',
        'SD' => '+249',
        'SE' => '+46',
        'SG' => '+65',
        'SH' => '+290',
        'SI' => '+386',
        'SJ' => '+47',
        'SK' => '+421',
        'SL' => '+232',
        'SM' => '+378',
        'SN' => '+221',
        'SO' => '+252',
        'SR' => '+597',
        'SS' => '+211',
        'ST' => '+239',
        'SV' => '+503',
        'SX' => '+1',
        'SY' => '+963',
        'SZ' => '+268',
        'TC' => '+1',
        'TD' => '+235',
        'TG' => '+228',
        'TH' => '+66',
        'TJ' => '+992',
        'TK' => '+690',
        'TL' => '+670',
        'TM' => '+993',
        'TN' => '+216',
        'TO' => '+676',
        'TR' => '+90',
        'TT' => '+1',
        'TV' => '+688',
        'TW' => '+886',
        'TZ' => '+255',
        'UA' => '+380',
        'UG' => '+256',
        'US' => '+1',
        'UY' => '+598',
        'UZ' => '+998',
        'VA' => '+39',
        'VC' => '+1',
        'VE' => '+58',
        'VG' => '+1',
        'VI' => '+1',
        'VN' => '+84',
        'VU' => '+678',
        'WF' => '+681',
        'WS' => '+685',
        'YE' => '+967',
        'YT' => '+262',
        'ZA' => '+27',
        'ZM' => '+260',
        'ZW' => '+263',
    ];

    /**
     * Every ISO 3166-1 alpha-2 code, ascending.
     *
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::NAMES);
    }

    /** Whether a code is an assigned ISO 3166-1 alpha-2 code. */
    public static function has(string $code): bool
    {
        return array_key_exists(strtoupper($code), self::NAMES);
    }

    /**
     * The localized country name, or null for an unknown code. Falls back to
     * the bundled English name when ext-intl is absent.
     */
    public static function name(string $code, ?string $locale = null): ?string
    {
        $code = strtoupper($code);

        if (! array_key_exists($code, self::NAMES)) {
            return null;
        }

        if (! extension_loaded('intl')) {
            return self::NAMES[$code];
        }

        // A region subtag alone is not a locale, so it is prefixed to be read
        // as one; an ICU miss returns the input back, which is the fallback cue.
        // getDisplayRegion() is string|false, and false is one more miss.
        $display = Locale::getDisplayRegion('-'.$code, $locale ?? Locale::getDefault());

        if ($display === false || $display === '' || $display === $code) {
            return self::NAMES[$code];
        }

        return $display;
    }

    /**
     * Every country as a code => localized-name map, ordered by label so the
     * list reads alphabetically in the reader's own language rather than in
     * English code order.
     *
     * @return array<string, string>
     */
    public static function options(?string $locale = null): array
    {
        $options = [];

        foreach (array_keys(self::NAMES) as $code) {
            $options[$code] = self::name($code, $locale) ?? $code;
        }

        return self::sortedByLabel($options, $locale);
    }

    /**
     * The named countries only, in the order the labels sort. An unknown code
     * is refused rather than silently dropped, because a curated list that
     * quietly loses a member is a list the author cannot check.
     *
     * @param  list<string>  $codes
     * @return array<string, string>
     */
    public static function only(array $codes, ?string $locale = null): array
    {
        $options = [];

        foreach ($codes as $code) {
            $code = strtoupper($code);

            if (! array_key_exists($code, self::NAMES)) {
                throw new InvalidArgumentException(sprintf('Unknown ISO 3166-1 alpha-2 country code "%s".', $code));
            }

            $options[$code] = self::name($code, $locale) ?? $code;
        }

        return self::sortedByLabel($options, $locale);
    }

    /**
     * Every country except the named ones.
     *
     * @param  list<string>  $codes
     * @return array<string, string>
     */
    public static function except(array $codes, ?string $locale = null): array
    {
        foreach ($codes as $code) {
            if (! array_key_exists(strtoupper($code), self::NAMES)) {
                throw new InvalidArgumentException(sprintf('Unknown ISO 3166-1 alpha-2 country code "%s".', $code));
            }
        }

        $excluded = array_map(strtoupper(...), $codes);

        return self::only(array_values(array_diff(self::codes(), $excluded)), $locale);
    }

    /**
     * Codes that have a country calling code, ascending.
     *
     * @return list<string>
     */
    public static function dialableCodes(): array
    {
        return array_keys(self::DIAL_CODES);
    }

    /** The `+`-prefixed calling code, or null when the country has none. */
    public static function dialCode(string $code): ?string
    {
        return self::DIAL_CODES[strtoupper($code)] ?? null;
    }

    /**
     * The country a `+`-prefixed dial code most likely names.
     *
     * THIS DECIDES A FLAG, NEVER A VALUE. Eleven calling codes are shared and
     * `+1` alone covers twenty-five countries, so an E.164 string does not
     * determine its country without the per-country prefix rules only a
     * libphonenumber-class dataset carries. The resolution is therefore
     * deterministic rather than correct: the longest dial code that matches,
     * and among the countries sharing it, `$prefer` when it is one of them,
     * else the lowest code. The submitted value is unaffected either way.
     */
    public static function countryForDialCode(string $dialCode, ?string $prefer = null): ?string
    {
        $matches = array_keys(self::DIAL_CODES, $dialCode, true);

        if ($matches === []) {
            return null;
        }

        $prefer = $prefer === null ? null : strtoupper($prefer);

        if ($prefer !== null && in_array($prefer, $matches, true)) {
            return $prefer;
        }

        sort($matches);

        return $matches[0];
    }

    /**
     * The longest dial code that prefixes an E.164 string, which is how a
     * stored value is split back into a picker country and a national number.
     */
    public static function longestDialCodeFor(string $e164): ?string
    {
        if (! str_starts_with($e164, '+')) {
            return null;
        }

        $unique = array_unique(array_values(self::DIAL_CODES));
        usort($unique, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($unique as $dialCode) {
            if (str_starts_with($e164, $dialCode)) {
                return $dialCode;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $options
     * @return array<string, string>
     */
    private static function sortedByLabel(array $options, ?string $locale = null): array
    {
        // Collation follows the labels: with ext-intl the labels are localized
        // and `Collator` sorts them the way that locale does, so "Aland" files
        // under A rather than after Z; without it the labels are the bundled
        // English names, which `strcmp` already orders correctly.
        if (extension_loaded('intl')) {
            $collator = new Collator($locale ?? Locale::getDefault());

            uasort($options, static fn (string $a, string $b): int => $collator->compare($a, $b) ?: 0);

            return $options;
        }

        uasort($options, strcmp(...));

        return $options;
    }
}
