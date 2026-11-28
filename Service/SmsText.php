<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\Service;

/**
 * Pomocnicze operacje na numerze i treści SMS (bez zależności — łatwe do testowania).
 */
final class SmsText
{
    private const POLISH_MAP = [
        'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
        'Ą' => 'A', 'Ć' => 'C', 'Ę' => 'E', 'Ł' => 'L', 'Ń' => 'N', 'Ó' => 'O', 'Ś' => 'S', 'Ź' => 'Z', 'Ż' => 'Z',
    ];

    /** Znaki alfabetu GSM 03.38 (bez rozszerzeń) — reszta wymusza kodowanie UCS-2 (70 znaków). */
    private const GSM_CHARS = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
    private const GSM_EXTENDED = '^{}\\[~]|€';

    /**
     * Normalizacja do E.164. Zwraca null, gdy numeru nie da się rozpoznać.
     *
     * 500 600 700 → +48500600700; 48500600700 → +48500600700; 0048… → +48…; +44… zostaje.
     */
    public static function normalizePhone(?string $raw): ?string
    {
        if (null === $raw) {
            return null;
        }

        $number = preg_replace('/[\s\-().\/]+/u', '', trim($raw)) ?? '';
        if ('' === $number) {
            return null;
        }

        if (str_starts_with($number, '00')) {
            $number = '+'.substr($number, 2);
        }

        if (!str_starts_with($number, '+')) {
            if (1 === preg_match('/^\d{9}$/', $number)) {
                $number = '+48'.$number;
            } elseif (1 === preg_match('/^48\d{9}$/', $number)) {
                $number = '+'.$number;
            } else {
                return null;
            }
        }

        return 1 === preg_match('/^\+[1-9]\d{7,14}$/', $number) ? $number : null;
    }

    public static function stripPolishDiacritics(string $text): string
    {
        return strtr($text, self::POLISH_MAP);
    }

    /**
     * @return array{length: int, unicode: bool, limit: int, parts: int}
     */
    public static function measure(string $text): array
    {
        $unicode = false;
        $length  = 0;
        foreach (mb_str_split($text) as $char) {
            if (str_contains(self::GSM_EXTENDED, $char)) {
                $length += 2;
            } elseif (str_contains(self::GSM_CHARS, $char)) {
                ++$length;
            } else {
                $unicode = true;
                break;
            }
        }

        if ($unicode) {
            $length = mb_strlen($text);
            $limit  = 70;
            $parts  = $length <= 70 ? 1 : (int) ceil($length / 67);
        } else {
            $limit = 160;
            $parts = $length <= 160 ? 1 : (int) ceil($length / 153);
        }

        return ['length' => $length, 'unicode' => $unicode, 'limit' => $limit, 'parts' => max(1, $parts)];
    }
}
