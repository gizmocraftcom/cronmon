<?php

namespace App\Models;

use App\Models\CronUuid;
use Carbon\Carbon;
use Cron\CronExpression;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @phpstan-consistent-constructor
 */
class Cronjob extends Model
{
    /** @use HasFactory<\Database\Factories\CronjobFactory> */
    use HasFactory;

    protected $fillable = [
        'name', 'period', 'period_units', 'grace', 'grace_units', 'email', 'is_silenced', 'user_id', 'uuid', 'team_id', 'notes', 'is_logging', 'fallback_email', 'cron_schedule', 'last_run',
    ];

    protected $casts = [
        'last_run' => 'datetime',
        'last_alerted' => 'datetime',
    ];

    public $units = [
        'minute' => 'Minutes',
        'hour' => 'Hours',
        'day' => 'Days',
        'week' => 'Weeks',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Ping, $this>
     */
    public function pings(): HasMany
    {
        return $this->hasMany(Ping::class);
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public static function newDefault()
    {
        $job = new static();
        $job->period = 1;
        $job->period_units = 'day';
        $job->grace = 30;
        $job->grace_units = 'minute';

        return $job;
    }

    public static function makeNew($data)
    {
        // No team (missing, empty or the form's "None" option, -1) means a personal job.
        if (! isset($data['team_id']) || $data['team_id'] == -1) {
            $data['team_id'] = null;
        }
        $job = new static($data);
        $job->uuid = CronUuid::generate();
        $job->last_run = Carbon::now();
        $job->last_alerted = Carbon::now();

        return $job;
    }

    public function getRecentPings()
    {
        return $this->pings()->latest('created_at')->latest('id')->take(20)->get();
    }

    public function isAwol()
    {
        if ($this->cron_schedule) {
            return $this->isAwolViaCron();
        }

        return $this->isAwolViaManual();
    }

    protected function isAwolViaCron()
    {
        // Use a single "now" (Carbon's clock, so it can be frozen in tests) for every calculation.
        // The current minute counts as the previous run when it is a scheduled minute, otherwise
        // the period would span two intervals and delay alerts.
        $now = now();
        $cron = new CronExpression($this->cron_schedule);
        $shouldHaveLastRunDate = Carbon::instance($cron->getPreviousRunDate($now, 0, true));
        $shouldNextRunDate = Carbon::instance($cron->getNextRunDate($now));
        $periodInMinutes = $shouldHaveLastRunDate->diffInMinutes($shouldNextRunDate);
        $graceMinutes = $this->getGraceInMinutes();
        if (abs($now->diffInMinutes($this->last_run)) > ($periodInMinutes + $graceMinutes)) {
            return true;
        }

        return false;
    }

    protected function isAwolViaManual()
    {
        $now = Carbon::now();
        $graceTime = $this->getGraceTimeInMinutes();
        if (abs($now->diffInMinutes($this->last_run)) > $graceTime) {
            return true;
        }

        return false;
    }

    public function isAlerting()
    {
        if ($this->is_silenced) {
            return false;
        }

        return $this->isAwol();
    }

    public function getGraceTimeInMinutes()
    {
        return $this->getGraceInMinutes() + $this->getPeriodInMinutes();
    }

    public function getGraceInMinutes()
    {
        return $this->convertUnitsToMinutes($this->grace, $this->grace_units);
    }

    public function getPeriodInMinutes()
    {
        return $this->convertUnitsToMinutes($this->period, $this->period_units);
    }

    private function convertUnitsToMinutes($value, $units)
    {
        if ($units == 'minute') {
            return $value;
        }
        if ($units == 'hour') {
            return $value * 60;
        }
        if ($units == 'day') {
            return $value * 60 * 24;
        }
        if ($units == 'week') {
            return $value * 60 * 24 * 7;
        }
        throw new \Exception('Unknown period units');
    }

    public function getEmail()
    {
        if ($this->email) {
            return $this->email;
        }

        return $this->user->email;
    }

    public function getLastRun()
    {
        return $this->last_run ? $this->last_run->format('d/m/Y H:i') : '';
    }

    public function getLastRunDiff()
    {
        return $this->last_run ? $this->last_run->diffForHumans() : '';
    }

    public function getSchedule()
    {
        if ($this->cron_schedule) {
            return $this->cron_schedule;
        }

        return 'Every '.$this->periodIfNotOne().' '.$this->humanPeriodUnits();
    }

    public function periodIfNotOne()
    {
        return $this->period == 1 ? '' : $this->period;
    }

    public function ping($data = '')
    {
        $this->last_run = Carbon::now();
        $this->save();
        if ($this->is_logging) {
            if (is_array($data)) {
                $data = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
            }
            $this->pings()->save(new Ping(['data' => $data]));
        }
    }

    public static function findByUuid($uuid)
    {
        return static::where('uuid', $uuid)->first();
    }

    public function humanPeriodUnits()
    {
        if ($this->period == 1) {
            return ucfirst($this->period_units);
        }

        return ucfirst(Str::plural($this->period_units));
    }

    public function humanGraceUnits()
    {
        if ($this->grace == 1) {
            return ucfirst($this->grace_units);
        }

        return ucfirst(Str::plural($this->grace_units));
    }

    public function hasAlertedRecently()
    {
        $minutesToWait = config('cronmon.alert_interval', 60);
        if ($this->minutesSinceLastAlert() < $minutesToWait) {
            return true;
        }

        return false;
    }

    public function hasntAlertedRecently()
    {
        return ! $this->hasAlertedRecently();
    }

    public function minutesSinceLastAlert()
    {
        return $this->last_alerted->diffInMinutes(Carbon::now());
    }

    public function updateLastAlerted()
    {
        $this->last_alerted = Carbon::now();
        $this->save();
    }

    public function shouldNotifyFallbackAddress()
    {
        if (! $this->fallback_email) {
            return false;
        }
        $triggerDate = $this->last_run->addHours((int) config('cronmon.fallback_delay', 24));
        if ($triggerDate->gte(now())) {
            return false;
        }

        return true;
    }

    public function uri()
    {
        return route('ping.get', $this->uuid);
    }

    public function getTeamName()
    {
        if ($this->team) {
            return $this->team->name;
        }

        return 'None';
    }

    public function updateFromForm($data)
    {
        // A missing team_id leaves the team unchanged; the form's "None" option (-1) clears it.
        if (array_key_exists('team_id', $data) && $data['team_id'] == -1) {
            $data['team_id'] = null;
        }
        $this->fill($data);
        if (array_key_exists('regenerate_uuid', $data)) {
            $this->uuid = CronUuid::generate();
        }
        $this->save();

        return $this;
    }

    public function truncatePings($numberToKeep = 100)
    {
        $keepPings = $this->pings()->latest('created_at')->latest('id')->take($numberToKeep)->pluck('id')->toArray();
        $this->pings()->whereNotIn('id', $keepPings)->delete();
    }

    public function toArray()
    {
        return [
            'id' => $this->id,
            'is_awol' => $this->isAwol(),
            'show_url' => route('job.show', $this->id),
            'user_url' => route('user.show', $this->user_id),
            'username' => $this->user->username,
            'teamname' => optional($this->team)->name ?? 'None',
            'uri' => $this->uri(),
            'is_silenced' => $this->is_silenced,
            'name' => $this->name,
            'schedule' => $this->getSchedule(),
            'last_run' => $this->getLastRun(),
            'last_run_diff' => $this->getLastRunDiff(),
        ];
    }
}
