<?php

declare(strict_types=1);

namespace Cenx\Telephony;

use Cenx\I18n\Translator;

/**
 * Internationale Vorwahlen (ITU-T E.164) mit Ländernamen auf Deutsch und
 * Englisch, für die Länder-Auswahl der Anrufbeschränkungen. Die Vorwahl steht
 * ohne 00; Länder im nordamerikanischen Nummernplan (+1) mit ihrer
 * Bereichsvorwahl, damit z. B. Jamaika einzeln gesperrt werden kann.
 */
final class CountryCodes
{
    /** @var array<string, array{0: string, 1: string}> Vorwahl => [deutsch, englisch] */
    private const COUNTRIES = [
        '1' => ['USA und Kanada (ganzer Nummernplan +1)', 'USA and Canada (entire +1 numbering plan)'],
        '1242' => ['Bahamas', 'Bahamas'],
        '1246' => ['Barbados', 'Barbados'],
        '1264' => ['Anguilla', 'Anguilla'],
        '1268' => ['Antigua und Barbuda', 'Antigua and Barbuda'],
        '1284' => ['Britische Jungferninseln', 'British Virgin Islands'],
        '1345' => ['Kaimaninseln', 'Cayman Islands'],
        '1441' => ['Bermuda', 'Bermuda'],
        '1473' => ['Grenada', 'Grenada'],
        '1649' => ['Turks- und Caicosinseln', 'Turks and Caicos Islands'],
        '1664' => ['Montserrat', 'Montserrat'],
        '1758' => ['St. Lucia', 'Saint Lucia'],
        '1767' => ['Dominica', 'Dominica'],
        '1784' => ['St. Vincent und die Grenadinen', 'Saint Vincent and the Grenadines'],
        '1809,1829,1849' => ['Dominikanische Republik', 'Dominican Republic'],
        '1868' => ['Trinidad und Tobago', 'Trinidad and Tobago'],
        '1869' => ['St. Kitts und Nevis', 'Saint Kitts and Nevis'],
        '1876,1658' => ['Jamaika', 'Jamaica'],
        '20' => ['Ägypten', 'Egypt'],
        '211' => ['Südsudan', 'South Sudan'],
        '212' => ['Marokko', 'Morocco'],
        '213' => ['Algerien', 'Algeria'],
        '216' => ['Tunesien', 'Tunisia'],
        '218' => ['Libyen', 'Libya'],
        '220' => ['Gambia', 'Gambia'],
        '221' => ['Senegal', 'Senegal'],
        '222' => ['Mauretanien', 'Mauritania'],
        '223' => ['Mali', 'Mali'],
        '224' => ['Guinea', 'Guinea'],
        '225' => ['Elfenbeinküste', 'Ivory Coast'],
        '226' => ['Burkina Faso', 'Burkina Faso'],
        '227' => ['Niger', 'Niger'],
        '228' => ['Togo', 'Togo'],
        '229' => ['Benin', 'Benin'],
        '230' => ['Mauritius', 'Mauritius'],
        '231' => ['Liberia', 'Liberia'],
        '232' => ['Sierra Leone', 'Sierra Leone'],
        '233' => ['Ghana', 'Ghana'],
        '234' => ['Nigeria', 'Nigeria'],
        '235' => ['Tschad', 'Chad'],
        '236' => ['Zentralafrikanische Republik', 'Central African Republic'],
        '237' => ['Kamerun', 'Cameroon'],
        '238' => ['Kap Verde', 'Cape Verde'],
        '239' => ['São Tomé und Príncipe', 'São Tomé and Príncipe'],
        '240' => ['Äquatorialguinea', 'Equatorial Guinea'],
        '241' => ['Gabun', 'Gabon'],
        '242' => ['Republik Kongo', 'Republic of the Congo'],
        '243' => ['Demokratische Republik Kongo', 'Democratic Republic of the Congo'],
        '244' => ['Angola', 'Angola'],
        '245' => ['Guinea-Bissau', 'Guinea-Bissau'],
        '246' => ['Diego Garcia', 'Diego Garcia'],
        '248' => ['Seychellen', 'Seychelles'],
        '249' => ['Sudan', 'Sudan'],
        '250' => ['Ruanda', 'Rwanda'],
        '251' => ['Äthiopien', 'Ethiopia'],
        '252' => ['Somalia', 'Somalia'],
        '253' => ['Dschibuti', 'Djibouti'],
        '254' => ['Kenia', 'Kenya'],
        '255' => ['Tansania', 'Tanzania'],
        '256' => ['Uganda', 'Uganda'],
        '257' => ['Burundi', 'Burundi'],
        '258' => ['Mosambik', 'Mozambique'],
        '260' => ['Sambia', 'Zambia'],
        '261' => ['Madagaskar', 'Madagascar'],
        '262' => ['Réunion und Mayotte', 'Réunion and Mayotte'],
        '263' => ['Simbabwe', 'Zimbabwe'],
        '264' => ['Namibia', 'Namibia'],
        '265' => ['Malawi', 'Malawi'],
        '266' => ['Lesotho', 'Lesotho'],
        '267' => ['Botsuana', 'Botswana'],
        '268' => ['Eswatini', 'Eswatini'],
        '269' => ['Komoren', 'Comoros'],
        '27' => ['Südafrika', 'South Africa'],
        '290' => ['St. Helena', 'Saint Helena'],
        '291' => ['Eritrea', 'Eritrea'],
        '297' => ['Aruba', 'Aruba'],
        '298' => ['Färöer', 'Faroe Islands'],
        '299' => ['Grönland', 'Greenland'],
        '30' => ['Griechenland', 'Greece'],
        '31' => ['Niederlande', 'Netherlands'],
        '32' => ['Belgien', 'Belgium'],
        '33' => ['Frankreich', 'France'],
        '34' => ['Spanien', 'Spain'],
        '350' => ['Gibraltar', 'Gibraltar'],
        '351' => ['Portugal', 'Portugal'],
        '352' => ['Luxemburg', 'Luxembourg'],
        '353' => ['Irland', 'Ireland'],
        '354' => ['Island', 'Iceland'],
        '355' => ['Albanien', 'Albania'],
        '356' => ['Malta', 'Malta'],
        '357' => ['Zypern', 'Cyprus'],
        '358' => ['Finnland', 'Finland'],
        '359' => ['Bulgarien', 'Bulgaria'],
        '36' => ['Ungarn', 'Hungary'],
        '370' => ['Litauen', 'Lithuania'],
        '371' => ['Lettland', 'Latvia'],
        '372' => ['Estland', 'Estonia'],
        '373' => ['Moldau', 'Moldova'],
        '374' => ['Armenien', 'Armenia'],
        '375' => ['Belarus', 'Belarus'],
        '376' => ['Andorra', 'Andorra'],
        '377' => ['Monaco', 'Monaco'],
        '378' => ['San Marino', 'San Marino'],
        '380' => ['Ukraine', 'Ukraine'],
        '381' => ['Serbien', 'Serbia'],
        '382' => ['Montenegro', 'Montenegro'],
        '383' => ['Kosovo', 'Kosovo'],
        '385' => ['Kroatien', 'Croatia'],
        '386' => ['Slowenien', 'Slovenia'],
        '387' => ['Bosnien und Herzegowina', 'Bosnia and Herzegovina'],
        '389' => ['Nordmazedonien', 'North Macedonia'],
        '39' => ['Italien und Vatikanstadt', 'Italy and Vatican City'],
        '40' => ['Rumänien', 'Romania'],
        '41' => ['Schweiz', 'Switzerland'],
        '420' => ['Tschechien', 'Czech Republic'],
        '421' => ['Slowakei', 'Slovakia'],
        '423' => ['Liechtenstein', 'Liechtenstein'],
        '44' => ['Vereinigtes Königreich', 'United Kingdom'],
        '45' => ['Dänemark', 'Denmark'],
        '46' => ['Schweden', 'Sweden'],
        '47' => ['Norwegen', 'Norway'],
        '48' => ['Polen', 'Poland'],
        '49' => ['Deutschland', 'Germany'],
        '500' => ['Falklandinseln', 'Falkland Islands'],
        '501' => ['Belize', 'Belize'],
        '502' => ['Guatemala', 'Guatemala'],
        '503' => ['El Salvador', 'El Salvador'],
        '504' => ['Honduras', 'Honduras'],
        '505' => ['Nicaragua', 'Nicaragua'],
        '506' => ['Costa Rica', 'Costa Rica'],
        '507' => ['Panama', 'Panama'],
        '509' => ['Haiti', 'Haiti'],
        '51' => ['Peru', 'Peru'],
        '52' => ['Mexiko', 'Mexico'],
        '53' => ['Kuba', 'Cuba'],
        '54' => ['Argentinien', 'Argentina'],
        '55' => ['Brasilien', 'Brazil'],
        '56' => ['Chile', 'Chile'],
        '57' => ['Kolumbien', 'Colombia'],
        '58' => ['Venezuela', 'Venezuela'],
        '590' => ['Guadeloupe', 'Guadeloupe'],
        '591' => ['Bolivien', 'Bolivia'],
        '592' => ['Guyana', 'Guyana'],
        '593' => ['Ecuador', 'Ecuador'],
        '594' => ['Französisch-Guayana', 'French Guiana'],
        '595' => ['Paraguay', 'Paraguay'],
        '596' => ['Martinique', 'Martinique'],
        '597' => ['Suriname', 'Suriname'],
        '598' => ['Uruguay', 'Uruguay'],
        '599' => ['Curaçao und Karibische Niederlande', 'Curaçao and Caribbean Netherlands'],
        '60' => ['Malaysia', 'Malaysia'],
        '61' => ['Australien', 'Australia'],
        '62' => ['Indonesien', 'Indonesia'],
        '63' => ['Philippinen', 'Philippines'],
        '64' => ['Neuseeland', 'New Zealand'],
        '65' => ['Singapur', 'Singapore'],
        '66' => ['Thailand', 'Thailand'],
        '670' => ['Osttimor', 'East Timor'],
        '672' => ['Australische Außengebiete', 'Australian External Territories'],
        '673' => ['Brunei', 'Brunei'],
        '674' => ['Nauru', 'Nauru'],
        '675' => ['Papua-Neuguinea', 'Papua New Guinea'],
        '676' => ['Tonga', 'Tonga'],
        '677' => ['Salomonen', 'Solomon Islands'],
        '678' => ['Vanuatu', 'Vanuatu'],
        '679' => ['Fidschi', 'Fiji'],
        '680' => ['Palau', 'Palau'],
        '681' => ['Wallis und Futuna', 'Wallis and Futuna'],
        '682' => ['Cookinseln', 'Cook Islands'],
        '683' => ['Niue', 'Niue'],
        '685' => ['Samoa', 'Samoa'],
        '686' => ['Kiribati', 'Kiribati'],
        '687' => ['Neukaledonien', 'New Caledonia'],
        '688' => ['Tuvalu', 'Tuvalu'],
        '689' => ['Französisch-Polynesien', 'French Polynesia'],
        '690' => ['Tokelau', 'Tokelau'],
        '691' => ['Mikronesien', 'Micronesia'],
        '692' => ['Marshallinseln', 'Marshall Islands'],
        '7' => ['Russland und Kasachstan', 'Russia and Kazakhstan'],
        '81' => ['Japan', 'Japan'],
        '82' => ['Südkorea', 'South Korea'],
        '84' => ['Vietnam', 'Vietnam'],
        '850' => ['Nordkorea', 'North Korea'],
        '852' => ['Hongkong', 'Hong Kong'],
        '853' => ['Macau', 'Macau'],
        '855' => ['Kambodscha', 'Cambodia'],
        '856' => ['Laos', 'Laos'],
        '86' => ['China', 'China'],
        '880' => ['Bangladesch', 'Bangladesh'],
        '886' => ['Taiwan', 'Taiwan'],
        '90' => ['Türkei', 'Turkey'],
        '91' => ['Indien', 'India'],
        '92' => ['Pakistan', 'Pakistan'],
        '93' => ['Afghanistan', 'Afghanistan'],
        '94' => ['Sri Lanka', 'Sri Lanka'],
        '95' => ['Myanmar', 'Myanmar'],
        '960' => ['Malediven', 'Maldives'],
        '961' => ['Libanon', 'Lebanon'],
        '962' => ['Jordanien', 'Jordan'],
        '963' => ['Syrien', 'Syria'],
        '964' => ['Irak', 'Iraq'],
        '965' => ['Kuwait', 'Kuwait'],
        '966' => ['Saudi-Arabien', 'Saudi Arabia'],
        '967' => ['Jemen', 'Yemen'],
        '968' => ['Oman', 'Oman'],
        '970' => ['Palästina', 'Palestine'],
        '971' => ['Vereinigte Arabische Emirate', 'United Arab Emirates'],
        '972' => ['Israel', 'Israel'],
        '973' => ['Bahrain', 'Bahrain'],
        '974' => ['Katar', 'Qatar'],
        '975' => ['Bhutan', 'Bhutan'],
        '976' => ['Mongolei', 'Mongolia'],
        '977' => ['Nepal', 'Nepal'],
        '98' => ['Iran', 'Iran'],
        '992' => ['Tadschikistan', 'Tajikistan'],
        '993' => ['Turkmenistan', 'Turkmenistan'],
        '994' => ['Aserbaidschan', 'Azerbaijan'],
        '995' => ['Georgien', 'Georgia'],
        '996' => ['Kirgisistan', 'Kyrgyzstan'],
        '998' => ['Usbekistan', 'Uzbekistan'],
    ];

