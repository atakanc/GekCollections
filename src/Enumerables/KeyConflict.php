<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables;

/**
 * Bir anahtar (key) zaten mevcutken aynı anahtarla yeni bir değer
 * yazılmaya çalışıldığında uygulanacak çakışma politikası.
 *
 * Kullanım alanları: toArray, toDictionary, merge, appendKeyed,
 * prependKeyed, flip ve key üreten diğer terminal/birleştirme metodları.
 *
 * F.27-G1 notu: enum YENİ motorla birlikte gelir; terminal metodlarının
 * (toArray vb.) bu politikayı parametre olarak alması G6'daki sözleşme
 * göçünde yapılır (DECISIONS 2.28 madde 3).
 */
enum KeyConflict
{
    /**
     * Mevcut (ilk gelen) değer korunur, yeni değer yok sayılır.
     * Sessiz politika: veri kaybı yeni değer tarafında olur.
     */
    case FirstWins;

    /**
     * Yeni (son gelen) değer mevcut değerin üzerine yazar.
     * Sessiz politika: veri kaybı eski değer tarafında olur.
     * PHP'nin array_merge / "+" operatörü refleksine en yakın davranış.
     */
    case LastWins;

    /**
     * Çakışma durumunda istisna fırlatılır.
     * En güvenli politika: "key bir kimliktir" modelinde aynı kimlikle
     * iki kayıt tutarsızlıktır; sessiz geçilmek yerine hata verilir.
     * Varsayılan önerilen değer budur.
     */
    case Throw;
}
