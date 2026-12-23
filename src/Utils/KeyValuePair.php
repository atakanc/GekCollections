<?php

declare(strict_types=1);

namespace Gek\Collections\Utils;

use Gek\Collections\EqualityComparer;
use Gek\Collections\Contracts\EquatableInterface;

/**
 * Anahtar-deger ikilisi (LINQ `includeKey` sonuclari, dictionary ogeleri).
 *
 * DEGER TIPI (DECISIONS madde 2.6): degistirilemez. Kurucu bir kez kurar;
 * "degistir" gibi gorunen her sey YENI bir ornek uretir (`withKey`,
 * `withValue`). Eski `setKey`/`setValue` mutasyon metotlari KALDIRILDI.
 *
 * NEDEN — bu .NET ile celiski degil, .NET'i TAKLIT:
 *   $kvp = new KeyValuePair('a', 'b');
 *   $dict->add($kvp);
 *   $kvp2 = $kvp->withValue('c');   // $kvp2 yeni nesne; $kvp ve $dict degismedi
 * .NET'te `KeyValuePair<TKey,TValue>` bir STRUCT'tir; `Add()` degeri KOPYALAR,
 * yani orijinali degistirmek soz konusu degildir. PHP'de class oldugu icin
 * kullanici sezgisel olarak "referans tipi, paylasimli olmali" diyordu.
 * Sorun davranista degil SINYALDEydi; degistirilemezlik sinyali veriyor.
 *
 * Uc kazanc:
 *  - .NET struct semantigi taklit ediliyor, davranis degismiyor.
 *  - Sozluk icindeki pair'lerin disaridan mutasyonu YAPISAL olarak sifirlandi:
 *    hash'lenmis degerin disaridan degismesi hash tabanli koleksiyonlardaki
 *    klasik bozulma kaynagidir (burada olusamaz).
 *  - `equals`/`getHashCode` basitlesti: degismeyen nesnenin hash'i sabit.
 *
 * Property'ler `private`: korumak `protected` birakilsa alt sinif
 * `$this->value = ...` ile mutate edebilir ve degistirilemezlik sozlesmesi
 * dil seviyesinde gecersiz kalirdi. Mevcut alt sinif YOK (taranmisti).
 *
 * HASH ONENBELLEGi YASAK (madde 2.15'in deger-tipi karsiligi): bir `_hash`
 * alani eklemek PHP `==` karsilastirmasini zehirler — `==` TUM property'leri
 * karsilastirdigi icin, ayni icerikli ama farkli onbellegi olan iki pair
 * esit cikmaz. Ayni nedenle `getHashCode()` her cagrida hesaplar.
 *
 * @template TKey
 * @template TValue
 */
class KeyValuePair implements EquatableInterface
{

    #region field

    /**
     * @var TKey
     */
    private mixed $key;

    /**
     * @var TValue
     */
    private mixed $value;

    #endregion field

    #region ctor

    /**
     * @param TKey   $key
     * @param TValue $value
     */
    public function __construct(mixed $key, mixed $value)
    {
        $this->key = $key;
        $this->value = $value;
    }

    #endregion ctor

    #region properties

    /**
     * @return TKey
     */
    public function getKey(): mixed
    {
        return $this->key;
    }

    /**
     * @return TValue
     */
    public function getValue(): mixed
    {
        return $this->value;
    }

    /**
     * Anahtari degistirilmis YENI bir ikili uretir; bu ornek degismez.
     *
     * `new self` (bilincli): PHPStan `unsafe.newStatic` — `new static` alt
     * sinifin ctor imzasini varsaydigi icin guvensiz sayilir. Donus tipi
     * zaten `self`, yani `static`'in tip kazanci yok; alt sinif de YOK
     * (taranmisti). Alt sinif gerekirse `self` -> `static` gecisiyle birlikte
     * ctor sozlesmesi de gozden gecirilmeli.
     *
     * @template TNewKey
     * @param TNewKey $key
     * @return self<TNewKey, TValue>
     */
    public function withKey(mixed $key): self
    {
        return new self($key, $this->value);
    }

    /**
     * Degeri degistirilmis YENI bir ikili uretir; bu ornek degismez.
     *
     * `new self` gerekcesi `withKey()` dokumaninda.
     *
     * @template TNewValue
     * @param TNewValue $value
     * @return self<TKey, TNewValue>
     */
    public function withValue(mixed $value): self
    {
        return new self($this->key, $value);
    }

    #endregion properties

    #region EquatableInterface

    /**
     * @param mixed $other
     * @return bool
     */
    #[\Override]
    public function equals(mixed $other): bool
    {
        if($other instanceof KeyValuePair){
            $tKey = $this->getKey();
            if($tKey instanceof EquatableInterface){
                $keyEquals = $tKey->equals($other->getKey());
            }else{
                $keyEquals = $tKey == $other->getKey();
            }
            if($keyEquals){
                $tVal = $this->getValue();
                if($tVal instanceof EquatableInterface){
                    return $tVal->equals($other->getValue());
                }else{
                    return $tVal == $other->getValue();
                }
            }
        }
        return false;
    }

    /**
     * Her cagrida yeniden hesaplanir — onbellek YOK (sinif dokumanina bkz.).
     *
     * @return int
     */
    #[\Override]
    public function getHashCode(): int
    {
        $k = EqualityComparer::Default()->getHashCodeObject($this->key);
        $v = EqualityComparer::Default()->getHashCodeObject($this->value);
        return $k ^ $v;

    }

    #endregion EquatableInterface

}
