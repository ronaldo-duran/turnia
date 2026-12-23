<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Panel;

use App\Domain\Clinical\RecordShareService;
use App\Enums\ShareChannel;
use App\Enums\ShareScope;
use App\Http\Controllers\Controller;
use App\Models\RecordShareAuthorization;
use App\Models\Subject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class RecordShareController extends Controller
{
    public function __construct(private readonly RecordShareService $sharing) {}

    public function index(): View
    {
        Gate::authorize('viewAny', RecordShareAuthorization::class);

        return view('panel.shares.index', [
            'shares' => RecordShareAuthorization::with(['subject', 'contact', 'processor'])
                ->orderByRaw("array_position(array['requested', 'approved_by_clinic', 'sent', 'rejected'], status::text)")->orderByDesc('id')->paginate(20),
        ]);
    }

    /** Authorization given in person or by phone and recorded by the staff */
    public function store(Request $request, Subject $subject): RedirectResponse
    {
        Gate::authorize('create', RecordShareAuthorization::class);
        /** @var array{recipient_name: string, recipient_email?: string|null, recipient_phone?: string|null, scope: string, scope_from?: string|null, scope_to?: string|null, evidence: string} $data */
        $data = $request->validate([
            'recipient_name' => ['required', 'string', 'max:160'],
            'recipient_email' => ['nullable', 'required_without:recipient_phone', 'email'],
            'recipient_phone' => ['nullable', 'string', 'max:16'],
            'scope' => ['required', Rule::enum(ShareScope::class)],
            'scope_from' => ['nullable', 'required_if:scope,range', 'date_format:Y-m-d'],
            'scope_to' => ['nullable', 'required_if:scope,range', 'date_format:Y-m-d', 'after_or_equal:scope_from'],
            'evidence' => ['required', 'string', 'max:2000'],
        ]);
        $this->sharing->request($subject, $subject->contact, $data, ShareChannel::Panel);

        return redirect()->route('panel.shares.index')->with('success', 'Solicitud registrada.');
    }

    public function approve(Request $request, RecordShareAuthorization $share): RedirectResponse
    {
        $this->sharing->approve($this->user($request), $share);

        return back()->with('success', 'Solicitud aprobada. Ya puedes enviar el PDF.');
    }

    public function reject(Request $request, RecordShareAuthorization $share): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        $this->sharing->reject($this->user($request), $share, $data['reason']);

        return back()->with('success', 'Solicitud rechazada.');
    }

    public function send(Request $request, RecordShareAuthorization $share): RedirectResponse
    {
        $this->sharing->sendByEmail($this->user($request), $share);

        return back()->with('success', 'Historia enviada a '.$share->recipient_email.'.');
    }

    public function markSent(Request $request, RecordShareAuthorization $share): RedirectResponse
    {
        $this->sharing->markAsSent($this->user($request), $share);

        return back()->with('success', 'Solicitud marcada como enviada.');
    }

    public function pdf(Request $request, RecordShareAuthorization $share): Response
    {
        return response($this->sharing->download($this->user($request), $share), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="historia-clinica-'.$share->subject_id.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
