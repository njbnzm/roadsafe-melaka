@props(['action', 'window'])
{{-- Picks which AI prediction window to show. Changing it reloads the page; the button covers browsers without JavaScript. --}}
<form method="GET" action="{{ $action }}" {{ $attributes->merge(['class' => 'flex flex-wrap items-end gap-2']) }}>
    <div class="field">
        <label for="risk-window" class="text-sm">Chance of another accident in the</label>
        <select id="risk-window" name="window" class="input" data-autosubmit>
            @foreach (\App\Support\RiskWindow::OPTIONS as $days => $label)
                <option value="{{ $days }}" @selected($window === $days)>{{ strtolower($label) }}</option>
            @endforeach
        </select>
    </div>
    <noscript><button type="submit" class="btn btn-outline btn-sm">Show</button></noscript>
</form>
