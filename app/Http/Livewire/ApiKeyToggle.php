<?php
namespace App\Http\Livewire;
use Livewire\Component;
class ApiKeyToggle extends Component
{
    public bool $visible = false;

    public function toggle(): void
    {
        $this->visible = ! $this->visible;
    }

    public function render()
    {
        return view('livewire.api-key-toggle', [
            'apiKey' => auth()->user()->api_key,
        ]);
    }
}
