@extends('layouts.app')

@section('title', 'Iniciar sesión')

@section('content')
    <div class="card narrow">
        <h1>Iniciar sesión</h1>
        <form method="POST" action="{{ route('login') }}">
            @csrf
            <label for="email">Correo</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
            @error('email') <p class="error">{{ $message }}</p> @enderror

            <label for="password">Contraseña</label>
            <input id="password" type="password" name="password" required>
            @error('password') <p class="error">{{ $message }}</p> @enderror

            <label class="check"><input type="checkbox" name="remember" value="1"> Recordarme</label>

            <button type="submit">Entrar</button>
        </form>
        <p class="muted">¿No tienes cuenta? <a href="{{ route('register') }}">Regístrate</a></p>
    </div>
@endsection
