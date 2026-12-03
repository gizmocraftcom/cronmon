<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Cron\CronExpression;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class CronmonDiscover extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cronmon:discover {api_url} {api_key}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update cronmon entries based on the Laravel schedular';

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        app()->make(\Illuminate\Contracts\Console\Kernel::class);
        $schedule = app()->make(\Illuminate\Console\Scheduling\Schedule::class);

        $responses = collect($schedule->events())->map(function ($event) {
            $cron = new CronExpression($event->expression);
            $date = Carbon::now();
            if ($event->timezone) {
                $date->setTimezone($event->timezone);
            }

            return (object) [
                'expression' => $event->expression,
                'name' => config('app.name').' '.Str::after($event->command, '\'artisan\' '),
            ];
        })->map(function ($event) {
            $response = Http::post($this->argument('api_url'), [
                'schedule' => $event->expression,
                'name' => $event->name,
                'api_key' => $this->argument('api_key'),
            ]);

            if ($response->failed()) {
                return '"'.$event->name.'" Failed : '.$response->reason();
            }

            return '"'.$event->name.'" Success';
        });

        $responses->each(function ($response) {
            $this->line($response);
        });
    }
}
