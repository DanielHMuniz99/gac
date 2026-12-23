import assert from 'node:assert/strict'
import test from 'node:test'
import { moveSlot, nearestSlot, occupiedSegments, overlapsOccupied, timeInMinutes } from '../src/components/agendamentos/appointmentTimeSlots.ts'

const slots = [
  { starts_at: '08:00', ends_at: '08:50' },
  { starts_at: '08:10', ends_at: '09:00' },
  { starts_at: '10:00', ends_at: '10:50' },
  { starts_at: '14:10', ends_at: '15:00' },
]

test('barra escolhe apenas inícios retornados, inclusive ao atravessar lacunas', () => {
  assert.equal(nearestSlot(slots, timeInMinutes('08:06'))?.starts_at, '08:10')
  assert.equal(nearestSlot(slots, timeInMinutes('09:40'))?.starts_at, '10:00')
  assert.equal(nearestSlot(slots, timeInMinutes('15:00'))?.starts_at, '14:10')
  assert.equal(nearestSlot([], 500), undefined)
})

test('teclado avança entre vagas disponíveis e respeita os limites', () => {
  assert.equal(moveSlot(slots, '08:10', 1)?.starts_at, '10:00')
  assert.equal(moveSlot(slots, '10:00', -1)?.starts_at, '08:10')
  assert.equal(moveSlot(slots, '14:10', 1)?.ends_at, '15:00')
  assert.equal(moveSlot(slots, '', 1)?.starts_at, '08:00')
  assert.equal(moveSlot(slots, '', -1)?.starts_at, '08:00')
  assert.equal(moveSlot([slots[0]], '', -1)?.starts_at, '08:00')
  assert.equal(moveSlot([], '', 1), undefined)
})

test('trechos ocupados usam a escala temporal e são limitados às extremidades da barra', () => {
  const intervals = [
    { starts_at: '07:30', ends_at: '09:00' },
    { starts_at: '10:00', ends_at: '11:00' },
    { starts_at: '12:00', ends_at: '13:00' },
  ]
  assert.deepEqual(occupiedSegments(intervals, 480, 720), [
    { start: 0, end: 25 },
    { start: 50, end: 75 },
  ])
  assert.deepEqual(occupiedSegments(intervals, 480, 480), [])
})

test('um início conflita quando sua duração se sobrepõe a um compromisso', () => {
  const occupied = [{ starts_at: '10:00', ends_at: '11:00' }]
  assert.equal(overlapsOccupied('09:10', 50, occupied), false)
  assert.equal(overlapsOccupied('09:20', 50, occupied), true)
  assert.equal(overlapsOccupied('10:30', 50, occupied), true)
  assert.equal(overlapsOccupied('11:00', 50, occupied), false)
})
