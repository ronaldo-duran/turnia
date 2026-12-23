<?php

// SPDX-License-Identifier: AGPL-3.0-only

return [
    'Vertical' => ['veterinary' => 'Veterinaria', 'beauty_salon' => 'Salón de belleza', 'other' => 'Otro'],
    'UserRole' => ['superadmin' => 'Superadministrador', 'owner' => 'Propietario', 'vet' => 'Veterinario', 'staff' => 'Personal', 'receptionist' => 'Recepción'],
    'SubjectType' => ['self' => 'Titular', 'pet' => 'Mascota', 'child' => 'Menor a cargo', 'other' => 'Otro'],
    'AppointmentStatus' => ['pending_confirmation' => 'Por confirmar', 'confirmed' => 'Confirmada', 'cancelled' => 'Cancelada', 'completed' => 'Atendida', 'no_show' => 'No asistió'],
    'AppointmentSource' => ['whatsapp' => 'WhatsApp', 'panel' => 'Panel'],
    'ServiceRecordType' => ['service' => 'Servicio', 'note' => 'Nota', 'other' => 'Otro'],
    'ReminderStatus' => ['pending' => 'Pendiente', 'sent' => 'Enviado', 'done' => 'Hecho'],
    'HandoffStatus' => ['open' => 'Abierto', 'resolved' => 'Resuelto'],
    'ShareAuthorizationStatus' => ['requested' => 'Solicitada', 'approved_by_clinic' => 'Aprobada', 'sent' => 'Enviada', 'rejected' => 'Rechazada'],
    'ShareChannel' => ['whatsapp' => 'WhatsApp', 'panel' => 'Panel'],
    'ShareScope' => ['full' => 'Historia completa', 'range' => 'Rango de fechas'],
    'ClinicalAccessAction' => ['list' => 'Listado', 'view' => 'Consulta', 'export' => 'Exportación', 'share' => 'Envío a tercero'],
];
