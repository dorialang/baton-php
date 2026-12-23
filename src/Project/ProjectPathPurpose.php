<?php

declare(strict_types=1);

namespace Doria\Baton\Project;

/** What a manifest path is for: the kind of file it must name and how a problem with it reads. */
enum ProjectPathPurpose
{
    case AutoloadDirectory;
    case EntrySource;
    case NativeSearchPath;
    case NativeRuntimeFile;

    public function isDirectory(): bool
    {
        return match ($this) {
            self::AutoloadDirectory, self::NativeSearchPath => true,
            self::EntrySource, self::NativeRuntimeFile => false,
        };
    }

    public function missing(): string
    {
        return match ($this) {
            self::AutoloadDirectory => 'Autoload Directory Is Missing',
            self::EntrySource => 'Entry Source Is Missing',
            self::NativeSearchPath => 'Native Library Search Path Is Missing',
            self::NativeRuntimeFile => 'Native Runtime File Is Missing',
        };
    }

    /** The path as written leaves the package. */
    public function pathEscapes(): string
    {
        return match ($this) {
            self::AutoloadDirectory => 'Autoload Path Escapes Project',
            self::EntrySource => 'Entry Source Escapes Project',
            self::NativeSearchPath => 'Native Library Path Escapes Project',
            self::NativeRuntimeFile => 'Native Runtime File Escapes Project',
        };
    }

    /** The path stays in the package as written, and a symlink leads outside it. */
    public function symlinkEscapes(): string
    {
        return match ($this) {
            self::AutoloadDirectory => 'Autoload Symlink Escapes Project',
            self::EntrySource, self::NativeSearchPath, self::NativeRuntimeFile => $this->pathEscapes(),
        };
    }

    public function symlinkCycle(): string
    {
        return match ($this) {
            self::AutoloadDirectory, self::EntrySource => 'Autoload Symlink Cycle Was Found',
            self::NativeSearchPath, self::NativeRuntimeFile => 'Native Library Symlink Cycle Was Found',
        };
    }

    public function unreadable(): string
    {
        return match ($this) {
            self::AutoloadDirectory => 'Autoload Directory Is Unreadable',
            self::EntrySource => 'Entry Source Is Unreadable',
            self::NativeSearchPath => 'Native Library Search Path Is Unreadable',
            self::NativeRuntimeFile => 'Native Runtime File Is Unreadable',
        };
    }

    /** A directory on the way to the path cannot be listed. */
    public function unreadableParent(): string
    {
        return match ($this) {
            self::AutoloadDirectory, self::EntrySource => 'Autoload Directory Is Unreadable',
            self::NativeSearchPath, self::NativeRuntimeFile => $this->unreadable(),
        };
    }

    public function wrongCase(): string
    {
        return match ($this) {
            self::AutoloadDirectory, self::EntrySource => 'Source Path Case Does Not Match',
            self::NativeSearchPath, self::NativeRuntimeFile => 'Native Library Path Case Does Not Match',
        };
    }

    public function wrongKind(): string
    {
        return match ($this) {
            self::AutoloadDirectory => 'The configured autoload path is not a directory.',
            self::EntrySource => 'The configured entry path is not a regular file.',
            self::NativeSearchPath => 'The configured search path is not a directory.',
            self::NativeRuntimeFile => 'The configured runtime file is not a regular file.',
        };
    }
}
