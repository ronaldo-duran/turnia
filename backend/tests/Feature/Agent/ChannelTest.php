<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests\Feature\Agent;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\ChannelInbox;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class ChannelTest extends TestCase
{
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-03-02 12:00:00');
        $this->tenant = $this->actingInTenant($this->makeTenant());
        $this->asAgent($this->tenant);
    }

    /** @param array<string, mixed> $attributes */
    private function appointmentIn(int $hours, array $attributes = []): Appointment
    {
        $appointment = Appointment::factory()->create([
            'starts_at' => now()->addHours($hours), 'ends_at' => now()->addHours($hours)->addMinutes(30),
            'status' => AppointmentStatus::Confirmed, ...$attributes,
        ]);
        Appointment::whereKey($appointment->id)->toBase()->update(['updated_at' => $attributes['updated_at'] ?? now()->subDay()]);

        return $appointment;
    }

    public function test_an_inbox_says_whose_it_is(): void
    {
        $this->artisan('channel:link', ['tenant' => $this->tenant->slug, 'inbox' => '7', '--account' => '2', '--team' => '3'])->assertSuccessful();

        $this->getJson('/api/agent/channel-inboxes/chatwoot/7')->assertOk()
            ->assertExactJson(['tenant' => $this->tenant->slug, 'provider' => 'chatwoot', 'inbox_id' => '7', 'account_id' => '2', 'team_id' => '3']);
        $this->getJson('/api/agent/channel-inboxes/chatwoot/8')->assertNotFound();
        $this->getJson('/api/agent/channel-inboxes')->assertOk()->assertJsonCount(1)->assertJsonPath('0.inbox_id', '7');
    }

    public function test_an_inbox_cannot_be_taken_from_another_tenant(): void
    {
        $this->artisan('channel:link', ['tenant' => $this->tenant->slug, 'inbox' => '7'])->assertSuccessful();
        $other = $this->makeTenant();

        $this->artisan('channel:link', ['tenant' => $other->slug, 'inbox' => '7'])->assertFailed();
        $this->artisan('channel:link', ['tenant' => 'nope', 'inbox' => '9'])->assertFailed();
        $this->assertSame(1, ChannelInbox::count());
    }

    public function test_a_token_limited_to_one_tenant_cannot_resolve_the_inbox_of_another(): void
    {
        $other = $this->makeTenant();
        $this->artisan('channel:link', ['tenant' => $other->slug, 'inbox' => '7'])->assertSuccessful();
        $this->asAgent($this->tenant, restrictedTo: $this->tenant);

        $this->getJson('/api/agent/channel-inboxes/chatwoot/7')->assertNotFound();
    }

    public function test_resolving_an_inbox_needs_a_token(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->getJson('/api/agent/channel-inboxes/chatwoot/7')->assertUnauthorized();
    }

    public function test_a_reminder_is_claimed_once(): void
    {
        $due = $this->appointmentIn(20);
        $this->appointmentIn(40);
        $this->appointmentIn(21, ['status' => AppointmentStatus::Cancelled]);
        $this->appointmentIn(22, ['updated_at' => now()->subHour()]);

        $this->postJson('/api/agent/appointments/claim-reminders', ['hours' => 24])->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.appointment.id', $due->id)
            ->assertJsonPath('0.contact.phone', $due->contact->phone);
        $this->postJson('/api/agent/appointments/claim-reminders', ['hours' => 24])->assertOk()->assertJsonCount(0);

        $this->postJson("/api/agent/appointments/{$due->id}/release-reminder")->assertNoContent();
        $this->assertNull($due->refresh()->reminder_sent_at);
    }

    public function test_reminders_of_other_tenants_are_not_claimed(): void
    {
        $other = $this->makeTenant();
        $foreign = $this->actingInTenant($other) ? $this->appointmentIn(20) : null;
        $this->actingInTenant($this->tenant);

        $this->postJson('/api/agent/appointments/claim-reminders', ['hours' => 24])->assertOk()->assertJsonCount(0);
        $this->actingInTenant($other);
        $this->assertNull($foreign?->refresh()->reminder_sent_at);
    }
}
