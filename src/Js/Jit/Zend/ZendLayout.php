<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Zend;

final class ZendLayout
{
    public const REFCOUNT = 0;
    public const GC_INFO = 4;
    public const IMMUTABLE = 1 << 6;

    public const ZVAL_SIZE = 16;
    public const ZVAL_TYPE = 8;
    public const REFCOUNTED_TYPES = 0xFF00;
    public const TYPE_UNDEFINED = 0;
    public const TYPE_NULL = 1;
    public const TYPE_FALSE = 2;
    public const TYPE_TRUE = 3;
    public const TYPE_LONG = 4;
    public const TYPE_DOUBLE = 5;
    public const TYPE_STRING = 6;
    public const TYPE_ARRAY = 7;
    public const TYPE_OBJECT = 8;
    public const TYPE_REFERENCE = 10;
    public const TYPE_INDIRECT = 12;
    public const COUNTED_STRING = 0x106;
    public const COUNTED_ARRAY = 0x307;
    public const STRING_GC_INFO = 0x16;
    public const COUNTED_OBJECT = 0x308;
    public const REFERENCE_VALUE = 8;

    public const STRING_HASH = 8;
    public const STRING_LENGTH = 16;
    public const STRING_BYTES = 24;

    public const OBJECT_CLASS = 16;
    public const OBJECT_SLOTS = 40;

    public const ARRAY_FLAGS = 8;
    public const ARRAY_IS_PACKED = 1 << 2;
    public const ARRAY_MASK = 12;
    public const ARRAY_DATA = 16;
    public const ARRAY_USED = 24;
    public const ARRAY_COUNT = 28;
    public const ARRAY_NEXT_INDEX = 40;

    public const BUCKET_NEXT = 12;
    public const BUCKET_HASH = 16;
    public const BUCKET_KEY = 24;
    public const BUCKET_SIZE_LOG2 = 5;
}
