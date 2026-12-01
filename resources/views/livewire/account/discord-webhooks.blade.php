<div class="mt-4 grid grid-cols-[minmax(0,1fr)] gap-x-12 gap-y-8 lg:grid-cols-2">
@foreach ($webhooks as $key => $webhook)
  <form wire:submit="save('{{ $key }}')" wire:key="discord-{{ $key }}" id="discord-{{ $key }}">
    <h3 class="sc-label">{{ $webhook['scope']->label() }} webhook</h3>
@if ($webhook['saved'])
    <p class="sc-note mt-2"><code>{{ $webhook['masked'] ?? 'Saved address' }}</code></p>
@endif
@if ($webhook['disabled_status'] !== null)
    <p class="sc-note mt-2" role="alert">Disabled: Discord no longer accepts this webhook ({{ $webhook['disabled_status'] }}). Save a new URL to turn it back on.</p>
@endif
    <label class="sr-only" for="discord-url-{{ $key }}">{{ $webhook['scope']->label() }} webhook URL</label>
    <input id="discord-url-{{ $key }}" class="sc-field mt-3 w-full" type="text" wire:model="urls.{{ $key }}" maxlength="300" autocomplete="off" spellcheck="false" placeholder="{{ $webhook['saved'] ? 'Paste a new URL to replace it' : 'Webhook URL' }}">
@error('urls.'.$key)
    <p class="sc-note mt-2" role="alert">Paste a Discord webhook URL.</p>
@enderror
    <div class="sc-set mt-3">
@foreach ($choices as $choice)
      <x-sc.set-row :title="$choice->label()" wire:key="discord-{{ $key }}-{{ $choice->value }}">
        <x-sc.toggle :label="$webhook['scope']->label().': '.$choice->label()" :checked="in_array($choice->value, $events[$key] ?? [], true)" wire:model="events.{{ $key }}" value="{{ $choice->value }}" />
      </x-sc.set-row>
@endforeach
    </div>
    <div class="mt-3 flex flex-wrap items-center gap-3">
      <button type="submit" class="sc-btn quiet">{{ $webhook['saved'] ? 'Save' : 'Add' }}</button>
@if ($webhook['saved'])
      <button type="button" class="sc-btn quiet" wire:click="test('{{ $key }}')">Send test</button>
      <button type="button" class="sc-btn danger small" wire:click="remove('{{ $key }}')" wire:confirm="Remove the {{ strtolower($webhook['scope']->label()) }} webhook?">Remove</button>
@endif
    </div>
@if (isset($notices[$key]))
    <p class="sc-note mt-3" role="status">{{ $notices[$key] }}</p>
@endif
  </form>
@endforeach
</div>
