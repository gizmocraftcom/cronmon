<div class="flex border-b-2 border-orange-500 p-4">
    <span class="flex-1 font-semibold">Name</span>
    <span class="flex-1 grow font-semibold">Members</span>
</div>
@foreach ($teams as $team)
    <div class="flex p-4 mb-4">
        <span class="flex-1">
            <a class="text-orange-500" href="{{{ route('team.show', $team->id) }}}">
                {{ $team->name }}
            </a>
        </span>
        <span class="flex-1 grow">
            @foreach ($team->members as $member)
                {{ $member->username }}@if (!$loop->last), @endif
            @endforeach
        </span>
    </div>
@endforeach