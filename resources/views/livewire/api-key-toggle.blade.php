<div>
    @if ($visible)
        <span>{{ $apiKey }}</span>
    @endif
    <button type="button" wire:click="toggle" class="button text-base">{{ $visible ? 'Hide' : 'Show' }}</button>
</div>
