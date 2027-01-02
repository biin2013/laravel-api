<?php

namespace Biin2013\LaravelApi\Console;

use Biin2013\LaravelApi\Error\ErrorCodeRegistry;
use Illuminate\Console\Command;

class ErrorCodeListCommand extends Command
{
    protected $signature = 'api:error-code-list {--format=table : Output format: table, json, md}';

    protected $description = 'Export all registered error codes and their messages';

    public function handle(ErrorCodeRegistry $registry): int
    {
        $rows = $registry->detailed();
        $format = $this->option('format');

        if ($format === 'json') {
            $this->line(json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        }

        if ($format === 'md') {
            $this->line('| Code | Message | Owner |');
            $this->line('| --- | --- | --- |');
            foreach ($rows as $row) {
                $this->line(sprintf('| %d | %s | %s |', $row['code'], $row['message'], $row['owner']));
            }
            return self::SUCCESS;
        }

        $this->table(['Code', 'Message', 'Owner'], array_map(
            fn ($row) => [$row['code'], $row['message'], $row['owner']],
            $rows
        ));

        return self::SUCCESS;
    }
}
