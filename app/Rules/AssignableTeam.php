<?php

namespace App\Rules;

use App\Models\Team;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A team_id from a job or template form: "None" (-1 or empty), a team the
 * user is a member of, the record's current team (so editing someone else's
 * team job doesn't force a change), or any existing team for admins.
 */
class AssignableTeam implements ValidationRule
{
    public function __construct(
        private ?User $user,
        private ?int $currentTeamId = null,
    ) {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '' || (int) $value === -1) {
            return;
        }

        if (! is_numeric($value)) {
            $fail('The selected team is invalid.');

            return;
        }

        $teamId = (int) $value;
        if ($this->currentTeamId !== null && $teamId === $this->currentTeamId) {
            return;
        }

        $team = Team::find($teamId);
        $allowed = $team !== null && $this->user !== null
            && ($this->user->is_admin || $this->user->onTeam($team->id));

        if (! $allowed) {
            $fail('The selected team is invalid.');
        }
    }
}
