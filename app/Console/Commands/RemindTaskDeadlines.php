<?php

namespace App\Console\Commands;

use App\Actions\TaskFlow\TaskAlerts;
use Illuminate\Console\Command;

class RemindTaskDeadlines extends Command
{
    protected $signature = 'taskflow:remind-deadlines';

    protected $description = 'Create in-app reminders for open tasks due today or tomorrow (UTC)';

    public function handle(TaskAlerts $alerts): int
    {
        $this->info($alerts->remind().' new deadline reminders.');

        return self::SUCCESS;
    }
}
