<?php

namespace App\Http\Livewire;

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class JobList extends Component
{
    /** One of: all, mine, team-jobs, user, team. */
    #[Locked]
    public string $source = 'mine';

    /** User id or team id, for the `user` and `team` sources. */
    #[Locked]
    public ?int $subjectId = null;

    public string $filter = '';

    public function mount(string $source, ?int $subjectId = null): void
    {
        $this->source = $source;
        $this->subjectId = $subjectId;

        // Authorize (or abort) up front.
        $this->baseJobs();
    }

    /**
     * Jobs the authenticated user may see for this source, before filtering.
     * Authorization is re-checked on every call, i.e. on every request.
     *
     * @return Collection<int, \App\Models\Cronjob>
     */
    protected function baseJobs(): Collection
    {
        $authUser = auth()->user();
        abort_unless($authUser instanceof User, 403);

        switch ($this->source) {
            case 'all':
                abort_unless($authUser->is_admin, 403);
                $jobs = \App\Models\Cronjob::orderBy('name')->get();
                break;
            case 'mine':
                $jobs = $authUser->getAvailableJobs();
                break;
            case 'team-jobs':
                $jobs = $authUser->getTeamJobs();
                break;
            case 'user':
                // The user pages are admin-only, apart from the profile page which shows the user's own jobs.
                $user = User::findOrFail($this->subjectId);
                abort_unless($authUser->is_admin || $authUser->id === $user->id, 403);
                $jobs = $user->getAvailableJobs();
                break;
            case 'team':
                $team = Team::findOrFail($this->subjectId);
                abort_unless($authUser->can('edit-team', $team), 403);
                $jobs = $team->jobs;
                break;
            default:
                throw new \InvalidArgumentException("Unknown job list source [{$this->source}]");
        }

        return $jobs->load(['user', 'team']);
    }

    /**
     * @return Collection<int, \App\Models\Cronjob>
     */
    #[Computed]
    public function jobs(): Collection
    {
        $needle = trim($this->filter);
        $jobs = $this->baseJobs();

        if ($needle === '') {
            return $jobs->values();
        }

        // Case-insensitive substring match on the job name, like the template filter (SQL LIKE).
        return $jobs
            ->filter(fn ($job) => Str::contains($job->name, $needle, ignoreCase: true))
            ->values();
    }

    public function render()
    {
        return view('livewire.job-list', ['admin' => $this->source === 'all']);
    }
}
