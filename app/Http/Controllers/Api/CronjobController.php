<?php

namespace App\Http\Controllers\Api;

use App\Models\Cronjob;
use App\Http\Controllers\Controller;
use App\Rules\ValidCronExpression;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CronjobController extends Controller
{
    public function show($uuid)
    {
        $job = Cronjob::where('uuid', '=', $uuid)->firstOrFail();

        return response()->json([
            'data' => $job->toArray(),
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'api_key' => 'required',
            'schedule' => ['nullable', 'required_without_all:period,period_units', 'string', new ValidCronExpression],
            'name' => 'required|string|max:255',
            'team' => 'nullable|string|exists:teams,name',
            'grace' => 'nullable|numeric',
            'grace_units' => 'nullable|in:minute,hour,day,week',
            'period' => 'nullable|required_without:schedule|numeric',
            'period_units' => 'nullable|required_without:schedule|in:minute,hour,day,week',
        ]);

        $user = User::where('api_key', '=', $request->api_key)->firstOrFail();
        $team = false;
        if ($request->filled('team')) {
            $team = $user->teams()->where('name', '=', $request->team)->firstOrFail();
        }

        $job = $this->findEditableJob($user, $request->name);
        if (! $job) {
            $job = $user->addNewJob([
                'cron_schedule' => $request->schedule,
                'name' => $request->name,
                'team_id' => $team ? $team->id : -1,
                'grace' => $request->grace ?? 1,
                'grace_units' => $request->grace_units ?? 'hour',
                'period' => $request->period ?? 1,
                'period_units' => $request->period_units ?? 'hour',
            ]);
        } else {
            $job = $job->updateFromForm([
                'cron_schedule' => $request->schedule,
                'team_id' => $team ? $team->id : $job->team_id,
                'grace' => $request->grace ?? 1,
                'grace_units' => $request->grace_units ?? 'hour',
                'period' => $request->period ?? 1,
                'period_units' => $request->period_units ?? 'hour',
            ]);
        }

        return response()->json([
            'job' => $job->toArray(),
        ]);
    }

    /**
     * The job with this name that the API key's user may edit, using the web app's
     * edit-job rule (owner, member of the job's team, or admin). Prefers the user's
     * own job, then a job of one of their teams. Returns null if there is none, so
     * a new job is created for the user instead of changing someone else's job.
     */
    private function findEditableJob(User $user, string $name): ?Cronjob
    {
        $teamIds = $user->teams()->pluck('teams.id')->all();

        return Cronjob::where('name', '=', $name)
            ->get()
            ->filter(fn (Cronjob $job) => Gate::forUser($user)->allows('edit-job', $job))
            ->sortBy(fn (Cronjob $job) => match (true) {
                (int) $job->user_id === (int) $user->id => 0,
                $job->team_id !== null && in_array((int) $job->team_id, array_map('intval', $teamIds), true) => 1,
                default => 2,
            })
            ->first();
    }
}
