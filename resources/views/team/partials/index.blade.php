<div class="table-wrap">
<table class="data-table">
    <thead>
        <tr>
            <th scope="col">Name</th>
            <th scope="col">Members</th>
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
            <td>
                @foreach ($team->members as $member)
                    {{ $member->username }}@if (!$loop->last), @endif
                @endforeach
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>
