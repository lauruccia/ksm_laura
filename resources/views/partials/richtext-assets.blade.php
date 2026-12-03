{{-- L'editor delle descrizioni: si include accanto a una casella con data-richtext. --}}
@once
    <link rel="stylesheet" href="{{ asset('vendor/jodit/jodit.min.css') }}?v=4.21.1">
    <script src="{{ asset('vendor/jodit/jodit.min.js') }}?v=4.21.1" defer></script>
    <script src="{{ asset('js/richtext.js') }}?v={{ filemtime(public_path('js/richtext.js')) }}" defer></script>
@endonce
