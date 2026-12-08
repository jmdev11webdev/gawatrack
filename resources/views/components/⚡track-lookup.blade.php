<?php

use Livewire\Component;

new class extends Component
{
    public string $code = '';

    public function updatedCode(): void
    {
        $this->code = strtoupper(trim($this->code));
    }

    public function submit(): void
    {
        $this->code = strtoupper(trim($this->code));

        $this->validate([
            'code' => ['required', 'regex:/^[A-HJ-KM-NP-Z2-9]{6}$/'],
        ], [
            'code.required' => 'Enter the 6-character code from your claim stub.',
            'code.regex' => 'Claim codes are 6 characters, letters and numbers only (no 0, O, 1, I, or L).',
        ]);

        $this->redirectRoute('track.show', ['trackingCode' => $this->code]);
    }
}; ?>

<form wire:submit="submit" class="space-y-3" data-test="track-lookup-form">
    <flux:field>
        <flux:label>Claim code</flux:label>
        <flux:input
            wire:model.live.blur="code"
            maxlength="6"
            placeholder="e.g. K7M2QX"
            autocomplete="off"
            autocapitalize="characters"
            class="font-mono uppercase tracking-widest"
        />
        <flux:error name="code" />
    </flux:field>

    <flux:button type="submit" variant="primary" class="w-full">Track Repair</flux:button>
</form>
