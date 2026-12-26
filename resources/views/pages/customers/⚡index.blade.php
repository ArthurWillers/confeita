<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Clientes')] class extends Component {};
?>

<div class="rounded-2xl border border-bakery-border bg-bakery-surface p-6 text-center">
    <p class="text-base font-semibold text-bakery-ink">Clientes em preparação.</p>
</div>
