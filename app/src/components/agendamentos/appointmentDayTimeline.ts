export function groupAppointmentsByHour<T extends { starts_at: string }>(appointments: T[]): T[][] {
  const hours: T[][] = Array.from({ length: 24 }, () => [])
  for (const appointment of appointments) {
    const hour = Number(appointment.starts_at.slice(11, 13))
    hours[hour]?.push(appointment)
  }
  for (const hour of hours) hour.sort((a, b) => a.starts_at.localeCompare(b.starts_at))
  return hours
}
