<?php

namespace Gek\Collections\Utils;

enum DictionaryInsertionBehavior :int
{
    /**
     * Varsayılan ekleme davranışı.
     */
    case None = 0;

    /**
     * Aynı anahtara sahip mevcut bir girişle karşılaşıldığında üzerine yazılması gerektiğini belirtir.
     */
    case OverwriteExisting = 1;

    /**
     * Aynı anahtara sahip mevcut bir girişle karşılaşıldığında bir istisna atılması gerektiğini belirtir.
     */
    case ThrowOnExisting = 2;

}