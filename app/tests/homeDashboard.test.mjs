import assert from 'node:assert/strict'
import test from 'node:test'
import { localDateKey, summarizeAppointments } from '../src/components/inicio/homeDashboard.ts'

const appointment = (uid, status, starts_at, ends_at) => ({ uid, status, starts_at, ends_at })

test('resume o dia sem cancelados e mostra compromissos em andamento ou ainda não encerrados', () => {
  const appointments = [
    appointment('late', 'confirmed', '2026-12-23 16:00', '2026-12-23 17:00'),
    appointment('done', 'completed', '2026-12-23 09:00', '2026-12-23 10:00'),
    appointment('past', 'pending', '2026-12-23 10:00', '2026-12-23 11:00'),
    appointment('current', 'in_progress', '2026-12-23 11:00', '2026-12-23 12:00'),
    appointment('cancelled', 'cancelled', '2026-12-23 18:00', '2026-12-23 19:00'),
    appointment('next', 'pending', '2026-12-23 15:00', '2026-12-23 16:00'),
  ]
  const summary = summarizeAppointments(appointments, new Date(2026, 11, 23, 15, 0))
  assert.deepEqual([summary.total, summary.pending, summary.confirmed, summary.inProgress, summary.completed], [5, 2, 1, 1, 1])
  assert.deepEqual(summary.upcoming.map((item) => item.uid), ['current', 'next', 'late'])
  assert.equal(appointments[0].uid, 'late')
})

test('usa a data local e exclui compromissos encerrados no minuto atual', () => {
  const now = new Date(2027, 0, 1, 0, 0)
  assert.equal(localDateKey(now), '2027-01-01')
  assert.deepEqual(summarizeAppointments([appointment('ended', 'confirmed', '2026-12-31 23:00', '2027-01-01 00:00')], now).upcoming, [])
  assert.equal(summarizeAppointments([], now).total, 0)
})
