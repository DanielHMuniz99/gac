<script setup lang="ts">
import { computed, ref } from 'vue'

const weekdays = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb']
const today = new Date()
const cursor = ref(new Date(today.getFullYear(), today.getMonth(), 1))
const selected = ref(new Date(today.getFullYear(), today.getMonth(), today.getDate()))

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
  return Array.from({ length: total }, (_, i) => {
    const date = new Date(year, month, i - offset + 1)
    return { date, outside: date.getMonth() !== month, today: sameDay(date, today), selected: sameDay(date, selected.value) }
  })
})

const selectedLabel = computed(() => {
  const label = selected.value.toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' })
  return label.charAt(0).toUpperCase() + label.slice(1)
})

function move(months: number) {
  cursor.value = new Date(cursor.value.getFullYear(), cursor.value.getMonth() + months, 1)
}

function goToday() {
  cursor.value = new Date(today.getFullYear(), today.getMonth(), 1)
  selected.value = new Date(today.getFullYear(), today.getMonth(), today.getDate())
}

function select(date: Date) {
  selected.value = date
  if (date.getMonth() !== cursor.value.getMonth()) cursor.value = new Date(date.getFullYear(), date.getMonth(), 1)
}
</script>

<template>
  <div class="section-heading heading-row">
    <div>
    <span class="section-label">CONSULTÓRIO</span>
    <h2>Meus atendimentos<span class="heading-dot">.</span></h2>
    <p class="subtitle">Acompanhe sua agenda e os atendimentos do dia.</p>
    </div>
    <RouterLink to="/consultorio/iniciar" class="action-button">+ Iniciar atendimento</RouterLink>
  </div>
  <div class="consultory">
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
          :key="d.date.toISOString()"
          type="button"
          class="calendar-day"
          :class="{ outside: d.outside, today: d.today, selected: d.selected }"
          :aria-pressed="d.selected"
          @click="select(d.date)"
        >{{ d.date.getDate() }}</button>
      </div>
    </section>
    <aside class="day-card">
      <span class="section-label">DIA SELECIONADO</span>
      <h3>{{ selectedLabel }}</h3>
      <p class="empty-note">Nenhum atendimento neste dia.</p>
      <small class="empty-note">A agenda de atendimentos estará disponível em breve.</small>
    </aside>
  </div>
</template>
