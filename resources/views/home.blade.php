@extends('layouts.app')

@section('title', 'Inicio')

@section('content')
    <h1>Hola, {{ auth()->user()->name }}</h1>
    <p>Proyecto base dockerizado. <a href="{{ route('predictions.index') }}">Predecir si apruebas o reprobas</a>. El chat del agente llega en las siguientes fases.</p>
@endsection
