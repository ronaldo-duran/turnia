{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.base title="Iniciar sesión">
  <main class="login">
    <div class="login-card">
      <p class="brand fs-3 mb-1">Turnia</p>
      <p class="text-secondary mb-4">Panel del personal</p>
      <form method="post" action="{{ route('login') }}">
        @csrf
        <x-field name="email" label="Correo" type="email" required autofocus autocomplete="username" />
        <x-field name="password" label="Contraseña" type="password" required autocomplete="current-password" />
        <x-field name="remember" label="Mantener la sesión abierta" type="checkbox" />
        <button class="btn btn-primary w-100">Entrar</button>
      </form>
    </div>
  </main>
</x-layouts.base>
