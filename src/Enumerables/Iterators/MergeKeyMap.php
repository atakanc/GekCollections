<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Enumerables\KeyConflict;
use Gek\Collections\Exceptions\InvalidOperationException;

/**
 * Anahtar-koruyan birlesme (merge) icin anahtar -> deger haritasi.
 *
 * Build fazinda outer akisi, ardindan other akisi bu haritaya yuklenir.
 * Cakisma politikasi KeyConflict ile belirlenir:
 *  - FirstWins: mevcut deger kalir, yeni deger yok sayilir.
 *  - LastWins:  yeni deger mevcut degerin uzerine yazar.
 *  - Throw:     cakismada InvalidOperationException.
 *
 * Ekleme sirasi (insertion order) korunur; sonuc bu sirayla verilir.
 *
 * Esitlik/hash EqualityComparer sozlesmenle kurulur (PHP array anahtari
 * yerine hash index kullanilir; boylece string/int anahtar tipleri ve ozel
 * esitlik semantigi korunur).
 */
final class MergeKeyMap
{
    /**
     * hash -> list<index>. Ayni kovadaki girdiler entries[] uzerinden tutulur.
     *
     * @var array<int, list<int>>
     */
    private array $buckets = [];

    /**
     * Ekleme sirasiyla [key, value] girdileri.
     *
     * @var list<array{key: mixed, value: mixed}>
     */
    private array $entries = [];

    private readonly EqualityComparerInterface $comparer;

    public function __construct(
        ?EqualityComparerInterface $equalityComparer,
        private readonly KeyConflict $onConflict
    ) {
        $this->comparer = $equalityComparer ?? EqualityComparer::Default();
    }

    /**
     * Anahtar-deger ciftini haritaya ekler.
     *
     * @throws InvalidOperationException cakisma Throw politikasindaysa
     */
    public function add(mixed $key, mixed $value): void
    {
        $hash = $this->comparer->getHashCodeObject($key);

        foreach ($this->buckets[$hash] ?? [] as $idx) {
            if ($this->comparer->equalsObjects($this->entries[$idx]['key'], $key)) {
                // Cakisma: politikayi uygula.
                $this->entries[$idx]['value'] = $this->resolve($this->entries[$idx]['value'], $value);
                return;
            }
        }

        $idx = count($this->entries);
        $this->entries[] = ['key' => $key, 'value' => $value];
        $this->buckets[$hash][] = $idx;
    }

    /**
     * Ekleme sirasiyla [key, value] ciftlerini dondurur.
     *
     * @return list<array{0: mixed, 1: mixed}>
     */
    public function ordered(): array
    {
        $out = [];
        foreach ($this->entries as $entry) {
            $out[] = [$entry['key'], $entry['value']];
        }
        return $out;
    }

    /**
     * Cakismada hangi degerin kalacagina karar verir.
     *
     * @throws InvalidOperationException
     */
    private function resolve(mixed $existing, mixed $incoming): mixed
    {
        return match ($this->onConflict) {
            KeyConflict::FirstWins => $existing,
            KeyConflict::LastWins => $incoming,
            KeyConflict::Throw => throw new InvalidOperationException(
                'Key conflict during merge: duplicate key encountered.'
            ),
        };
    }
}
