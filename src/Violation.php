<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie;

final readonly class Violation
{
    /**
     * Describe one limit that was exceeded.
     */
    public function __construct(
        public string $metric,
        public int $limit,
        public int|float $actual,
        public ?string $detail = null,
        public ?int $baseline = null,
        public ?string $origin = null,
    ) {}

    /**
     * Whether the limit came from a recorded baseline.
     */
    public function fromBaseline(): bool
    {
        return $this->baseline !== null;
    }

    /**
     * How far over the limit the scope went.
     */
    public function overBy(): int|float
    {
        return $this->actual - $this->limit;
    }

    /**
     * The violation as readable text, with its detail and location when known.
     */
    public function describe(): string
    {
        $unit = $this->metric === 'ms' ? 'ms' : '';
        $line = sprintf('%s: %s%s / %d%s (+%s)', $this->metric, $this->actual, $unit, $this->limit, $unit, $this->overBy());

        if ($this->baseline !== null) {
            $tolerance = $this->limit - $this->baseline;
            $line .= $tolerance > 0
                ? sprintf(', baseline %d + %d tolerance', $this->baseline, $tolerance)
                : sprintf(', baseline %d', $this->baseline);
        }

        if ($this->detail !== null) {
            $line .= "\n      {$this->detail}";
        }

        return $this->origin === null ? $line : "{$line}\n      at {$this->origin}";
    }

    /**
     * The violation as an array, as stored with a breach.
     *
     * @return array{metric: string, limit: int, actual: int|float, detail: string|null, baseline: int|null, origin: string|null}
     */
    public function toArray(): array
    {
        return [
            'metric' => $this->metric,
            'limit' => $this->limit,
            'actual' => $this->actual,
            'detail' => $this->detail,
            'baseline' => $this->baseline,
            'origin' => $this->origin,
        ];
    }
}
