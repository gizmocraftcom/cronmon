<div>
<div class="mb-2 text-right">
    <input placeholder="Filter..." wire:model.live.debounce.300ms="filter" class="w-full md:w-1/4 shadow appearance-none border focus:border-gray-500 rounded py-2 px-3 text-gray-600 leading-tight" type="text" name="filter" aria-label="Filter jobs by name" autofocus>
</div>
<div class="table-wrap">
<table class="data-table">
    <thead>
        <tr>
            <th scope="col" class="w-8"><span class="sr-only">Status</span></th>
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
            <td class="text-orange-800">
                @if ($row['is_awol'] && $row['is_silenced'])
                    <span title="Awol - silenced">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24"><path class="heroicon-ui" d="M13 16v5a1 1 0 0 1-1 1H9l-3-6a2 2 0 0 1-2-2 2 2 0 0 1-2-2v-2c0-1.1.9-2 2-2 0-1.1.9-2 2-2h7.59l4-4H20a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-2.41l-4-4H13zm0-2h1.41l4 4H20V4h-1.59l-4 4H13v6zm-2 0V8H6v2H4v2h2v2h5zm0 2H8.24l2 4H11v-4z"/></svg>
                    </span>
                @endif
                @if ($row['is_awol'] && ! $row['is_silenced'])
                    <span title="Awol - alerting">
                        <svg class="animated infinite flip" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24"><path class="heroicon-ui" d="M13 16v5a1 1 0 0 1-1 1H9l-3-6a2 2 0 0 1-2-2 2 2 0 0 1-2-2v-2c0-1.1.9-2 2-2 0-1.1.9-2 2-2h7.59l4-4H20a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-2.41l-4-4H13zm0-2h1.41l4 4H20V4h-1.59l-4 4H13v6zm-2 0V8H6v2H4v2h2v2h5zm0 2H8.24l2 4H11v-4z"/></svg>
                    </span>
                @endif
                @if (! $row['is_awol'])
                    <span title="OK">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24"><path class="heroicon-ui" d="M12.76 3.76a6 6 0 0 1 8.48 8.48l-8.53 8.54a1 1 0 0 1-1.42 0l-8.53-8.54a6 6 0 0 1 8.48-8.48l.76.75.76-.75zm7.07 7.07a4 4 0 1 0-5.66-5.66l-1.46 1.47a1 1 0 0 1-1.42 0L9.83 5.17a4 4 0 1 0-5.66 5.66L12 18.66l7.83-7.83z"/></svg>
                    </span>
                @endif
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
