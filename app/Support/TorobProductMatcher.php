<?php

namespace App\Support;

final class TorobProductMatcher
{
    public static function matches(string $itemTitle, string $candidateTitle, ?string $siteName = null): bool
    {
        $item = self::normalize(trim($itemTitle.' '.$siteName));
        $candidate = self::normalize($candidateTitle);

        if ($item === '' || $candidate === '') {
            return false;
        }

        if (self::isCompatible($candidate) && ! self::isCompatible($item)) {
            return false;
        }

        if (self::isUsed($candidate) && ! self::isUsed($item)) {
            return false;
        }

        $itemModels = self::modelTokens($item);

        foreach ($itemModels as $token) {
            if (! str_contains($candidate, $token)) {
                return false;
            }
        }

        $itemCapacity = self::capacityGb($item);
        $candidateCapacity = self::capacityGb($candidate);

        if ($itemCapacity !== null && $candidateCapacity !== null && $itemCapacity !== $candidateCapacity) {
            return false;
        }

        $itemFrequency = self::frequency($item);
        $candidateFrequency = self::frequency($candidate);

        if ($itemFrequency !== null && $candidateFrequency !== null && $itemFrequency !== $candidateFrequency) {
            return false;
        }

        $itemForm = self::formFactor($item);
        $candidateForm = self::formFactor($candidate);

        if ($itemForm !== null && $candidateForm !== null && $itemForm !== $candidateForm) {
            return false;
        }

        if ($itemModels !== []) {
            return true;
        }

        return self::tokenOverlap($item, $candidate) >= 0.7;
    }

    /**
     * @param  list<array<string, mixed>>  $results
     * @return array<string, mixed>|null
     */
    public static function bestMatch(string $itemTitle, array $results, ?string $siteName = null): ?array
    {
        $best = null;
        $bestScore = -1;

        foreach ($results as $result) {
            if (($result['is_adv'] ?? false) === true) {
                continue;
            }

            $title = trim((string) ($result['name1'] ?? '').' '.(string) ($result['name2'] ?? '').' '.(string) ($result['stock_status'] ?? ''));

            if ($title === '' || ! self::matches($itemTitle, $title, $siteName)) {
                continue;
            }

            $score = self::shopCount($result);

            if ($score > $bestScore) {
                $best = $result;
                $bestScore = $score;
            }
        }

        return $best;
    }

    public static function searchQuery(string $itemTitle, ?string $siteName = null): string
    {
        $source = trim((string) ($siteName ?: $itemTitle));
        $source = preg_replace('/\s+/u', ' ', $source) ?? $source;

        return mb_substr($source, 0, 120);
    }

    public static function normalize(string $value): string
    {
        $value = str_replace(
            ["\u{064A}", "\u{0643}", "\u{200C}", "\u{200D}", 'ي', 'ك'],
            ["\u{06CC}", "\u{06A9}", ' ', ' ', 'ی', 'ک'],
            $value,
        );
        $value = mb_strtolower($value, 'UTF-8');
        $value = str_replace(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $value);
        $value = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value) ?? $value;

        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    /**
     * @return list<string>
     */
    public static function modelTokens(string $normalized): array
    {
        preg_match_all('/\b(?=[a-z0-9]*[a-z])(?=[a-z0-9]*\d)[a-z0-9]{3,}\b/u', $normalized, $matches);

        $tokens = [];

        foreach ($matches[0] ?? [] as $token) {
            if (preg_match('/^\d+g(b)?$/', $token) || preg_match('/^(ddr|pc)\d/', $token)) {
                continue;
            }

            $tokens[] = $token;
        }

        return array_values(array_unique($tokens));
    }

    public static function shopCount(array $result): int
    {
        $text = self::normalize((string) ($result['shop_text'] ?? ''));

        if (preg_match('/(\d+)/', $text, $matches)) {
            return max(1, (int) $matches[1]);
        }

        return 1;
    }

    public static function isUsed(string $value): bool
    {
        $normalized = self::normalize($value);

        foreach (['کارکرده', 'استوک', 'used'] as $marker) {
            if (str_contains($normalized, self::normalize($marker))) {
                return true;
            }
        }

        return false;
    }

    private static function isCompatible(string $normalized): bool
    {
        $normalized = str_replace(self::normalize('طرح اصلی'), ' ', $normalized);

        foreach (['طرح', 'سازگار', 'compatible', 'ctech', 'فناپا', 'آویژه', 'gold aria', 'گلد آریا'] as $marker) {
            if (str_contains($normalized, self::normalize($marker))) {
                return true;
            }
        }

        return false;
    }

    private static function capacityGb(string $normalized): ?int
    {
        if (preg_match('/\b(\d+)\s*(گیگابایت|گیگ|gb|g)\b/u', $normalized, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    private static function frequency(string $normalized): ?int
    {
        if (preg_match('/\b(\d{3,5})\s*(mhz|مگاهرتز)?\b/u', $normalized, $matches)) {
            $value = (int) $matches[1];

            return $value >= 800 ? $value : null;
        }

        return null;
    }

    private static function formFactor(string $normalized): ?string
    {
        if (preg_match('/لپ تاپ|لپتاپ|notebook|sodimm|so dimm/u', $normalized)) {
            return 'notebook';
        }

        if (preg_match('/دسکتاپ|desktop|udimm|dimm/u', $normalized)) {
            return 'desktop';
        }

        return null;
    }

    private static function tokenOverlap(string $item, string $candidate): float
    {
        $itemTokens = array_values(array_filter(explode(' ', $item), fn (string $token): bool => mb_strlen($token) >= 2));
        $candidateTokens = explode(' ', $candidate);

        if ($itemTokens === []) {
            return 0;
        }

        $hits = 0;

        foreach ($itemTokens as $token) {
            if (in_array($token, $candidateTokens, true)) {
                $hits++;
            }
        }

        return $hits / count($itemTokens);
    }
}
