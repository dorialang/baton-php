<?php

declare(strict_types=1);

namespace Doria\Baton\Compiler;

/** The kinds of unsafe code that `doriac` reports in metadata schema 4. */
enum UnsafeFormKind: string
{
    case UnsafeContext = 'unsafeContext';
    case UnsafeFunction = 'unsafeFunction';
    case ExternDeclaration = 'externDeclaration';
    case ForeignAggregate = 'foreignAggregate';
    case CCallableFunction = 'cCallableFunction';

    /** Only an unsafe context declares nothing, so only it has no name. */
    public function hasName(): bool
    {
        return $this !== self::UnsafeContext;
    }

    /** The kind in the words of the language guide. */
    public function label(): string
    {
        return match ($this) {
            self::UnsafeContext => 'unsafe context',
            self::UnsafeFunction => 'unsafe function',
            self::ExternDeclaration => 'C declaration',
            self::ForeignAggregate => 'C struct or union',
            self::CCallableFunction => 'function C can call',
        };
    }
}
