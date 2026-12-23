import assert from 'node:assert/strict'
import test from 'node:test'
import { groupAppointmentsByHour } from '../src/components/agendamentos/appointmentDayTimeline.ts'

test('agrupa por hora e ordena os compromissos sem perder horários simultâneos', () => {
  const appointments = [
    { uid: 'late', starts_at: '2026-12-10 09:50' },
    { uid: 'first', starts_at: '2026-12-10 09:00' },
    { uid: 'parallel', starts_at: '2026-12-10 09:00' },
    { uid: 'midnight', starts_at: '2026-12-10 00:15' },
    { uid: 'last', starts_at: '2026-12-10 23:30' },
  ]
  const hours = groupAppointmentsByHour(appointments)
  assert.equal(hours.length, 24)
  assert.deepEqual(hours[9].map((item) => item.uid), ['first', 'parallel', 'late'])
  assert.equal(hours[0][0].uid, 'midnight')
  assert.equal(hours[23][0].uid, 'last')
  assert.deepEqual(hours[10], [])
  assert.equal(appointments[0].uid, 'late')
})
