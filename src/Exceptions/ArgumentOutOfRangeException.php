<?php

namespace Gek\Collections\Exceptions;

use Throwable;

/**
 * Bir argümanın beklenen aralığın/sınırın dışında olduğu durumda fırlatılır.
 *
 * NOT: Paket framework'ten (geklightframework) ayrıştırılırken bu sınıfın dosyası
 * eksik kopyalanmişti; ancak src altında birçok yerde (HashSet, FixedArrayList,
 * Enumerable, ChunkIterator vb.) referans ediliyordu. Bu yüzden tetiklendiğinde
 * "Class not found" hatası verirdi. InvalidArgumentException üzerine inşa edildi.
 */
class ArgumentOutOfRangeException extends InvalidArgumentException implements GekCollectionsExceptionInterface
{
}
