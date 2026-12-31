<?php

namespace Biin2013\LaravelApi\Concretes;

use Biin2013\LaravelApi\Contracts\ApiLogReaderInterface;
use Biin2013\LaravelApi\Log\Queries\ApiLogQuery;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Throwable;

/**
 * Reads API log records from the Laravel log channel used by FileApiLogger.
 *
 * FileApiLogger writes each record as a one-line summary followed by the
 * normalized record as JSON context. This reader locates the configured
 * channel's log file(s), parses those API lines back into records, then
 * applies the same filters/pagination as DatabaseApiLogReader so the read
 * endpoint works regardless of the write driver.
 */
class FileApiLogReader implements ApiLogReaderInterface
{
    public function __construct(
        protected ?string $channel = null,
    ) {
    }

    /**
     * @return LengthAwarePaginator<int, \stdClass>
     */
    public function query(ApiLogQuery $query): LengthAwarePaginator
    {
        $records = array_values(array_filter(
            $this->records(),
            fn (array $record): bool => $this->matches($record, $query),
        ));

        $total = count($records);
        $items = array_slice(
            $records,
            ($query->page - 1) * $query->perPage,
            $query->perPage,
        );

        return new Paginator(
            array_map(fn (array $record): \stdClass => (object) $record, $items),
            $total,
            $query->perPage,
            $query->page,
            [
                'path' => Paginator::resolveCurrentPath(),
                'pageName' => 'page',
            ],
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByTrace(string $traceId): ?array
    {
        foreach ($this->records() as $record) {
            if (($record['trace_id'] ?? null) === $traceId) {
                return $record;
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function records(): array
    {
        $records = [];
        $id = 0;

        foreach ($this->files() as $file) {
            foreach ($this->parseFile($file) as $record) {
                $record['id'] = ++$id;
                $records[] = $record;
            }
        }

        usort($records, static function (array $a, array $b): int {
            return [$b['created_at'], $b['id']] <=> [$a['created_at'], $a['id']];
        });

        return $records;
    }

    /**
     * Resolve readable log files for the configured channel.
     *
     * @return list<string>
     */
    protected function files(): array
    {
        $channel = $this->channel ?? (string) config('api.log.channel', 'daily');
        $config = config("logging.channels.{$channel}");

        if (! is_array($config) || empty($config['path'])) {
            return [];
        }

        $path = (string) $config['path'];
        $files = [];

        if (($config['driver'] ?? null) === 'daily') {
            $dir = dirname($path);
            $base = pathinfo($path, PATHINFO_FILENAME);
            $ext = pathinfo($path, PATHINFO_EXTENSION);
            $pattern = $dir . '/' . $base . '-*' . ($ext !== '' ? '.' . $ext : '');

            $files = glob($pattern) ?: [];

            if (is_file($path)) {
                $files[] = $path;
            }
        } elseif (is_file($path)) {
            $files[] = $path;
        }

        $files = array_values(array_unique(array_filter(
            $files,
            static fn (string $file): bool => is_file($file) && is_readable($file),
        )));

        sort($files);

        return $files;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function parseFile(string $file): array
    {
        $records = [];
        $handle = @fopen($file, 'rb');

        if ($handle === false) {
            return [];
        }

        try {
            while (($line = fgets($handle)) !== false) {
                $record = $this->parseLine(rtrim($line, "\r\n"));

                if ($record !== null) {
                    $records[] = $record;
                }
            }
        } finally {
            fclose($handle);
        }

        return $records;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function parseLine(string $line): ?array
    {
        if (! preg_match(
            '/^\[(?<logged_at>[^]]+)]\s+\S+\.(?<level>[A-Z]+):\s+api\s+(?<method>\S+)\s+(?<path>\S+)\s+code=(?<code>\S*)\s+http=(?<http>\S+)\s+(?<duration>\S+)ms\s+trace=(?<trace>\S+)\s+(?<context>\{.*)$/i',
            $line,
            $matches,
        )) {
            return null;
        }

        $context = $this->decodeContext($matches['context']);

        if ($context === null) {
            return null;
        }

        $createdAt = $this->normalizeDate($context['created_at'] ?? $matches['logged_at']);

        $record = array_merge([
            'id' => null,
            'trace_id' => $matches['trace'],
            'api' => '',
            'method' => $matches['method'],
            'path' => $matches['path'],
            'ip' => null,
            'user_id' => null,
            'request_body' => null,
            'response_code' => $matches['code'] === '' || $matches['code'] === '-' ? null : (int) $matches['code'],
            'http_status' => (int) $matches['http'],
            'duration_ms' => (int) $matches['duration'],
            'exception' => null,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ], $context);

        $record['created_at'] = $this->normalizeDate($record['created_at']);
        $record['updated_at'] = $this->normalizeDate($record['updated_at'] ?? $record['created_at']);

        return $record;
    }

    /**
     * Extract and decode the first JSON object from the formatter payload,
     * ignoring any trailing Monolog "extra" data.
     *
     * @return array<string, mixed>|null
     */
    protected function decodeContext(string $payload): ?array
    {
        $start = strpos($payload, '{');

        if ($start === false) {
            return null;
        }

        $length = strlen($payload);
        $depth = 0;
        $inString = false;
        $escaped = false;

        for ($i = $start; $i < $length; $i++) {
            $char = $payload[$i];

            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === '"') {
                    $inString = false;
                }
                continue;
            }

            if ($char === '"') {
                $inString = true;
            } elseif ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;

                if ($depth === 0) {
                    $decoded = json_decode(substr($payload, $start, $i - $start + 1), true);

                    return is_array($decoded) ? $decoded : null;
                }
            }
        }

        return null;
    }

    protected function normalizeDate(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        $value = (string) $value;

        try {
            return Carbon::parse($value)->format('Y-m-d H:i:s');
        } catch (Throwable) {
            return $value;
        }
    }

    /**
     * @param array<string, mixed> $record
     */
    protected function matches(array $record, ApiLogQuery $query): bool
    {
        if ($query->api !== null && $query->api !== '') {
            if (stripos((string) ($record['api'] ?? ''), $query->api) === false) {
                return false;
            }
        }

        if ($query->traceId !== null && $query->traceId !== '') {
            if ((string) ($record['trace_id'] ?? '') !== $query->traceId) {
                return false;
            }
        }

        if ($query->code !== null) {
            if (($record['response_code'] ?? null) === null || (int) $record['response_code'] !== $query->code) {
                return false;
            }
        }

        $date = substr((string) ($record['created_at'] ?? ''), 0, 10);

        if ($query->dateFrom !== null && $query->dateFrom !== '') {
            if ($date < substr($query->dateFrom, 0, 10)) {
                return false;
            }
        }

        if ($query->dateTo !== null && $query->dateTo !== '') {
            if ($date > substr($query->dateTo, 0, 10)) {
                return false;
            }
        }

        return true;
    }
}
