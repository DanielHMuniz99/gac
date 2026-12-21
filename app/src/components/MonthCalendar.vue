<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'

const selected = defineModel<Date>({ required: true })
const props = defineProps<{ availableDates?: string[]; availabilityReady?: boolean; availabilityRequired?: boolean; disablePast?: boolean }>()
const emit = defineEmits<{ 'month-change': [range: { from: string; to: string }] }>()
const weekdays = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb']
const cursor = ref(new Date(selected.value.getFullYear(), selected.value.getMonth(), 1))
const pendingToday = ref<Date | null>(null)

const sameDay = (a: Date, b: Date) => a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate()
const dateKey = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`

function emitVisibleMonth() {
  const first = days.value[0]
  const last = days.value[days.value.length - 1]
  if (first && last) emit('month-change', { from: first.key, to: last.key })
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
  pendingToday.value = null
  cursor.value = new Date(date.getFullYear(), date.getMonth(), 1)
})
watch(cursor, emitVisibleMonth)
watch(() => props.availabilityReady, (ready) => {
  const date = pendingToday.value
  if (!ready || !date) return
  pendingToday.value = null
  if (date.getFullYear() === cursor.value.getFullYear() && date.getMonth() === cursor.value.getMonth() && props.availableDates?.includes(dateKey(date))) {
    selected.value = date
  }
})
onMounted(emitVisibleMonth)

function move(months: number) {
  pendingToday.value = null
  cursor.value = new Date(cursor.value.getFullYear(), cursor.value.getMonth() + months, 1)
}

function goToday() {
  const today = new Date()
  today.setHours(0, 0, 0, 0)
  if (!props.availabilityRequired || (props.availabilityReady && props.availableDates?.includes(dateKey(today)))) {
    pendingToday.value = null
    selected.value = today
  } else if (!props.availabilityReady || cursor.value.getFullYear() !== today.getFullYear() || cursor.value.getMonth() !== today.getMonth()) {
    pendingToday.value = today
  }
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
        :class="{ outside: d.outside, today: d.today, selected: d.selected, available: props.availabilityReady && props.availableDates?.includes(d.key), unavailable: (props.availabilityReady && !props.availableDates?.includes(d.key)) || (props.availabilityRequired && !props.availabilityReady) }"
        :aria-label="d.date.toLocaleDateString('pt-BR', { day: 'numeric', month: 'long', year: 'numeric' })"
        :aria-pressed="d.selected"
        :disabled="Boolean(props.disablePast && d.past) || (Boolean(props.availabilityRequired) && !props.availabilityReady) || (Boolean(props.availabilityReady) && !props.availableDates?.includes(d.key))"
        @click="selected = d.date"
      >{{ d.date.getDate() }}</button>
    </div>
  </section>
</template>
