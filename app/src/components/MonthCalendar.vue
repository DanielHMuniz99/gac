<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'

const selected = defineModel<Date>({ required: true })
const props = defineProps<{ availableDates?: string[]; availabilityReady?: boolean; disablePast?: boolean }>()
const emit = defineEmits<{ 'month-change': [range: { from: string; to: string }] }>()
const weekdays = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb']
const cursor = ref(new Date(selected.value.getFullYear(), selected.value.getMonth(), 1))

const sameDay = (a: Date, b: Date) => a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate()
const dateKey = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`

function emitVisibleMonth() {
  const from = new Date(cursor.value.getFullYear(), cursor.value.getMonth(), 1)
  const to = new Date(cursor.value.getFullYear(), cursor.value.getMonth() + 1, 0)
  emit('month-change', { from: dateKey(from), to: dateKey(to) })
}

const title = computed(() => {
  const label = cursor.value.toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' })
  return label.charAt(0).toUpperCase() + label.slice(1)
})

const days = computed(() => {
  const year = cursor.value.getFullYear()
  const month = cursor.value.getMonth()
  const offset = new Date(year, month, 1).getDay()
  const total = Math.ceil((offset + new Date(year, month + 1, 0).getDate()) / 7) * 7
  const today = new Date()
  return Array.from({ length: total }, (_, i) => {
    const date = new Date(year, month, i - offset + 1)
    return {
      date,
      key: dateKey(date),
      outside: date.getMonth() !== month,
      past: date < new Date(today.getFullYear(), today.getMonth(), today.getDate()),
      today: sameDay(date, today),
      selected: sameDay(date, selected.value),
    }
  })
})

watch(selected, (date) => {
  cursor.value = new Date(date.getFullYear(), date.getMonth(), 1)
})
watch(cursor, emitVisibleMonth)
onMounted(emitVisibleMonth)

function move(months: number) {
  cursor.value = new Date(cursor.value.getFullYear(), cursor.value.getMonth() + months, 1)
}

function goToday() {
  const today = new Date()
  selected.value = new Date(today.getFullYear(), today.getMonth(), today.getDate())
  cursor.value = new Date(today.getFullYear(), today.getMonth(), 1)
}
</script>

<template>
  <section class="calendar-card" aria-label="Calendário">
    <header class="calendar-header">
      <strong>{{ title }}</strong>
      <div class="calendar-nav">
        <button type="button" class="icon-button" aria-label="Mês anterior" @click="move(-1)">‹</button>
        <button type="button" class="text-button" @click="goToday">Hoje</button>
        <button type="button" class="icon-button" aria-label="Próximo mês" @click="move(1)">›</button>
      </div>
    </header>
    <div class="calendar-grid">
      <span v-for="w in weekdays" :key="w" class="calendar-weekday">{{ w }}</span>
      <button
        v-for="d in days"
        :key="d.date.getTime()"
        type="button"
        class="calendar-day"
        :class="{ outside: d.outside, today: d.today, selected: d.selected, available: !d.outside && props.availableDates?.includes(d.key), unavailable: !d.outside && props.availabilityReady && !props.availableDates?.includes(d.key) }"
        :aria-label="d.date.toLocaleDateString('pt-BR', { day: 'numeric', month: 'long', year: 'numeric' })"
        :aria-pressed="d.selected"
        :disabled="Boolean(props.disablePast && d.past) || (Boolean(props.availabilityReady) && !d.outside && !props.availableDates?.includes(d.key))"
        @click="selected = d.date"
      >{{ d.date.getDate() }}</button>
    </div>
  </section>
</template>
