<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Seeders\Demo;

use App\Domain\Clinical\RecordShareService;
use App\Enums\HandoffStatus;
use App\Enums\ReminderStatus;
use App\Enums\ServiceRecordType;
use App\Enums\ShareChannel;
use App\Enums\UserRole;
use App\Models\ClinicalRecord;
use App\Models\ClinicalRecordAddendum;
use App\Models\Professional;
use App\Models\Reminder;
use App\Models\Service;
use App\Models\ServiceRecord;
use App\Models\Subject;
use App\Models\User;
use App\Models\Vaccination;

class VeterinarySeeder extends DemoTenantSeeder
{
    private const DOG_BREEDS = ['Criollo', 'Labrador', 'Beagle', 'Poodle', 'Schnauzer', 'Bulldog francés'];

    private const CAT_BREEDS = ['Criollo', 'Siamés', 'Persa', 'Angora'];

    private const PET_NAMES = ['Bruno', 'Canela', 'Coco', 'Frida', 'Kira', 'Lucas', 'Lola', 'Max', 'Mía', 'Milo', 'Nala', 'Negro', 'Pancho', 'Pelusa', 'Princesa', 'Tobi', 'Toby', 'Zeus'];

    /** @var list<array{reason: string, anamnesis: string, diagnosis: string, plan: string, prescriptions: list<array<string, string>>}> */
    private const CASES = [
        ['reason' => 'Control anual', 'anamnesis' => 'Sin cambios de apetito ni de comportamiento.', 'diagnosis' => 'Paciente sano (dato de demostración)', 'plan' => 'Continuar dieta habitual y control en un año.', 'prescriptions' => []],
        ['reason' => 'Rasquido frecuente', 'anamnesis' => 'Rasquido de una semana de evolución.', 'diagnosis' => 'Dermatitis leve (dato de demostración)', 'plan' => 'Baños semanales y control en quince días.', 'prescriptions' => [['drug' => 'Champú de demostración', 'dose' => 'Una aplicación', 'frequency' => 'Semanal', 'duration' => '4 semanas']]],
        ['reason' => 'Cojea de una pata', 'anamnesis' => 'Cojea desde un paseo largo.', 'diagnosis' => 'Contusión leve (dato de demostración)', 'plan' => 'Reposo y nueva valoración si persiste.', 'prescriptions' => [['drug' => 'Medicamento de demostración', 'dose' => 'Dosis ficticia', 'frequency' => 'Cada 24 horas', 'duration' => '3 días']]],
    ];

    protected function tenant(): array
    {
        return [
            'name' => 'Clínica Veterinaria Demo',
            'slug' => 'vet-demo',
            'vertical' => 'veterinary',
            'settings' => [
                'subject_label' => ['singular' => 'mascota', 'plural' => 'mascotas'],
                'subject_types' => ['pet'],
                'min_booking_notice_hours' => 2,
                'cancellation_policy_hours' => 12,
                'slot_interval_minutes' => 30,
                'agent_tone' => 'cercano, tranquilo y breve; tutea y llama a las mascotas por su nombre',
                'business_hours_text' => 'Lunes a viernes de 8:00 a. m. a 6:00 p. m. y sábados de 9:00 a. m. a 1:00 p. m.',
                'handoff_keywords' => ['gerente', 'queja', 'reclamo'],
                'clinical_records_enabled' => true,
            ],
        ];
    }

    protected function services(): array
    {
        return [
            ['name' => 'Consulta general', 'description' => 'Revisión con un veterinario.', 'duration_minutes' => 30, 'buffer_minutes' => 0, 'price' => 65000],
            ['name' => 'Vacunación', 'description' => 'Aplicación de vacunas y actualización del carné.', 'duration_minutes' => 30, 'buffer_minutes' => 0, 'price' => 48000],
            ['name' => 'Desparasitación', 'description' => 'Desparasitación interna según el peso.', 'duration_minutes' => 30, 'buffer_minutes' => 0, 'price' => 35000],
            ['name' => 'Peluquería canina', 'description' => 'Baño, corte y arreglo de uñas.', 'duration_minutes' => 90, 'buffer_minutes' => 15, 'price' => 80000],
            ['name' => 'Valoración prequirúrgica', 'description' => 'Valoración antes de una cirugía programada.', 'duration_minutes' => 60, 'buffer_minutes' => 0, 'price' => 95000],
        ];
    }

