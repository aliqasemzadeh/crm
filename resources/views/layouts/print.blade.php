<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('app.direction') }}">
<head>
    @include('partials.head')
    <style>
        @media print {
            .print-actions,
            [data-flux-toast-group],
            [data-flux-toast] {
                display: none !important;
            }

            html, body {
                background: white !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            #repair-print-area {
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
            }
        }
    </style>
</head>
<body class="min-h-screen bg-zinc-100 antialiased text-black">
    {{ $slot }}

    @fluxScripts
</body>
</html>
