<?php

namespace AlignEx\Laravel\Console;

use AlignEx\Laravel\Services\ResultEventInbox;
use Illuminate\Console\Command;

class RetryPendingResultsCommand extends Command
{
    protected $signature = 'alignex:results:retry-pending {--limit=100} {--force : Ignore the current retry backoff}';

    protected $description = 'Queue durable AlignEx result inbox events that have not finished processing.';

    public function handle(ResultEventInbox $inbox): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 10000) {
            $this->error('The limit must be an integer from 1 to 10000.');

            return self::INVALID;
        }

        $queued = $inbox->queuePending($limit, (bool) $this->option('force'));
        $this->info("Queued {$queued} pending AlignEx result event(s).");

        return self::SUCCESS;
    }
}
