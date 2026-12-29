<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use WeakReference;

final class HistoryEntry
{
    /** @var ?WeakReference<Page> */
    private readonly ?WeakReference $page;

    public function __construct(public readonly string $url, ?Page $page, public readonly mixed $state)
    {
        $this->page = $page === null ? null : WeakReference::create($page);
    }

    public function belongsTo(?Page $page): bool
    {
        return $page !== null && $this->page?->get() === $page;
    }
}
