<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Support\Phone;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class ContactController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Contact::class);
        $search = trim((string) $request->query('q'));

        return view('panel.contacts.index', [
            'q' => $search,
            'contacts' => Contact::with('subjects')
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('name', "%{$search}%")->orWhereLike('phone', "%{$search}%")))
                ->orderBy('name')->paginate(20)->withQueryString(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Contact::class);

        return view('panel.contacts.form', ['contact' => new Contact]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        Gate::authorize('create', Contact::class);
        $contact = Contact::create($this->validated($request, $context));

        return redirect()->route('panel.contacts.show', $contact)->with('success', 'Contacto creado.');
    }

    public function show(Contact $contact): View
    {
        Gate::authorize('view', $contact);

        return view('panel.contacts.show', [
            'contact' => $contact->load('subjects'),
            'appointments' => $contact->appointments()->with(['subject', 'service', 'professional'])->orderByDesc('starts_at')->limit(10)->get(),
        ]);
    }

    public function edit(Contact $contact): View
    {
        Gate::authorize('update', $contact);

        return view('panel.contacts.form', ['contact' => $contact]);
    }

    public function update(Request $request, Contact $contact, TenantContext $context): RedirectResponse
    {
        Gate::authorize('update', $contact);
        $contact->update($this->validated($request, $context, $contact));

        return redirect()->route('panel.contacts.show', $contact)->with('success', 'Cambios guardados.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, TenantContext $context, ?Contact $contact = null): array
    {
        $request->merge(['phone' => Phone::normalize((string) $request->input('phone'))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', Rule::unique('contacts')->where('tenant_id', $context->require()->id)->ignore($contact)],
            'email' => ['nullable', 'email'],
        ], ['phone.required' => 'Escribe el teléfono con indicativo de país, por ejemplo +57 399 555 0101.']);
    }
}
