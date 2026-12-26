<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $brand['title'] }}</title>
<style>
@foreach (array_filter($brand['letters']['faces'], fn ($f) => $f['family'] === trim($brand['letters']['stack'], "'")) as $f)
@font-face { font-family: '{{ $f['family'] }}'; font-weight: {{ $f['weight'] }}; src: url('{{ $f['url'] }}') format('woff2'); unicode-range: {{ $f['range'] }}; }
@endforeach
body { margin: 0; min-height: 100vh; display: grid; place-content: center; gap: 20px; padding: 24px; background: {{ $brand['colours']['main'] }}; color: #fff; font: 18px/1.6 {!! $brand['letters']['stack'] !!}, sans-serif; text-align: center; }
a { display: block; padding: 14px 24px; background: #fff; color: {{ $brand['colours']['main'] }}; text-decoration: none; font-weight: 600; border-radius: 4px; }
</style>
</head>
<body>
<p>ঢোকা হয়েছে। এবার অ্যাপে ফিরে যান।</p>
<a href="{{ $to }}">অ্যাপ খুলুন</a>
<script>location.href = @json($to)</script>
</body>
</html>
