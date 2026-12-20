<script setup lang="ts">
import { computed, ref, watch } from 'vue'

const selected = defineModel<Date>({ required: true })
const weekdays = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb']
const cursor = ref(new Date(selected.value.getFullYear(), selected.value.getMonth(), 1))

const sameDay = (a: Date, b: Date) => a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate()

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
    return { date, outside: date.getMonth() !== month, today: sameDay(date, today), selected: sameDay(date, selected.value) }
  })
})

watch(selected, (date) => {
  cursor.value = new Date(date.getFullYear(), date.getMonth(), 1)
})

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
        :class="{ outside: d.outside, today: d.today, selected: d.selected }"
        :aria-label="d.date.toLocaleDateString('pt-BR', { day: 'numeric', month: 'long', year: 'numeric' })"
        :aria-pressed="d.selected"
        @click="selected = d.date"
      >{{ d.date.getDate() }}</button>
    </div>
  </section>
</template>
