@extends('mails.layout')
@section('title', 'Activar cuenta')
@section('content')
  <h1 style="font-size:22px; margin:0 0 16px;">Hola, {{ $name }}</h1>
  <p style="margin:0 0 16px;">Gracias por registrarte. Confirma tu cuenta con el siguiente botón:</p>
  <p style="text-align:center; margin:0 0 20px;">
    <a href="{{ $url }}" target="_blank" rel="noopener" style="background-color:#a2aadb; color:#ffffff; text-decoration:none; padding:13px 28px; border-radius:10px; font-weight:700; display:inline-block;">Activar cuenta</a>
  </p>
  <p style="margin:0; font-size:14px; color:#6b6f73;">Si no creaste esta cuenta, puedes ignorar este correo.</p>
@endsection
