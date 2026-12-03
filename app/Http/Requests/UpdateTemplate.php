<?php

namespace App\Http\Requests;

use App\Models\Template;
use App\Rules\AssignableTeam;
use App\Rules\ValidCronExpression;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTemplate extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        // Checked before validation, so other users get a 403 rather than validation errors.
        $template = $this->route('template');

        return $template instanceof Template && $this->user()->can('update', $template);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $request = $this;
        $template = $this->route('template');
        $currentTeamId = $template instanceof Template ? $template->team_id : Template::find($template)?->team_id;

        return [
            'name' => [
                'required',
                'max:255',
                Rule::unique('templates')->ignore($this->id)->where(function ($query) use ($request) {
                    $query->where('user_id', $request->user()->id);
                }),
            ],
            'period' => 'required|min:1',
            'period_units' => 'required|in:minute,day,hour,week',
            'grace' => 'required|min:1',
            'grace_units' => 'required|in:minute,day,hour,week',
            'cron_schedule' => ['nullable', new ValidCronExpression],
            'team_id' => ['nullable', new AssignableTeam($this->user(), $currentTeamId)],
            'email' => 'nullable|email',
        ];
    }
}
