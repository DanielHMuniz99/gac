export type AppointmentStatus = 'pending' | 'confirmed' | 'in_progress' | 'completed' | 'cancelled'

export interface DashboardAppointment {
  uid: string
  starts_at: string
  ends_at: string
  status: AppointmentStatus
  appointment_type: 'consultation' | 'return' | 'event'
  event_title: string | null
  patient: { name: string } | null
  therapist: { name: string } | null
  service: { name: string } | null
}

export function localDateKey(date: Date): string {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

export function summarizeAppointments(appointments: DashboardAppointment[], now: Date) {
  const active = appointments.filter((appointment) => appointment.status !== 'cancelled')
  const currentMinute = `${localDateKey(now)} ${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`
  return {
    total: active.length,
    pending: active.filter((appointment) => appointment.status === 'pending').length,
    confirmed: active.filter((appointment) => appointment.status === 'confirmed').length,
    inProgress: active.filter((appointment) => appointment.status === 'in_progress').length,
    completed: active.filter((appointment) => appointment.status === 'completed').length,
    upcoming: active
      .filter((appointment) => appointment.status === 'in_progress' || ((appointment.status === 'pending' || appointment.status === 'confirmed') && appointment.ends_at > currentMinute))
      .slice()
      .sort((a, b) => a.starts_at.localeCompare(b.starts_at)),
  }
}
