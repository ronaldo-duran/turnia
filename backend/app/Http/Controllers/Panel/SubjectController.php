<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Professional;
use App\Models\Subject;
use App\Support\Tenancy\TenantContext;
use App\Support\TenantRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class SubjectController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Subject::class);
        $search = trim((string) $request->query('q'));

        return view('panel.subjects.index', [
            'q' => $search,
            'subjects' => $this->search($search)->paginate(20)->withQueryString(),
        ]);
    }

    /** Autocomplete of the calendar */
    public function lookup(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Subject::class);

        return response()->json($this->search(trim((string) $request->query('q')))->limit(10)->get()->map(fn (Subject $s) => [
            'id' => $s->id,
            'label' => $s->name === $s->contact->name ? "{$s->name} · {$s->contact->phone}" : "{$s->name} · {$s->contact->name}",
        ]));
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Subject::class);

        return $this->form(new Subject(['contact_id' => (int) $request->query('contact_id'), 'attributes' => []]));
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        Gate::authorize('create', Subject::class);
        $subject = Subject::create($this->validated($request, $context));

        return redirect()->route('panel.subjects.show', $subject)->with('success', 'Registro creado.');
    }

    public function show(Subject $subject): View
    {
        Gate::authorize('view', $subject);

        return view('panel.subjects.show', [
            'subject' => $subject->load('contact'),
            'appointments' => $subject->appointments()->with(['service', 'professional'])->orderByDesc('starts_at')->limit(10)->get(),
            'serviceRecords' => $subject->serviceRecords()->with('professional')->orderByDesc('occurred_at')->limit(20)->get(),
            'vaccinations' => $subject->vaccinations()->with('professional')->orderByDesc('applied_at')->get(),
            'reminders' => $subject->reminders()->orderBy('due_date')->get(),
            'professionals' => Professional::where('active', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function edit(Subject $subject): View
    {
        Gate::authorize('update', $subject);

        return $this->form($subject);
    }

    public function update(Request $request, Subject $subject, TenantContext $context): RedirectResponse
    {
        Gate::authorize('update', $subject);
        $subject->update($this->validated($request, $context, $subject));

        return redirect()->route('panel.subjects.show', $subject)->with('success', 'Cambios guardados.');
    }

    private function form(Subject $subject): View
    {
        return view('panel.subjects.form', ['subject' => $subject, 'contacts' => Contact::orderBy('name')->get()->mapWithKeys(fn (Contact $c) => [$c->id => "{$c->name} · {$c->phone}"])]);
    }

    /** @return Builder<Subject> */
    private function search(string $search): Builder
    {
        return Subject::with('contact')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('name', "%{$search}%")
                ->orWhereHas('contact', fn ($q) => $q->whereLike('name', "%{$search}%")->orWhereLike('phone', "%{$search}%"))))
            ->orderBy('name');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, TenantContext $context, ?Subject $subject = null): array
    {
        $data = $request->validate([
            'contact_id' => ['required', TenantRule::exists('contacts')],
            'type' => ['required', Rule::in($context->require()->config()->subjectTypes())],
            'name' => ['required', 'string', 'max:120'],
            'birthdate' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'attributes' => ['array'],
            'attributes.*' => ['nullable', 'string', 'max:300'],
        ]);
        // Keep attributes the form does not show.
        $data['attributes'] = array_filter([...($subject?->details() ?? []), ...($data['attributes'] ?? [])]);

        return $data;
    }
}
