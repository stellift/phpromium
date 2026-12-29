<?php

declare(strict_types=1);

namespace Phpromium\Web;

final class PageTimings
{
    private const REQUEST_MILESTONES = [
        'fetchStart', 'domainLookupStart', 'domainLookupEnd', 'connectStart', 'secureConnectionStart', 'connectEnd', 'requestStart',
    ];

    /** @var array<string,float> */
    private array $milestones;
    /** @var list<array<string,mixed>> */
    public array $resources = [];

    public function __construct(public readonly float $origin, float $responseTime)
    {
        $response = round(($responseTime - $origin) * 1000, 1);
        $this->milestones = array_fill_keys(self::REQUEST_MILESTONES, 0.1) + ['responseStart' => $response, 'responseEnd' => $response, 'domLoading' => $response];
    }

    public function now(): float
    {
        return round((microtime(true) - $this->origin) * 1000, 1);
    }

    public function mark(string $milestone): void
    {
        $this->milestones[$milestone] ??= $this->now();
    }

    public function milestone(string $name): float
    {
        return $this->milestones[$name] ?? 0.0;
    }

    public function addResource(string $url, string $initiator, float $start, int $size, int $status): void
    {
        $end = $this->now();
        $this->resources[] = array_fill_keys(self::REQUEST_MILESTONES, $start) + [
            'name' => $url, 'entryType' => 'resource', 'initiatorType' => $initiator, 'startTime' => $start, 'duration' => $end - $start,
            'responseStart' => $end, 'responseEnd' => $end, 'nextHopProtocol' => 'http/1.1', 'transferSize' => $size, 'encodedBodySize' => $size,
            'decodedBodySize' => $size, 'responseStatus' => $status,
        ];
    }
}
