<div>
    <div class="tabs flex justify-between mb-2">
      <ul class="list-reset flex">
        <li class="mr-1 border-b-2 {{ $activeTab === 'mine' ? 'border-orange-light' : 'border-transparent hover:border-orange' }}">
            <a wire:click.prevent="selectTab('mine')" id="yourjobs" href="#" class="text-xl inline-block py-2 px-4 text-orange-dark hover:text-orange-darker font-normal">
                Your jobs
            </a>
        </li>
        <li id="teamjobstab" class="border-b-2 {{ $activeTab === 'team-jobs' ? 'border-orange-light' : 'border-transparent hover:border-orange' }}">
            <a wire:click.prevent="selectTab('team-jobs')" id="teamjobs" href="#" class="text-xl inline-block py-2 px-4 text-orange-dark hover:text-orange-darker font-normal">
                Team jobs
            </a>
        </li>
       </ul>
    </div>
    @if ($activeTab === 'mine')
        <div>
            <livewire:job-list source="mine" key="jobs-mine" />
        </div>
    @else
        <div>
            <livewire:job-list source="team-jobs" key="jobs-team" />
        </div>
    @endif
</div>
