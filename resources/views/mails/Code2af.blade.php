@extends('mails.layout')
@section('title', 'Código de verificación')
@section('content')
  <h1 style="font-size:22px; margin:0 0 16px;">Hola, {{ $name }}</h1>
  <p style="margin:0 0 20px;">Este es tu código de verificación:</p>
  <p style="text-align:center; margin:0 0 8px;">
    <span style="display:inline-block; background-color:#f0f1fa; border-radius:12px; padding:14px 28px; font-size:32px; font-weight:700; letter-spacing:6px; font-family:Consolas,Menlo,monospace;">{{ $code }}</span>
  </p>
  <p style="text-align:center; margin:0 0 20px; font-size:13px; color:#6b6f73;">Vence en 10 minutos.</p>
  <p style="margin:0; font-size:14px; color:#6b6f73;">Si no fuiste tú, puedes ignorar este correo.</p>
@endsection