    /**
     * Alle Länder als Vorwahl(en) => Name in der aktuellen Sprache, nach Namen sortiert.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        $english = (Translator::current()?->locale() ?? Translator::SOURCE) === 'en';
        $list = [];
        foreach (self::COUNTRIES as $codes => $names) {
            $list[(string) $codes] = $english ? $names[1] : $names[0];
        }
        uasort($list, static fn (string $a, string $b): int => strcmp(self::sortKey($a), self::sortKey($b)));

        return $list;
    }

    /**
     * Name eines Landes zu seinen Vorwahlen, z. B. '1876,1658' => 'Jamaika'.
     */
    public static function name(string $codes): ?string
    {
        return self::all()[$codes] ?? null;
    }

    /**
     * Präfixe zum Wählen ohne Amtsholung, z. B. '1876,1658' => ['001876', '001658'].
     *
     * @return list<string>
     */
    public static function prefixes(string $codes): array
    {
        return array_map(static fn (string $c): string => '00' . $c, explode(',', $codes));
    }

    public static function exists(string $codes): bool
    {
        return isset(self::COUNTRIES[$codes]);
    }

    private static function sortKey(string $name): string
    {
        return strtr($name, ['Ä' => 'A', 'Ö' => 'O', 'Ü' => 'U', 'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'São' => 'Sao']);
    }
}
