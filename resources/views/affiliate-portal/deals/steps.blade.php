{{-- Submit a deal progress: $step = 1 or 2 --}}
<ol class="submit-steps" aria-label="Progress">
    @foreach ([1 => 'Deal info · 30 seconds', 2 => 'Documents'] as $n => $label)
        <li class="{{ $n <= $step ? 'is-on' : '' }}" @if ($n === $step) aria-current="step" @endif>
            <span class="bar" aria-hidden="true"></span>
            <span><span class="num">{{ $n }}</span> {{ $label }}</span>
        </li>
    @endforeach
</ol>
