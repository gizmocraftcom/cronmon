<nav class="flex items-center justify-between flex-wrap border-b-2 border-orange-500 bg-gray-50 p-6 shadow">
  <div class="md:flex md:grow md:items-center">
    <div class="">
      <a class="font-semibold pr-4 text-orange-600 hover:text-orange-600 text-xl tracking-tight" href="{{ URL::to('/') }}">
        {{ config('app.name') }}
      </a>
    </div>
    <div>
      @if (Auth::user())
          <a class="text-orange-500 hover:text-orange-600 text-center pr-2" href="{{{ route('profile.show') }}}">
            My account
            @if (Auth::user()->is_silenced)
              <span class="inline-block w-4 h-4" title="Account is silenced">
                <i class="fa-regular fa-bell" aria-hidden="true"></i>
              </span>
            @endif
          </a>
          <a class="text-orange-500 hover:text-orange-600 text-center pr-2" href="{{{ route('template.index') }}}">
            Templates
          </a>
          @if (Auth::user()->is_admin)
            <a class="text-orange-500 hover:text-orange-600 pr-2" href="{{ route('user.index') }}">
              Users
            </a>
            <a class="text-orange-500 hover:text-orange-600 pr-2" href="{{ route('job.index') }}">
              Jobs
            </a>
            <a class="text-orange-500 hover:text-orange-600 pr-2" href="{{ route('team.index') }}">
              Teams
            </a>
          @endif
      @endif
    </div>
  </div>

  @if (Auth::user())
    <div class="shrink text-right">
      <form class="" method="POST" action="{{ route('logout') }}">
        @csrf
        <button class="text-orange-500 hover:text-orange-600">Log out</button>
      </form>
    </div>
  @endif
</nav>
