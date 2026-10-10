<?php

declare(strict_types=1);

namespace Gek\Collections\Utils;

/**
 * F.11-pre.3 (2026-10-07) — Dictionary "ikili katman" motorunun sentinel'i.
 *
 * `_data[$hash]` iki durumda olur:
 *   - `array{0: TKey, 1: TValue}`  → tekil (çakışmasız) oge
 *   - `ChainSentinel`              → o hash icin `_chains[$hash]` zinciri var
 *
 * Tespit her zaman `is_array()` ile yapilir; sentinel'in KIMLIKI onemli
 * DEGIL. Static singleton (process-basina tek nesne; instance-basina
 * nesne uretimi YOK — F.11-pre.3 benchmark karnesindeki kucuk-N churn
 * kazancinin parcasidir).
 */
final class ChainSentinel
{
    private function __construct()
    {
    }

    /**
     * @return self
     */
    public static function get(): self
    {
        static $instance = null;
        return $instance ??= new self();
    }
}
