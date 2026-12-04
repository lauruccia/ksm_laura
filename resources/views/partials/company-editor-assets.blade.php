@once
    <link rel="stylesheet" href="{{ asset('css/company-editor.css') }}?v={{ filemtime(public_path('css/company-editor.css')) }}">
    <script src="{{ asset('js/company-editor.js') }}?v={{ filemtime(public_path('js/company-editor.js')) }}" defer></script>
@endonce
