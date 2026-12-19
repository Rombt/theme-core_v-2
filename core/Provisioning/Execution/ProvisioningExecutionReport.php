<?php

declare(strict_types=1);

namespace Rombt\\ThemeCore\\Provisioning\\Execution;

final readonly class ProvisioningExecutionReport
{
    /**
     * @param list<array{page_id: string, content_object_id: string, status: string, native_id?: string, message?: string}> $results
     */
    public function __construct(
        private string $status,
        private array $results,
    ) {
    }

    public function status(): string
    {
        return $this->status;
    }

    /** @return list<array{page_id: string, content_object_id: string, status: string, native_id?: string, message?: string}> */
    public function results(): array
    {
        return $this->results;
    }

    public function succeeded(): int
    {
        return count(array_filter($this->results, static fn (array $result): bool => $result['status'] === 'succeeded'));
    }

    public function failed(): int
    {
        return count(array_filter($this->results, static fn (array $result): bool => $result['status'] === 'failed'));
    }
}
