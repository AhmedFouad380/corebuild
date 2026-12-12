<div>
    <label>من تاريخ</label>
    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="from" /></x-filament::input.wrapper>
</div>
<div>
    <label>لحد تاريخ</label>
    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="to" /></x-filament::input.wrapper>
</div>
@if ($this->from || $this->to)
    <x-filament::link tag="button" wire:click="$set('from', null); $set('to', null)" color="gray" size="sm">كل الفترات</x-filament::link>
@endif
