<img
    src="{{ asset('images/logo-light.jpg') }}"
    alt="{{ config('app.name', 'GawaTrack PH') }}"
    {{ $attributes->merge(['class' => 'dark:hidden object-contain']) }}
/>
<img
    src="{{ asset('images/logo-dark.jpg') }}"
    alt="{{ config('app.name', 'GawaTrack PH') }}"
    {{ $attributes->merge(['class' => 'hidden dark:block object-contain']) }}
/>
