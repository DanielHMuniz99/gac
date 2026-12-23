export interface AppointmentTimeSlot {
  starts_at: string
  ends_at: string
}

export function timeInMinutes(time: string): number {
  const [hours = 0, minutes = 0] = time.split(':').map(Number)
  return hours * 60 + minutes
}

export function occupiedSegments(intervals: AppointmentTimeSlot[], min: number, max: number): Array<{ start: number; end: number }> {
  if (max <= min) return []
  return intervals.flatMap((interval) => {
    const start = Math.max(min, timeInMinutes(interval.starts_at))
    const end = Math.min(max, timeInMinutes(interval.ends_at))
    return start < end ? [{ start: (start - min) / (max - min) * 100, end: (end - min) / (max - min) * 100 }] : []
  })
}

export function overlapsOccupied(time: string, duration: number, intervals: AppointmentTimeSlot[]): boolean {
  const start = timeInMinutes(time)
  return intervals.some((interval) => start < timeInMinutes(interval.ends_at) && start + duration > timeInMinutes(interval.starts_at))
}

export function nearestSlot(slots: AppointmentTimeSlot[], minutes: number): AppointmentTimeSlot | undefined {
  return slots.reduce<AppointmentTimeSlot | undefined>((nearest, slot) => {
    if (!nearest || Math.abs(timeInMinutes(slot.starts_at) - minutes) < Math.abs(timeInMinutes(nearest.starts_at) - minutes)) return slot
    return nearest
  }, undefined)
}

export function moveSlot(slots: AppointmentTimeSlot[], current: string, offset: number): AppointmentTimeSlot | undefined {
  if (!slots.length) return undefined
  const index = slots.findIndex((slot) => slot.starts_at === current)
  const next = index === -1 ? 0 : Math.max(0, Math.min(slots.length - 1, index + offset))
  return slots[next]
}