    protected function staff(): array
    {
        $split = [['08:00', '12:00'], ['14:00', '18:00']];

        return [
            ['email' => 'vet1', 'role' => UserRole::Vet, 'specialty' => 'Medicina general', 'services' => ['Consulta general', 'Vacunación', 'Desparasitación'], 'schedule' => array_fill(1, 5, $split)],
            ['email' => 'vet2', 'role' => UserRole::Vet, 'specialty' => 'Cirugía', 'services' => ['Consulta general', 'Vacunación', 'Valoración prequirúrgica'], 'schedule' => [1 => [['10:00', '14:00']], 3 => [['10:00', '18:00']], 5 => [['10:00', '18:00']], 6 => [['09:00', '13:00']]]],
            ['email' => 'peluqueria', 'role' => UserRole::Staff, 'specialty' => 'Peluquería', 'services' => ['Peluquería canina'], 'schedule' => array_fill(2, 5, [['09:00', '13:00'], ['14:00', '17:00']])],
        ];
    }

    protected function knowledge(): array
    {
        return [
            'Precios' => "La consulta general cuesta 65.000 pesos. La vacunación cuesta 48.000 pesos por vacuna. La desparasitación cuesta 35.000 pesos. La peluquería canina cuesta 80.000 pesos e incluye baño, corte y arreglo de uñas. La valoración prequirúrgica cuesta 95.000 pesos.\n\nEl precio de las cirugías se da después de la valoración prequirúrgica.",
            'Ubicación y horarios' => "Estamos en la Calle Ejemplo 12 # 34-56, barrio Demostración. Atendemos de lunes a viernes de 8:00 a. m. a 6:00 p. m. y los sábados de 9:00 a. m. a 1:00 p. m. Los domingos y festivos no abrimos.\n\nHay parqueadero gratis para clientes durante la cita.",
            'Política de citas y cancelaciones' => "Las citas se pueden cancelar o reprogramar sin costo hasta 12 horas antes. Con menos tiempo, un asesor revisa el caso.\n\nPedimos llegar 10 minutos antes. Si llegas más de 15 minutos tarde, es posible que debamos reprogramar la cita.",
            'Qué llevar a la cita' => "Trae el carné de vacunas si lo tienes. Los perros deben venir con collar y correa. Los gatos deben venir en guacal.\n\nSi es la primera visita, trae también el nombre de la clínica donde atendían a tu mascota.",
            'Medios de pago' => 'Recibimos efectivo, tarjeta débito, tarjeta de crédito y transferencia. El pago se hace en la recepción al terminar la cita. No pedimos anticipos por WhatsApp.',
            'Peluquería canina: preguntas frecuentes' => "El servicio dura cerca de una hora y media. Puedes dejar a tu perro y volver por él; te avisamos cuando esté listo. Atendemos perros de todas las razas. Por ahora no hacemos peluquería para gatos.\n\nEl perro debe tener la vacuna de la rabia al día.",
        ];
    }

    protected function accepts(Service $service, Subject $subject): bool
    {
        return $service->name !== 'Peluquería canina' || $subject->details()['species'] === 'perro';
    }

    protected function seedCustomers(): void
    {
        $demo = $this->contact('+573995550001', 'Marcela Duarte Hoyos');
        $this->subject($demo, 'pet', 'Luna', ['species' => 'perro', 'breed' => 'Labrador', 'sex' => 'hembra'], $this->at(-1500)->toDateString());
        $this->subject($demo, 'pet', 'Simón', ['species' => 'gato', 'breed' => 'Criollo', 'sex' => 'macho'], $this->at(-900)->toDateString());
        $this->subject($this->contact('+573995550002', 'Andrés Pardo Vélez'), 'pet', 'Rocky', ['species' => 'perro', 'breed' => 'Beagle', 'sex' => 'macho'], $this->at(-2200)->toDateString());

        foreach (range(1000, 1023) as $suffix) {
            $contact = $this->contact('+57399555'.$suffix);
            foreach (range(1, $this->faker->randomElement([1, 1, 2])) as $_) {
                $species = $this->faker->randomElement(['perro', 'perro', 'gato']);
                $this->subject($contact, 'pet', $this->faker->randomElement(self::PET_NAMES), [
                    'species' => $species,
                    'breed' => $this->faker->randomElement($species === 'perro' ? self::DOG_BREEDS : self::CAT_BREEDS),
                    'sex' => $this->faker->randomElement(['hembra', 'macho']),
                ], $this->at(-$this->faker->numberBetween(120, 4000))->toDateString());
            }
        }
    }

