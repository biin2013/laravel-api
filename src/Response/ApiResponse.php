<?php

namespace Biin2013\LaravelApi\Response;

/**
 * Immutable value object representing the standard API envelope.
 */
final class ApiResponse
{
    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $code,
        public readonly string $message,
        public readonly array $data = [],
        public readonly int $httpStatus = 200,
        public readonly array $headers = [],
    ) {
    }

    public function isSuccess(): bool
    {
        return $this->code === config('api.envelope.success_code', 0);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $codeField = config('api.envelope.code_field', 'code');
        $messageField = config('api.envelope.message_field', 'message');
        $dataField = config('api.envelope.data_field', 'data');

        return [
            $codeField => $this->code,
            $messageField => $this->message,
            $dataField => $this->data,
        ];
    }
}
