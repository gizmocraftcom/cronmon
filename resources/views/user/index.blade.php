@extends('layouts.app')

@section('content')
<div class="bg-white shadow p-8 mb-4">
<div class="text-orange-600 font-light mb-8 bg-orange-50 -mx-8 -mt-8">
    <h4 class="title text-orange-600 font-light text-2xl p-4 flex justify-between">
            <span class="flex-1">Current Users</span>
            <span class="flex-1 text-right">
                <a class="button text-base" href="{{{ route('user.create') }}}">Add user</a>
            </span>
    </h4>
</div>
<div class="table-wrap">
<table class="data-table">
	<thead>
		<tr>
			<th scope="col">Username</th>
			<th scope="col">Email</th>
			<th scope="col">No. Jobs</th>
			<th scope="col">Is Admin?</th>
		</tr>
	</thead>
	<tbody>
	@foreach ($users as $user)
		<tr>
			<td>
				<a class="text-orange-500" href="{{{ route('user.show', $user->id) }}}">
					{{ $user->username }}
				</a>
				@if ($user->is_silenced)
					<span class="inline-block w-4 h-4" title="Alarms silenced">
						<i class="fa-regular fa-bell"></i>
					</span>
				@endif
			</td>
			<td>{{ $user->email }}</td>
			<td>{{ $user->jobs()->count() }}</td>
			<td>{{ $user->is_admin ? 'Yes' : 'No' }}</td>
		</tr>
	@endforeach
	</tbody>
</table>
</div>
</div>

@endsection