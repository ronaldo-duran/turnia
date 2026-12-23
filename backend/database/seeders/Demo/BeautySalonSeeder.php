<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Seeders\Demo;

use App\Enums\HandoffStatus;
use App\Enums\ReminderStatus;
use App\Enums\ServiceRecordType;
use App\Enums\UserRole;
use App\Models\Professional;
use App\Models\Reminder;
use App\Models\ServiceRecord;
use App\Models\Subject;

class BeautySalonSeeder extends DemoTenantSeeder
{
    /** @var list<array{string, string}> */
    private const HISTORY = [
        ['Color de raíz', 'Fórmula: 7.1 (30 g) + 8.0 (15 g), oxidante de 20 volúmenes, 35 minutos.'],
        ['Color completo', 'Fórmula: 6.35 (60 g), oxidante de 20 volúmenes, 40 minutos.'],
        ['Baño de brillo', 'Fórmula: 9.12 (40 g), oxidante de 10 volúmenes, 20 minutos.'],
    ];

    protected function tenant(): array
    {
        return [
            'name' => 'Salón de Belleza Demo',
            'slug' => 'salon-demo',
            'vertical' => 'beauty_salon',
            'settings' => [
                'subject_label' => ['singular' => 'cliente', 'plural' => 'clientes'],
                'subject_types' => ['self'],
                'min_booking_notice_hours' => 3,
                'cancellation_policy_hours' => 24,
                'slot_interval_minutes' => 30,
                'agent_tone' => 'alegre, cálido y breve; tutea',
                'business_hours_text' => 'Martes a sábado de 9:00 a. m. a 7:00 p. m.',
                'handoff_keywords' => ['administradora', 'queja', 'reclamo'],
            ],
        ];
    }

    protected function services(): array
    {
        return [
            ['name' => 'Corte', 'description' => 'Lavado, corte y peinado.', 'duration_minutes' => 60, 'buffer_minutes' => 0, 'price' => 45000],
            ['name' => 'Color', 'description' => 'Color de raíz o completo. El valor final depende del largo.', 'duration_minutes' => 120, 'buffer_minutes' => 15, 'price' => 160000],
            ['name' => 'Keratina', 'description' => 'Alisado con keratina.', 'duration_minutes' => 180, 'buffer_minutes' => 15, 'price' => 220000],
            ['name' => 'Manicure', 'description' => 'Manicure tradicional.', 'duration_minutes' => 60, 'buffer_minutes' => 0, 'price' => 28000],
            ['name' => 'Pedicure', 'description' => 'Pedicure tradicional.', 'duration_minutes' => 60, 'buffer_minutes' => 0, 'price' => 35000],
        ];
    }

    protected function staff(): array
    {
        return [
            ['email' => 'estilista1', 'role' => UserRole::Staff, 'specialty' => 'Colorista', 'services' => ['Corte', 'Color', 'Keratina'], 'schedule' => array_fill(2, 5, [['09:00', '13:00'], ['14:00', '19:00']])],
            ['email' => 'estilista2', 'role' => UserRole::Staff, 'specialty' => 'Estilista', 'services' => ['Corte', 'Keratina'], 'schedule' => array_fill(3, 4, [['11:00', '19:00']])],
            ['email' => 'manicurista', 'role' => UserRole::Staff, 'specialty' => 'Manicurista', 'services' => ['Manicure', 'Pedicure'], 'schedule' => array_fill(2, 5, [['09:00', '13:00'], ['14:00', '18:00']])],
        ];
    }

    protected function knowledge(): array
    {
        return [
            'Precios' => 'El corte cuesta 45.000 pesos con lavado y peinado. El color cuesta desde 160.000 pesos; el valor final depende del largo del cabello. La keratina cuesta desde 220.000 pesos. El manicure cuesta 28.000 pesos y el pedicure 35.000 pesos.',
            'Ubicación y horarios' => "Estamos en la Carrera Ejemplo 45 # 67-89, local 3, barrio Demostración. Atendemos de martes a sábado de 9:00 a. m. a 7:00 p. m. Los domingos y lunes no abrimos.\n\nNo tenemos parqueadero propio; hay uno público en la misma cuadra.",
            'Política de citas y cancelaciones' => "Las citas se pueden cancelar o reprogramar sin costo hasta 24 horas antes. Con menos tiempo, un asesor revisa el caso.\n\nGuardamos tu turno durante 15 minutos. Después de ese tiempo puede pasar a otra persona.",
            'Cuidados y duración de los servicios' => "El corte dura cerca de una hora, el color dos horas y la keratina tres horas. Para la keratina ven con el cabello seco.\n\nDespués de la keratina recomendamos no lavar el cabello durante tres días.",
            'Preguntas frecuentes' => "Atendemos con cita previa. Recibimos efectivo, tarjeta y transferencia, y el pago se hace al terminar. No pedimos anticipos por WhatsApp.\n\nPuedes venir con un acompañante. No atendemos menores de 12 años sin un adulto responsable.",
        ];
    }

    protected function seedCustomers(): void
    {
        foreach (['+573995550101' => 'Paola Correa Mejía', '+573995550102' => 'Diego Franco Tobón'] as $phone => $name) {
            $this->subject($this->contact((string) $phone, $name), 'self', $name);
        }
        foreach (range(2000, 2023) as $suffix) {
            $contact = $this->contact('+57399555'.$suffix);
            $this->subject($contact, 'self', $contact->name);
        }
    }

    protected function seedHistory(): void
    {
        $colorist = Professional::where('specialty', 'Colorista')->firstOrFail();

        foreach (Subject::orderBy('id')->get() as $index => $client) {
            [$summary, $details] = self::HISTORY[$index % 3];
            ServiceRecord::create(['subject_id' => $client->id, 'professional_id' => $colorist->id, 'occurred_at' => $this->at(-35 - $index, '15:00'), 'type' => ServiceRecordType::Service, 'summary' => $summary, 'data' => ['details' => $details]]);
            if ($index % 4 === 0) {
                ServiceRecord::create(['subject_id' => $client->id, 'professional_id' => $colorist->id, 'occurred_at' => $this->at(-34 - $index, '09:00'), 'type' => ServiceRecordType::Note, 'summary' => 'Prefiere tonos fríos y citas en la tarde.']);
            }
            if ($index % 2 === 0) {
                Reminder::create(['subject_id' => $client->id, 'due_date' => $this->at(5 + $index), 'type' => 'touch_up', 'description' => 'Retoque de raíz', 'status' => ReminderStatus::Pending]);
            }
        }

        $paola = Subject::whereRelation('contact', 'phone', '+573995550101')->firstOrFail();
        $this->bookFirstGap($paola, $colorist, 'Corte', 5);
        $this->handoff('+573995550102', 'complaint', 'No quedó conforme con el tono del último color y pide que lo revisen.', HandoffStatus::Open);
    }
}
