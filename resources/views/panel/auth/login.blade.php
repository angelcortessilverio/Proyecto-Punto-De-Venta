<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entrar · {{ \App\Models\ConfiguracionSitio::nombre() }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/svg+xml" href="{{ asset('icono.svg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen items-center justify-center bg-gradient-to-br from-pink-600 to-amber-400 p-4">
    <form method="POST" action="{{ route('panel.login') }}" class="w-full max-w-sm space-y-4 rounded-2xl bg-white p-8 shadow-xl">
        @csrf
        <div class="text-center">
            <div class="text-4xl">🍬</div>
            <h1 class="mt-2 text-xl font-semibold">{{ \App\Models\ConfiguracionSitio::nombre() }}</h1>
            <p class="text-sm text-stone-500">Panel de empleados</p>
        </div>

        @error('usuario')
            <div class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</div>
        @enderror

        <label class="block">
            <span class="text-sm font-medium">Usuario</span>
            <input name="usuario" value="{{ old('usuario') }}" required autofocus autocomplete="username"
                   class="mt-1 w-full rounded-lg border border-stone-300 px-3 py-2 focus:border-pink-500 focus:ring-pink-500">
        </label>
        <label class="block">
            <span class="text-sm font-medium">Contraseña</span>
            <input type="password" name="password" required autocomplete="current-password"
                   class="mt-1 w-full rounded-lg border border-stone-300 px-3 py-2 focus:border-pink-500 focus:ring-pink-500">
        </label>
        <p class="text-xs text-stone-500">Por seguridad, la sesión se cierra tras {{ config('app.panel_inactividad_min') }} minutos sin uso.</p>
        <button class="w-full rounded-lg bg-pink-600 py-2.5 font-medium text-white hover:bg-pink-700">Entrar</button>
    </form>
</body>
</html>
