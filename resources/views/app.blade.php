<!doctype html>
<html lang="ru"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="chart-engine" content="{{ config('app.chart_engine') }}">
@if(config('fast.enabled'))
<meta name="fast" content="1" data-reset="{{ config('fast.reset_url') }}" data-yandex="{{ config('fast.yandex_url') }}">
@endif
@if(config('fast.enabled') ? session()->has('fast.user') : auth()->check())<meta name="authenticated" content="1">@endif
<title>Карта ликвидности · Симулятор биржи</title>
@vite('resources/js/app.js')
</head><body style="margin:0"><div id="app"></div></body></html>
