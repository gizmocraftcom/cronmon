@extends('layouts.app')

@section('content')
<div class="bg-white shadow p-8 mb-4">
    <div class="text-orange-600 font-light mb-8 bg-orange-50 -mx-8 -mt-8">
        <h4 class="title text-orange-600 font-light text-2xl p-4 flex justify-between">
            <span class="flex-1">All teams</span>
        </h4>
    </div>
    <div class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th scope="col">Name</th>
                <th scope="col">No. Members</th>
                <th scope="col">No. Jobs</th>
            </tr>
        </thead>
        <tbody>
        @foreach ($teams as $team)
            <tr>
                <td>
                    <a class="text-orange-500" href="{{{ route('team.show', $team->id) }}}">
                        {{ $team->name }}
                    </a>
                </td>
                <td>{{ $team->members->count() }}</td>
                <td>{{ $team->jobs->count() }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</div>
@endsection
