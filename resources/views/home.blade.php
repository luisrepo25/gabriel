@extends('layouts.app')

@section('title', 'Inicio')

@section('content')
    <h1>Hola, {{ auth()->user()->name }}</h1>
    <p>Proyecto base dockerizado. Las secciones de predicción y chat llegan en las siguientes fases.</p>
@endsection
