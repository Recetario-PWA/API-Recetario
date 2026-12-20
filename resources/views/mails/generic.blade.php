@extends('mails.layout')
@section('title', $heading)
@section('content')
  <h1 style="font-size:22px; margin:0 0 16px;">{{ $heading }}</h1>
  @foreach ($lines as $line)
    <p style="margin:0 0 16px;">{{ $line }}</p>
  @endforeach
  @if (!empty($code))
    <p style="text-align:center; margin:8px 0 8px;">
      <span style="display:inline-block; background-color:#f0f1fa; border-radius:12px; padding:14px 28px; font-size:32px; font-weight:700; letter-spacing:6px; font-family:Consolas,Menlo,monospace;">{{ $code }}</span>
    </p>
    @if (!empty($expires))
      <p style="text-align:center; margin:0 0 16px; font-size:13px; color:#6b6f73;">Vence en {{ $expires }} minutos.</p>
    @endif
  @endif
  @if (!empty($buttonUrl))
    <p style="text-align:center; margin:8px 0 20px;">
      <a href="{{ $buttonUrl }}" target="_blank" rel="noopener" style="background-color:#a2aadb; color:#ffffff; text-decoration:none; padding:13px 28px; border-radius:10px; font-weight:700; display:inline-block;">{{ $buttonLabel }}</a>
    </p>
  @endif
  @if (!empty($note))
    <p style="margin:0; font-size:14px; color:#6b6f73;">{{ $note }}</p>
  @endif
@endsection
