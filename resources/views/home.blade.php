@extends('layouts.app')

@section('title', 'Inicio')

@section('content')
    <h1>Hola, {{ auth()->user()->name }}</h1>
    <p>Proyecto base dockerizado. <a href="{{ route('predictions.index') }}">Predecir si apruebas o reprobas</a>. O <a href="{{ route('chat.index') }}">habla con el asistente de riesgo académico</a>.</p>
@endsection
