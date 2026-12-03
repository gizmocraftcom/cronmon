<div>
    <div class="flex justify-between mb-8">
        <ul class="flex items-start" style="list-style-type: none; padding-left: 0">
            <li class="mr-8 @if (! $teams) border-b-2 border-orange-500 @endif">
                <a class="text-orange-500 hover:text-orange-600 text-xl" wire:click.prevent="$set('teams', false)">
                    Your templates
                </a>
            </li>
            <li class="mr-8 @if ($teams) border-b-2 border-orange-500 @endif">
                <a class="text-orange-500 hover:text-orange-600 text-xl" wire:click.prevent="$set('teams', true)">
                    Team templates
                </a>
            </li>
        </ul>
        <ul style="list-style-type: none;">
            <li>
                <a class="button" href="{{ route('template.create') }}">
                    Add new template
                </a>
            <li>
        </ul>
    </div>

    <div class="mb-2 text-right">
        <input placeholder="Filter..." wire:model.live="filter" class="w-full md:w-1/4 shadow appearance-none border focus:border-gray-500 rounded py-2 px-3 text-gray-600 leading-tight" type="text" autofocus>
    </div>

    <div class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th scope="col">Name</th>
                <th scope="col" class="text-orange-800">Schedule</th>
                @if (auth()->user()->is_admin)
                    <th scope="col" class="text-orange-800">Owner</th>
                    <th scope="col" class="text-orange-800">Team</th>
                @endif
                <th scope="col" class="text-orange-800">POST URI</th>
            </tr>
        </thead>
        <tbody>
        @foreach ($filteredTemplates as $template)
            <tr wire:key="{{ $template->id }}">
                <td>
                    <a href="{{ route('template.show', $template->id) }}" class="text-orange-500 hover:text-orange-600">
                        {{ $template->name }}
                    </a>
                </td>
                <td class="text-orange-800">{{ $template->getSchedule() }}</td>
                @if (auth()->user()->is_admin)
                    <td class="text-orange-800">
                        <a class="text-orange-500" href="{{ $template->user_url }}">
                            {{ optional($template->user)->username }}
                        </a>
                    </td>
                    <td class="text-orange-800">{{ optional($template->team)->name }}</td>
                @endif
                <td class="text-orange-800">{{ route('api.template.create_job', $template->slug) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</div>