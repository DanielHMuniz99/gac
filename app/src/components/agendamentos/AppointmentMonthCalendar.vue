<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'

interface CalendarAppointment {
  uid: string
  starts_at: string
  appointment_type: 'consultation' | 'return' | 'event'
  event_title: string | null
  patient: { name: string } | null
}

const selected = defineModel<Date>({ required: true })
const props = defineProps<{ appointments: CalendarAppointment[]; loading: boolean }>()
const emit = defineEmits<{ 'month-change': [range: { from: string; to: string }] }>()
const weekdays = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb']
const cursor = ref(new Date(selected.value.getFullYear(), selected.value.getMonth(), 1))
const dateKey = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`

const title = computed(() => {
  const label = cursor.value.toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' })
  return label.charAt(0).toUpperCase() + label.slice(1)
})
const appointmentsByDate = computed(() => {
  const grouped = new Map<string, CalendarAppointment[]>()
  for (const appointment of props.appointments) {
    const key = appointment.starts_at.slice(0, 10)
    const items = grouped.get(key) ?? []
    items.push(appointment)
    grouped.set(key, items)
  }
  return grouped
})
const days = computed(() => {
  const year = cursor.value.getFullYear()
  const month = cursor.value.getMonth()
  const offset = new Date(year, month, 1).getDay()
  const count = Math.ceil((offset + new Date(year, month + 1, 0).getDate()) / 7) * 7
  const today = dateKey(new Date())
  const selectedKey = dateKey(selected.value)
  return Array.from({ length: count }, (_, index) => {
    const date = new Date(year, month, index - offset + 1)
    const key = dateKey(date)
    return {
      date, key,
      outside: date.getMonth() !== month,
      today: key === today,
      selected: key === selectedKey,
      appointments: appointmentsByDate.value.get(key) ?? [],
    }
  })
})

function emitRange() {
  const first = days.value[0]
  const last = days.value.at(-1)
  if (first && last) emit('month-change', { from: first.key, to: last.key })
}

watch(selected, (date) => {
  if (date.getFullYear() !== cursor.value.getFullYear() || date.getMonth() !== cursor.value.getMonth()) {
    cursor.value = new Date(date.getFullYear(), date.getMonth(), 1)
  }
})
watch(cursor, emitRange)
onMounted(emitRange)

function move(months: number) {
  cursor.value = new Date(cursor.value.getFullYear(), cursor.value.getMonth() + months, 1)
}

function goToday() {
  selected.value = new Date()
  cursor.value = new Date(selected.value.getFullYear(), selected.value.getMonth(), 1)
}

function appointmentTitle(appointment: CalendarAppointment) {
  return appointment.appointment_type === 'event' ? appointment.event_title : appointment.patient?.name
}
</script>

<template>
  <section class="month-calendar" aria-label="Calendário de agendamentos">
    <header class="month-header">
      <strong>{{ title }}</strong>
      <div class="month-nav">
        <button type="button" class="month-nav-arrow" aria-label="Mês anterior" @click="move(-1)">‹</button>
        <button type="button" class="month-today" @click="goToday">Hoje</button>
        <button type="button" class="month-nav-arrow" aria-label="Próximo mês" @click="move(1)">›</button>
      </div>
    </header>
    <p v-if="loading" class="calendar-loading" role="status">Carregando compromissos do calendário...</p>
    <div class="month-scroll">
      <div class="month-grid">
        <span v-for="weekday in weekdays" :key="weekday" class="month-weekday">{{ weekday }}</span>
        <button
          v-for="day in days"
          :key="day.key"
          type="button"
          class="month-day"
          :class="{ outside: day.outside, selected: day.selected }"
          :aria-label="`${day.date.toLocaleDateString('pt-BR', { day: 'numeric', month: 'long', year: 'numeric' })}, ${day.appointments.length} compromisso(s)`"
          :aria-pressed="day.selected"
          @click="selected = day.date"
        >
          <span class="day-number" :class="{ today: day.today }">{{ day.date.getDate() }}</span>
          <span v-for="appointment in day.appointments.slice(0, 3)" :key="appointment.uid" class="calendar-event" :title="`${appointment.starts_at.slice(11, 16)} ${appointmentTitle(appointment) ?? 'Compromisso'}`">
            {{ appointment.starts_at.slice(11, 16) }} {{ appointmentTitle(appointment) ?? 'Compromisso' }}
          </span>
          <span v-if="day.appointments.length > 3" class="more-events">+ {{ day.appointments.length - 3 }} mais</span>
        </button>
      </div>
    </div>
  </section>
</template>

<style scoped>
.month-calendar { min-width: 0; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 12px; background: #fff; overflow: hidden; }
.month-header { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 18px 20px; }
.month-header strong { color: var(--tenant-ink, #294a38); font-size: 15px; }
.month-nav { display: flex; align-items: center; gap: 8px; }
.month-nav button { border: 0; background: transparent; color: var(--tenant-ink, #285d43); font-weight: 650; }
.month-nav-arrow { width: 34px; height: 34px; border: 1px solid var(--tenant-border, #dce5de) !important; border-radius: 8px; font-size: 22px; line-height: 1; }
.month-today { padding: 8px; font-size: 12px; }
.calendar-loading { margin: 0; padding: 0 20px 12px; color: var(--tenant-muted, #718379); font-size: 12px; }
.month-scroll { overflow-x: auto; }
.month-grid { display: grid; min-width: 630px; grid-template-columns: repeat(7, minmax(0, 1fr)); border-top: 1px solid var(--tenant-border, #e5ece6); }
.month-weekday { padding: 10px 4px; color: var(--tenant-muted, #718379); text-align: center; font-size: 11px; font-weight: 700; }
.month-day { display: flex; flex-direction: column; align-items: stretch; gap: 3px; min-width: 0; min-height: 116px; padding: 6px; border: 0; border-top: 1px solid var(--tenant-border, #e5ece6); border-right: 1px solid var(--tenant-border, #e5ece6); background: #fff; color: var(--tenant-ink, #294a38); text-align: left; }
.month-day:nth-child(7n) { border-right: 0; }
.month-day:hover, .month-day.selected { background: var(--tenant-surface-subtle, #f7f9f7); }
.month-day.selected { box-shadow: inset 0 0 0 2px var(--tenant-ink, #285d43); }
.month-day:focus-visible { position: relative; z-index: 1; outline: 2px solid var(--tenant-ink, #285d43); outline-offset: -3px; }
.month-day.outside .day-number { color: var(--tenant-muted, #97a79d); }
.day-number { display: grid; align-self: center; place-items: center; width: 25px; height: 25px; border-radius: 50%; font-size: 12px; font-weight: 700; }
.day-number.today { background: var(--tenant-ink, #285d43); color: #fff !important; }
.calendar-event { display: block; min-width: 0; padding: 4px 6px; overflow: hidden; border-radius: 5px; background: var(--tenant-ink, #285d43); color: #fff; text-overflow: ellipsis; white-space: nowrap; font-size: 10px; font-weight: 650; }
.more-events { padding: 2px 6px; color: var(--tenant-ink, #285d43); font-size: 10px; font-weight: 700; }
@media (max-width: 600px) {
  .month-header { padding: 14px; }
}
</style>
