<?php
declare(strict_types=1);

use Cake\Validation\Validation;
use Migrations\BaseMigration;

/**
 * FCS_BANK_ACCOUNT_HOLDER, FCS_BANK_ACCOUNT_IBAN and FCS_BANK_ACCOUNT_BIC (for the EPC QR code) are prefilled from FCS_BANK_ACCOUNT_DATA.
 * FCS_BANK_ACCOUNT_DATA stays unchanged and is still shown as additional info.
 */
class SplitBankAccountData extends BaseMigration
{

    private const BANK_SEGMENT_REGEX = '/bank|raiba|raika|raiffeisen|sparkasse|kremse|konto|bankstelle|\bbst\.|\bbawag\b|\bhypo\b|\berste\b/iu';

    public function up(): void
    {
        $oldRow = $this->fetchRow("SELECT value FROM fcs_configuration WHERE name = 'FCS_BANK_ACCOUNT_DATA'");
        if ($oldRow === false) {
            // new installation: migrations run before InitDataSeed, which inserts the new configurations
            return;
        }
        $appNameRow = $this->fetchRow("SELECT value FROM fcs_configuration WHERE name = 'FCS_APP_NAME'");

        $parsed = self::parse(
            (string) $oldRow['value'],
            (string) ($appNameRow['value'] ?? ''),
        );

        $this->table('fcs_configuration')->insert([
            ['name' => 'FCS_BANK_ACCOUNT_HOLDER', 'active' => 1, 'value' => $parsed['holder'], 'type' => 'text', 'position' => 1310],
            ['name' => 'FCS_BANK_ACCOUNT_IBAN', 'active' => 1, 'value' => $parsed['iban'], 'type' => 'text', 'position' => 1320],
            ['name' => 'FCS_BANK_ACCOUNT_BIC', 'active' => 1, 'value' => $parsed['bic'], 'type' => 'text', 'position' => 1330],
        ])->saveData();
    }

    /**
     * @return array{holder: string, iban: string, bic: string}
     */
    public static function parse(string $bankAccountData, string $fallbackHolder): array
    {
        $result = ['holder' => '', 'iban' => '', 'bic' => ''];

        $text = html_entity_decode(strip_tags($bankAccountData), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        $ibanMatch = self::findIban($text);
        if ($ibanMatch === null) {
            // without iban no qr code is possible and holder / bic make no sense
            return $result;
        }
        $result['iban'] = $ibanMatch['iban'];

        if (preg_match('/\bBIC\s*:?\s*([A-Z0-9]{8}(?:[A-Z0-9]{3})?)\b/i', $text, $bicMatches)) {
            $bic = strtoupper($bicMatches[1]);
            if (preg_match(BIC_REGEX, $bic)) {
                $result['bic'] = $bic;
            }
        }

        $holder = self::findHolder($text, $ibanMatch['offset']);
        $result['holder'] = mb_substr($holder !== '' ? $holder : trim($fallbackHolder), 0, 70);

        return $result;
    }

    /**
     * @return array{iban: string, offset: int}|null
     */
    private static function findIban(string $text): ?array
    {
        if (!preg_match('/\b[A-Z]{2} ?\d{2}(?: ?[A-Z0-9]){11,30}/', $text, $matches, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        // the match can contain following text like "BIC", so take the longest prefix with a valid checksum
        $candidate = str_replace(' ', '', $matches[0][0]);
        for ($length = strlen($candidate); $length >= 15; $length--) {
            $iban = substr($candidate, 0, $length);
            if (Validation::iban($iban)) {
                return ['iban' => $iban, 'offset' => $matches[0][1]];
            }
        }
        return null;
    }

    private static function findHolder(string $text, int $ibanOffset): string
    {
        $separators = '[;|\/]|\bIBAN\b|\bBIC\b|$';

        // explicit label, e.g. "Empfänger: Schoichner-Kistl / IBAN: ..."
        if (preg_match('/(?<!\p{L})(?:Empfänger|Kontoinhaber(?::in)?|Inhaber(?::in)?|Name|Konto)\s*:\s*(.+?)\s*(?=' . $separators . ')/iu', $text, $matches)) {
            $holder = self::cleanUp($matches[1]);
            if ($holder !== '' && !preg_match(self::BANK_SEGMENT_REGEX, $holder)) {
                return $holder;
            }
        }

        // text before iban, e.g. "Raiffeisenbank Region Schwanenstadt / Gutes von Dahoam / IBAN: ..."
        $prefix = substr($text, 0, $ibanOffset);
        $prefix = (string) preg_replace('/[\s\/|,;:–-]*(?:IBAN)?[\s:]*$/iu', '', $prefix);
        $prefix = self::cleanUp($prefix);
        if ($prefix === '') {
            return '';
        }

        $segments = array_filter(array_map(
            [self::class, 'cleanUp'],
            (array) preg_split('/\s*(?:[\/|,;]|\s[-–]\s)\s*/u', $prefix),
        ), fn($segment) => $segment !== '');
        $nonBankSegments = array_filter($segments, fn($segment) => !preg_match(self::BANK_SEGMENT_REGEX, $segment));

        if (count($nonBankSegments) === count($segments)) {
            return $prefix;
        }
        return implode(' ', $nonBankSegments);
    }

    private static function cleanUp(string $value): string
    {
        return trim($value, " \t\n\r\0\x0B/|,;:-–");
    }

}
