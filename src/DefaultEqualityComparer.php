<?php

namespace Gek\Collections;

use Gek\Collections\Contracts\EquatableInterface;
use Gek\Collections\Utils\HashCodeHelper;

class DefaultEqualityComparer extends EqualityComparer
{
    #region fields

    protected int $hashMask;

    protected string $hashAlgo;

    #endregion fields

    #region ctor

    public function __construct()
    {
        if (PHP_INT_SIZE === 8){
            $this->hashMask = 0x7FFFFFFFFFFFFFFF;
            $this->hashAlgo = "crc64";
        }else{
            $this->hashMask = 0x7FFFFFFF;
            $this->hashAlgo = "crc32";
        }
    }

    #endregion ctor

    #region EqualityComparerInterface

    /**
     * @param mixed $x
     * @param mixed $y
     * @return bool
     */
    #[\Override]
    public function equalsObjects(mixed $x, mixed $y): bool
    {
        // F.18 (Q-4 = B1, 2026-10-14): x EquatableInterface ise kullanicinin
        // equals()'une delege et. TEK YONLU kontrol (B2 simetrik degil;
        // benchmark B2'nin ek ~%12-13 maliyetini gereksiz kildi — pratikte
        // iki Equatable karsilastirilir). Equatable OLMAYANlarda kimlik (===)
        // AYNEN korunur. getHashCodeObject ile BIRLIKTE degismek ZORUNLU
        // (esit nesne ayni bucket'a duserse contains dogru calisir).
        if ($x instanceof EquatableInterface) {
            return $x->equals($y);
        }
        return $x === $y;
    }

    #[\Override]
    public function __invoke(mixed $x, mixed $y):bool{
        return $this->equalsObjects($x,$y);
    }



    /**
     * @param mixed $obj
     * @return int
     */
    #[\Override]
    public function getHashCodeObject(mixed $obj): int
    {
        /*
        if($obj instanceof EquatableInterface){
            return $obj->getHashCode();
        }




        if(!is_object($obj)){
            $s = serialize($obj);
        }else{
            $s = spl_object_hash($obj);
        }

        return unpack('l', hash("crc32", $s, true))[1] & $this->hashMask;
        */
        // F.5c (2026-10-01): 31-bit maske (0x7FFFFFFF) KISIRLIYDI — kisa
        // string/float anahtarlarda tum fark high byte'larda kaldigi icin
        // 10.000 farkli "user%04d" anahtari TEK hash'e (tek zincir) dusuyordu
        // (Dictionary ekleme O(n^2) degradasyonu; 10k anahtar ~34 sn).
        // ctor'daki $this->hashMask kullanilir: 64-bit PHP'de 63-bit
        // (0x7FFFFFFFFFFFFFFF), 32-bit PHP'de eski davranisla birebir ayni
        // (0x7FFFFFFF). Dictionary zaten 63-bit maskeledigi icin
        // (custom comparer'larda) davranis tutarli; equalsObjects === oldugu
        // icin dogruluk etkilenmez.
        //
        // F.11-pre (2026-10-07) — identity hizli yollari:
        //   int    -> kendisi (eski: typeHash XOR value + gettype + tablo)
        //   object -> spl_object_id (eski: class-tip XOR + get_class)
        // Gerekce: sıcak yolda (insert/containsKey/offsetGet) hash uretimi
        // ~%30-50 maliyetti (deneysel: Playground'in hafif comparer'li
        // kopyasi int lookup 36.5 ms vs Dictionary 77.1 ms; object 43.4 vs
        // 108.9 ms — benchmark kaniti: REFACTOR-PLAN F.11-pre).
        // Dogruluk: equalsObjects === oldugu icin hash = bucket INDEKSIDIR;
        // cakisma zincirde === ile cozulur. Hash UZAYI DEGIYOR (bilincli,
        // pre-1.0): README'de "sozlesme degil" olarak belgelenen HashSet
        // iteration key'leri int/object ogelerde degisir — BC borcu yok.
        // F.18 (Q-4 = B1, 2026-10-14): EquatableInterface nesnelerde
        // kullanicinin getHashCode()'una delege et. Equatable OLMAYAN
        // nesnelerde asagidaki hizli yollar AYNEN korunur (benchmark: plain
        // object/int/str'da sifir maliyet; Equatable'da ~%16 bedel karsiligi
        // semantik dogruluk). equalsObjects ile BIRLIKTE degisir.
        if ($obj instanceof EquatableInterface) {
            return $obj->getHashCode();
        }
        if (is_int($obj)) {
            return $obj;
        }
        if (is_object($obj)) {
            return spl_object_id($obj);
        }
        // F.11-pre.4 (2026-10-07): string SICAK YOLU direkt crc-cifti.
        // Eski: getIntHashCode(obj, true) → strGetIntHashCode + gettype()
        // + typeHash tablo bakimi + XOR + maske = ~346 ns/op. Yeni:
        // strGetIntHashCode + maske = ~115 ns/op (deneysel, workspace/
        // pb_hash_micro.php). gettype/typeHash string'ler icin SABIT bir
        // XOR idi — distinctness'i etkilemez, sadece sabit kaydirir;
        // dolayısıyla cikarilabilir. Dogruluk: equalsObjects === oldugu
        // icin hash = bucket INDEKSIDIR (ayni int/object notu).
        if (is_string($obj)) {
            return HashCodeHelper::strGetIntHashCode($obj) & $this->hashMask;
        }
        return HashCodeHelper::getIntHashCode($obj,true) & $this->hashMask;
    }

    /**
     * @param mixed $other
     * @return bool
     */
    #[\Override]
    public function equals(mixed $other): bool
    {
        if(!is_object($other)){
            return false;
        }
        return get_class($other) === self::class;
    }

    #endregion EqualityComparerInterface

}