    <div class="flex mb-8">
        <div class="flex-1">
            <h4 class="title mb-2">Username</h4>
            <p class="text-gray-500 text-lg font-light">
                 {{ $user->username }}
            </p>
        </div>
        <div class="flex-1">
            <h4 class="title mb-2">Email</h4>
            <p class="text-gray-500 text-lg font-light">
                @if (Auth::user()->is_admin)
                    <a class="text-orange-500" href="mailto:{{ $user->email }}">{{ $user->email }}</a>
                @else
                    {{{ $user->email }}}
                @endif
            </p>
        </div>
        <div class="flex-1">
            <h4 class="title mb-2">Admin?</h4>
            <p class="text-gray-500 text-lg font-light">
                {{{ $user->is_admin ? 'Yes' : 'No' }}}
            </p>
        </div>
        <div class="flex-1">
            <h4 class="title mb-2">Silenced Alarms?</h4>
            <p class="text-gray-500 text-lg font-light">
                {{{ $user->is_silenced ? 'Yes' : 'No' }}}
            </p>
        </div>
    </div>

    @if ($user->api_key)
    <div class="flex mb-8">
        <div class="flex-1">
            <h4 class="title mb-2">Api Key</h4>
            <p class="text-gray-500 text-lg font-light">
                 @if (Auth::id() === $user->id)
                    @livewire('api-key-toggle')
                @else
                    <em>hidden</em>
                @endif
            </p>
        </div>
    </div>
    @endif
