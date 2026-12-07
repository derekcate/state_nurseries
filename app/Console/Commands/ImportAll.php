<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Runs every import in the order the data depends on. deploy.sh uses this. */
class ImportAll extends Command
{
    protected $signature = 'import:all';

    protected $description = 'Load all CSV data: directory, then species, then offerings';

    public function handle(): int
    {
        foreach (['import:directory', 'import:species', 'import:offerings'] as $command) {
            if ($this->call($command) !== self::SUCCESS) {
                $this->error("$command failed; the imports after it were not run.");

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
