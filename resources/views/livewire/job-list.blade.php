<div>
<div class="mb-2 text-right">
    <input placeholder="Filter..." wire:model.live.debounce.300ms="filter" class="w-full md:w-1/4 shadow appearance-none border focus:border-gray-500 rounded py-2 px-3 text-gray-600 leading-tight" type="text" name="filter" aria-label="Filter jobs by name" autofocus>
</div>
<div class="table-wrap">
<table class="data-table">
    <thead>
        <tr>
            <th scope="col">Status</th>
            <th scope="col">Name</th>
            <th scope="col" class="text-orange-800">Schedule</th>
            <th scope="col" class="text-orange-800">Last Run</th>
            @if ($admin)
                <th scope="col" class="text-orange-800">Owner</th>
                <th scope="col" class="text-orange-800">Team</th>
            @else
                <th scope="col" class="text-orange-800">URI</th>
            @endif
        </tr>
    </thead>
    <tbody>
    @forelse ($this->jobs as $job)
        @php($row = $job->toArray())
        <tr wire:key="job-{{ $job->id }}">
            <td>
                <x-job-status :awol="$row['is_awol']" :silenced="$row['is_silenced']" />
            </td>
            <td>
                <a href="{{ $row['show_url'] }}" class="text-orange-500 hover:text-orange-600">
                    {{ $row['name'] }}
                </a>
            </td>
            <td class="text-orange-800">{{ $row['schedule'] }}</td>
            <td class="text-orange-800" title="{{ $row['last_run'] }}">{{ $row['last_run_diff'] }}</td>
            @if ($admin)
                <td class="text-orange-800">
                    <a class="text-orange-500" href="{{ $row['user_url'] }}">
                        {{ $row['username'] }}
                    </a>
                </td>
                <td class="text-orange-800">{{ $row['teamname'] }}</td>
            @else
                <td class="text-orange-800">{{ $row['uri'] }}</td>
            @endif
        </tr>
    @empty
        <tr>
            <td colspan="{{ $admin ? 6 : 5 }}" class="text-gray-500 italic">
                {{ $filter === '' ? 'No jobs yet.' : 'No jobs match "'.$filter.'".' }}
            </td>
        </tr>
    @endforelse
    </tbody>
</table>
</div>
</div>
