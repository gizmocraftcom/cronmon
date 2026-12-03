@extends('layouts.app')

@section('content')
    <div class="flex justify-between mb-2">
      <ul class="list-none p-0 flex">
        <li class="mr-1 border-b-2 border-orange-300" id="yourjobstab">
            <a id="yourjobs"><h3 class="title text-xl">
                Your jobs
            </h3></a>
        </li>
        <li class="border-b-2 border-transparent" id="teamjobstab">
            <a id="teamjobs"><h3 class="title text-xl">Team jobs</h3></a>
        </li>
       </ul>
       <ul class="list-none p-0">
        <li>
            <a class="button" href="{{ route('job.create') }}">
                Add new job
            </a>
        <li>
      </ul>
    </div>
    <div id="yourjobstable">
        @include('job.partials.index', ['source' => 'mine'])
    </div>
    @if (Auth::user()->getTeamJobs()->count() > 0)
        <div id="teamjobstable" style="display:none">
            @include('job.partials.index', ['source' => 'team-jobs'])
        </div>
    @endif
@endsection
