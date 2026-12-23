{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel :title="$contact->exists ? 'Editar contacto' : 'Nuevo contacto'">
  <form method="post" action="{{ $contact->exists ? route('panel.contacts.update', $contact) : route('panel.contacts.store') }}" class="card card-body form-narrow">
    @csrf @if ($contact->exists) @method('put') @endif
    <x-field name="name" label="Nombre" :value="$contact->name" required />
    <x-field name="phone" label="Teléfono de WhatsApp" type="tel" :value="$contact->phone" required placeholder="+57 399 555 0101" help="Con indicativo de país. Es lo que identifica al contacto cuando escribe." />
    <x-field name="email" label="Correo" type="email" :value="$contact->email" />
    <x-form-actions :back="route('panel.contacts.index')" />
  </form>
</x-layouts.panel>
