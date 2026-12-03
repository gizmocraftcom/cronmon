<?php

namespace App\Http\Livewire;

use Livewire\Component;

class JobTabs extends Component
{
    public const TABS = ['mine', 'team-jobs'];

    public string $activeTab = 'mine';

    public function selectTab(string $tab): void
    {
        $this->activeTab = in_array($tab, self::TABS, true) ? $tab : 'mine';
    }

    public function render()
    {
        return view('livewire.job-tabs');
    }
}
