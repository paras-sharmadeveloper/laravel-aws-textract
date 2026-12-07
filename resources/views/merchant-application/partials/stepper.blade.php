{{-- The 3-step progress bar. $current: 1, 2 or 3 --}}
<ol class="ma-stepper" aria-label="Application steps">
    @foreach ([1 => ['Your business', '30 sec'], 2 => ['Review & sign', '1 min'], 3 => ['Documents', '2 min']] as $n => [$label, $time])
        <li class="{{ $n < $current ? 'is-done' : ($n === $current ? 'is-current' : '') }}"
            @if ($n === $current) aria-current="step" @endif>
            <span class="ma-stepper-bar"></span>
            <span class="ma-stepper-label"><span class="ma-stepper-num">{{ $n }}</span><strong>{{ $label }}</strong><span>· {{ $time }}</span></span>
        </li>
    @endforeach
</ol>
