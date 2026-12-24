<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables;

/**
 * The key conflict policy applied when a new value is written under a key
 * that already exists.
 *
 * Used by: toArray, toDictionary, merge, appendKeyed, prependKeyed, flip
 * and other key-producing terminal/merge methods.
 *
 * @api
 */
/*
 * Gelistirici anlatti — KeyConflict (Türkçe).
 *
 * enum YENI motorla birlikte gelir; terminal metodlarinin
 * (toArray vb.) bu politikayi parametre olarak almasi G6'daki sozlesme
 * gocunde yapilacak.
 */
enum KeyConflict
{
    /**
     * The existing (first) value is kept; the new value is ignored.
     * Silent policy: data loss happens on the new-value side.
     */
    case FirstWins;

    /**
     * The new (last) value overwrites the existing one.
     * Silent policy: data loss happens on the old-value side.
     * Closest behaviour to PHP's array_merge / "+" operator reflex.
     */
    case LastWins;

    /**
     * Throws on conflict.
     * Safest policy: under the "a key is an identity" model, two records
     * under the same identity are inconsistent; an error is raised instead
     * of passing silently. This is the recommended default.
     */
    case Throw;
}