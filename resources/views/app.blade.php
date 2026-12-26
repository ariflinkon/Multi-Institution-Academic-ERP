<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="{{ $brand['colours']['main'] }}">
<meta name="robots" content="{{ request()->is('s/*') || $site ? 'index' : 'noindex' }}">
<title>{{ $brand['title'] }}</title>
<link rel="icon" href="{{ $brand['pictures']['favicon'] ?? $brand['pictures']['icon'] ?? $brand['pictures']['mark'] }}">
@if ($brand['pictures']['app'])<link rel="apple-touch-icon" href="{{ $brand['pictures']['app'] }}">@endif
@unless ($site)<link rel="manifest" href="{{ url('manifest.webmanifest') }}">@endunless
@foreach ($files['css'] ?? [] as $css)<link rel="stylesheet" href="{{ url("build/$css") }}">@endforeach
<style>body{margin:0;background:#f4f6f5}#wait{min-height:100vh;display:grid;place-items:center}#wait img{width:56px;height:56px}</style>
</head>
<body>
<div id="app"><div id="wait"><img src="{{ $brand['pictures']['icon'] ?? $brand['pictures']['mark'] }}" alt=""></div></div>
<noscript>এই পেজ দেখতে ব্রাউজারের JavaScript চালু করুন।</noscript>
<script>window.ACADEMY = {!! json_encode(['root' => rtrim(url('/'), '/'), 'site' => $site, 'brand' => $brand], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
<script type="module" src="{{ url('build/'.$files['file']) }}"></script>
</body>
</html>
