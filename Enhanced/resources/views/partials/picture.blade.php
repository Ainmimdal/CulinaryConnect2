@if ($url)
<img src="{{ $url }}" alt="{{ $alt }}" class="{{ $class }}">
@else
<span class="text-muted">no picture</span>
@endif