    protected function seedHistory(): void
    {
        $vets = User::where('tenant_id', $this->tenant->id)->where('role', UserRole::Vet)->orderBy('id')->get();
        $groomer = Professional::where('specialty', 'Peluquería')->firstOrFail();

        foreach (Subject::orderBy('id')->get() as $index => $pet) {
            $this->seedClinicalRecord($pet, $vets->random(), self::CASES[$index % 3], -($index * 3 % 200) - 20, $index % 6 === 0);
            $this->seedVaccinations($pet, $index);
            if ($pet->details()['species'] === 'perro' && $index % 2 === 0) {
                ServiceRecord::create(['subject_id' => $pet->id, 'professional_id' => $groomer->id, 'occurred_at' => $this->at(-30 - $index, '10:00'), 'type' => ServiceRecordType::Service, 'summary' => 'Baño y corte', 'data' => ['details' => 'Corte a tijera. Tolera bien el secador.']]);
            }
        }

        $luna = Subject::where('name', 'Luna')->whereRelation('contact', 'phone', '+573995550001')->firstOrFail();
        $rocky = Subject::where('name', 'Rocky')->whereRelation('contact', 'phone', '+573995550002')->firstOrFail();
        ClinicalRecord::create(['subject_id' => $rocky->id, 'author_user_id' => $vets[0]->id, 'occurred_at' => $this->at(-1, '16:00'), 'reason_for_visit' => 'Control de peso', 'anamnesis' => 'Borrador sin firmar.']);

        $general = Professional::where('specialty', 'Medicina general')->firstOrFail();
        $this->bookFirstGap($luna, $general, 'Vacunación', 4);
        $this->bookFirstGap($rocky, $general, 'Consulta general', 6);

        app(RecordShareService::class)->request($luna, $luna->contact, [
            'recipient_name' => 'Clínica Receptora de Ejemplo',
            'recipient_email' => 'recepcion@clinica-receptora.example.com',
            'scope' => 'full',
            'evidence' => 'Sí, autorizo que envíen la historia clínica completa de Luna a la Clínica Receptora de Ejemplo.',
        ], ShareChannel::Whatsapp);

        $this->handoff('+573995550002', 'complaint', 'Quiere que revisen un cobro de la última visita de Rocky. No se le dio información de pagos.', HandoffStatus::Open);
        $this->handoff('+573995551003', 'user_request', 'Pidió hablar con una persona sobre un servicio de guardería que no ofrecemos.', HandoffStatus::Resolved);
    }

    /** @param array{reason: string, anamnesis: string, diagnosis: string, plan: string, prescriptions: list<array<string, string>>} $case */
    private function seedClinicalRecord(Subject $pet, User $vet, array $case, int $day, bool $withAddendum): void
    {
        $occurredAt = $this->at($day, '10:00');
        $record = ClinicalRecord::create([
            'subject_id' => $pet->id,
            'author_user_id' => $vet->id,
            'occurred_at' => $occurredAt,
            'reason_for_visit' => $case['reason'],
            'anamnesis' => $case['anamnesis'],
            'physical_exam' => ['weight_kg' => (string) $this->faker->randomFloat(1, 3, 32), 'temperature_c' => (string) $this->faker->randomFloat(1, 38, 39), 'mucous_membranes' => 'Rosadas'],
            'diagnosis' => $case['diagnosis'],
            'treatment_plan' => $case['plan'],
            'prescriptions' => $case['prescriptions'],
            'signed_at' => $occurredAt->addMinutes(40),
        ]);
        if ($withAddendum) {
            ClinicalRecordAddendum::create(['clinical_record_id' => $record->id, 'author_user_id' => $vet->id, 'content' => 'Adenda de ejemplo: se corrige el peso, que se tomó con el collar puesto.']);
        }
    }

    private function seedVaccinations(Subject $pet, int $index): void
    {
        $vaccines = $pet->details()['species'] === 'perro' ? ['Rabia', 'Séxtuple canina'] : ['Rabia', 'Triple felina'];
        foreach ($vaccines as $offset => $vaccine) {
            $due = $this->at(($index * 11 + $offset * 40) % 300 - 15);
            Vaccination::create(['subject_id' => $pet->id, 'professional_id' => Professional::where('specialty', 'Medicina general')->value('id'), 'vaccine_name' => $vaccine, 'applied_at' => $due->subYear(), 'next_due_at' => $due, 'lot' => 'DEMO-'.$this->faker->numerify('####')]);
            if ($due->diffInDays($this->at(45), false) > 0) {
                Reminder::create(['subject_id' => $pet->id, 'due_date' => $due, 'type' => 'vaccination', 'description' => "Refuerzo de {$vaccine}", 'status' => ReminderStatus::Pending]);
            }
        }
        if ($index % 4 === 0) {
            Reminder::create(['subject_id' => $pet->id, 'due_date' => $this->at(10 + $index), 'type' => 'deworming', 'description' => 'Desparasitación trimestral', 'status' => ReminderStatus::Pending]);
        }
    }
}
