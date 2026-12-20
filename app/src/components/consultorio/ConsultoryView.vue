<script setup lang="ts">
import { computed, ref } from 'vue'
import MonthCalendar from '../MonthCalendar.vue'

const today = new Date()
const selected = ref(new Date(today.getFullYear(), today.getMonth(), today.getDate()))

const selectedLabel = computed(() => {
  const label = selected.value.toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' })
  return label.charAt(0).toUpperCase() + label.slice(1)
})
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
    <MonthCalendar v-model="selected" />
    <aside class="day-card">
      <span class="section-label">DIA SELECIONADO</span>
      <h3>{{ selectedLabel }}</h3>
      <p class="empty-note">Nenhum atendimento neste dia.</p>
      <small class="empty-note">A agenda de atendimentos estará disponível em breve.</small>
    </aside>
  </div>
</template>
