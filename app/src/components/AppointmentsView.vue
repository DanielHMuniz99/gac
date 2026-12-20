<script setup lang="ts">
import { computed, ref } from 'vue'
import MonthCalendar from './MonthCalendar.vue'

defineEmits<{ 'session-expired': [] }>()

const views = [
  { id: 'agenda', label: 'Agenda' },
  { id: 'report', label: 'Relatório total' },
  { id: 'mine', label: 'Meus agendamentos' },
  { id: 'trash', label: 'Lixeira' },
] as const
type View = typeof views[number]['id']

const view = ref<View>('agenda')
const selected = ref(new Date())
const selectedLabel = computed(() => {
  const label = selected.value.toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' })
  return label.charAt(0).toUpperCase() + label.slice(1)
})
</script>

<template>
  <div class="section-heading heading-row">
    <div>
      <span class="section-label">OPERAÇÃO DA AGENDA</span>
      <h2>Agendamentos<span class="heading-dot">.</span></h2>
      <p class="subtitle">Visualize compromissos e acompanhe o fluxo dos atendimentos.</p>
    </div>
    <div class="appointment-actions">
      <button type="button" class="secondary-button" disabled>Fechar agenda</button>
      <button type="button" class="secondary-button" disabled>Bloqueios</button>
      <RouterLink to="/agendamentos/novo" class="action-button">+ Novo agendamento</RouterLink>
      <button type="button" class="secondary-button" disabled>Importar agenda</button>
    </div>
  </div>

  <nav class="appointment-views" aria-label="Visualizações de agendamentos">
    <button
      v-for="item in views"
      :key="item.id"
      type="button"
      :class="view === item.id ? 'action-button' : 'secondary-button'"
      :aria-current="view === item.id ? 'page' : undefined"
      @click="view = item.id"
    >{{ item.label }}</button>
  </nav>

  <section class="content-card appointment-filters">
    <details open>
      <summary>Filtros da agenda <span>Abrir / recolher</span></summary>
      <div class="appointment-filter-content">
        <p>Os filtros estarão disponíveis após a integração com a agenda.</p>
        <fieldset disabled>
          <legend class="sr-only">Filtros ainda não disponíveis</legend>
          <div class="appointment-filter-grid">
            <label>Presença confirmada<select><option>Todos</option></select></label>
            <label>Profissionais<select><option>Todos os profissionais</option></select></label>
            <label>Especialidade<select><option>Todas</option></select></label>
            <label>Status<select><option>Todos</option></select></label>
            <label>Serviço<select><option>Todos</option></select></label>
            <label>Procedimento<select><option>Todos</option></select></label>
            <label>Convênio<select><option>Todos</option></select></label>
            <label>Tipo de atendimento<select><option>Todos</option></select></label>
            <label>Paciente<input type="search" placeholder="Buscar paciente" /></label>
            <label>Data inicial<input type="date" /></label>
            <label>Data final<input type="date" /></label>
            <label>A partir de<input type="time" /></label>
            <label>Até<input type="time" /></label>
            <label>Termo particular<select><option>Todos</option></select></label>
          </div>
          <label class="appointment-checkbox"><input type="checkbox" /> Somente profissionais com disponibilidade no período</label>
          <div class="appointment-filter-actions">
            <button type="button" class="action-button">Aplicar filtros</button>
            <button type="button" class="secondary-button">Limpar filtros</button>
            <button type="button" class="secondary-button">Salvar filtro</button>
          </div>
        </fieldset>
      </div>
    </details>
  </section>

  <section v-if="view === 'agenda' || view === 'mine'" class="appointment-calendar" :aria-label="view === 'mine' ? 'Meus agendamentos' : 'Agenda'">
    <MonthCalendar v-model="selected" />
    <aside class="day-card">
      <span class="section-label">DIA SELECIONADO</span>
      <h3>{{ selectedLabel }}</h3>
      <p class="empty-note">Os agendamentos não estão disponíveis nesta prévia.</p>
    </aside>
  </section>
  <section v-else class="content-card list-card" :aria-label="view === 'trash' ? 'Lixeira' : 'Relatório total'">
    <div class="list-heading">
      <h3>{{ view === 'trash' ? 'Lixeira' : 'Relatório total' }}</h3>
      <p>{{ view === 'trash' ? 'Agendamentos excluídos.' : 'Acompanhe todos os agendamentos.' }}</p>
    </div>
    <p class="empty-state">Os agendamentos não estão disponíveis nesta prévia.</p>
  </section>
</template>

<style scoped>
.appointment-actions, .appointment-views, .appointment-filter-actions { display: flex; flex-wrap: wrap; gap: 10px; }
.appointment-actions { justify-content: flex-end; }
.appointment-actions button:disabled, .appointment-filter-actions button:disabled { cursor: not-allowed; }
.appointment-views { margin-top: 24px; }
.appointment-filters { padding: 22px 26px; }
.appointment-filters summary { color: var(--tenant-ink, #294a38); cursor: pointer; font-weight: 650; }
.appointment-filters summary span { color: var(--tenant-muted, #718379); font-size: 12px; font-weight: 400; margin-left: 8px; }
.appointment-filter-content { margin-top: 20px; }
.appointment-filter-content fieldset { border: 0; margin: 0; padding: 0; min-width: 0; }
.appointment-filter-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-top: 20px; }
.appointment-filter-grid label { color: var(--tenant-ink, #385044); font-size: 13px; font-weight: 650; }
.appointment-filter-grid input, .appointment-filter-grid select { display: block; margin-top: 8px; }
.appointment-filter-grid :is(input, select):disabled { background: var(--tenant-surface-subtle, #f7f9f7); color: var(--tenant-muted, #718379); opacity: 1; }
.appointment-checkbox { display: flex; align-items: center; gap: 8px; margin-top: 18px; color: var(--tenant-muted, #718379); font-size: 13px; }
.appointment-checkbox input { width: auto; height: auto; }
.appointment-filter-actions { margin-top: 20px; }
.appointment-calendar { display: grid; grid-template-columns: minmax(0, 2fr) minmax(240px, 1fr); gap: 20px; align-items: start; margin-top: 30px; }
@media (max-width: 800px) {
  .appointment-actions { justify-content: flex-start; }
  .appointment-calendar { grid-template-columns: 1fr; }
}
</style>
