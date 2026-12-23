<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { request, type User } from '../../api'
import { localDateKey, summarizeAppointments, type AppointmentStatus, type DashboardAppointment } from './homeDashboard'

const props = defineProps<{ user: User }>()
const emit = defineEmits<{ 'session-expired': [] }>()
const now = ref(new Date())
const dateKey = computed(() => localDateKey(now.value))
const dateLabel = computed(() => {
  const label = now.value.toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' })
  return label.charAt(0).toUpperCase() + label.slice(1)
})
const appointments = ref<DashboardAppointment[]>([])
const loading = ref(true)
const error = ref('')
const summary = computed(() => summarizeAppointments(appointments.value, now.value))
const statusLabels: Record<AppointmentStatus, string> = {
  pending: 'Pendente', confirmed: 'Confirmado', in_progress: 'Em atendimento', completed: 'Concluído', cancelled: 'Cancelado',
}
let requestId = 0
let clock: ReturnType<typeof setInterval> | undefined

async function loadAppointments() {
  const id = ++requestId
  loading.value = true
  error.value = ''
  try {
    const query = new URLSearchParams({ date: dateKey.value, scope: props.user.role === 'therapist' ? 'mine' : 'all' })
    const response = await request(`/api/appointments?${query}`)
    if (id !== requestId) return
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error('Não foi possível carregar o resumo da agenda.')
    const data: { appointments: DashboardAppointment[] } = await response.json()
    if (id === requestId) appointments.value = data.appointments
  } catch (cause) {
    if (id === requestId) error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar o resumo da agenda.'
  } finally {
    if (id === requestId) loading.value = false
  }
}

watch(dateKey, () => { void loadAppointments() })
onMounted(() => {
  void loadAppointments()
  clock = setInterval(() => { now.value = new Date() }, 60_000)
})
onUnmounted(() => {
  requestId++
  clearInterval(clock)
})
</script>

<template>
  <div class="section-heading home-heading">
    <div>
      <span class="section-label">VISÃO GERAL</span>
      <h2>Olá, {{ user.name }}<span class="heading-dot">.</span></h2>
      <p class="subtitle">Acompanhe o dia e acesse rapidamente o que você precisa.</p>
    </div>
    <RouterLink to="/agendamentos/novo" class="action-button">+ Novo agendamento</RouterLink>
  </div>

  <section class="dashboard" aria-labelledby="dashboard-title">
    <div class="dashboard-heading">
      <div>
        <span class="section-label">SUA AGENDA</span>
        <h3 id="dashboard-title">Resumo de hoje</h3>
        <p>{{ dateLabel }} · {{ user.role === 'master' ? 'Compromissos visíveis para você' : 'Seus compromissos' }}</p>
      </div>
      <button type="button" class="refresh-button" :disabled="loading" @click="loadAppointments">↻ Atualizar</button>
    </div>

    <p v-if="loading" class="dashboard-message" role="status">Carregando o resumo da agenda...</p>
    <div v-else-if="error" class="dashboard-message">
      <p class="error" role="alert">{{ error }}</p>
      <button type="button" class="text-button retry-button" @click="loadAppointments">Tentar novamente</button>
    </div>
    <template v-else>
      <div class="stats-grid">
        <div class="stat-card stat-total"><span>Compromissos</span><strong>{{ summary.total }}</strong><small>Sem cancelados</small></div>
        <div class="stat-card"><span>Pendentes</span><strong>{{ summary.pending }}</strong><small>Aguardando confirmação</small></div>
        <div class="stat-card"><span>Confirmados</span><strong>{{ summary.confirmed }}</strong><small>Na agenda de hoje</small></div>
        <div class="stat-card"><span>Em atendimento</span><strong>{{ summary.inProgress }}</strong><small>Em andamento</small></div>
        <div class="stat-card"><span>Concluídos</span><strong>{{ summary.completed }}</strong><small>Situação concluída</small></div>
      </div>
      <div class="upcoming">
        <div class="upcoming-heading">
          <div><h4>Próximos compromissos</h4><p>Em andamento ou ainda previstos para hoje.</p></div>
          <RouterLink to="/agendamentos" class="dashboard-link">Ver agenda <span aria-hidden="true">→</span></RouterLink>
        </div>
        <div v-if="summary.upcoming.length" class="appointment-list">
          <article v-for="appointment in summary.upcoming.slice(0, 5)" :key="appointment.uid" class="appointment-row">
            <div class="appointment-time"><strong>{{ appointment.starts_at.slice(11, 16) }}</strong><span>até {{ appointment.ends_at.slice(11, 16) }}</span></div>
            <div class="appointment-details">
              <strong>{{ appointment.appointment_type === 'event' ? appointment.event_title || 'Evento' : appointment.patient?.name || 'Atendimento' }}</strong>
              <span>{{ appointment.appointment_type === 'event' ? 'Evento' : [appointment.service?.name, appointment.therapist?.name].filter(Boolean).join(' · ') || 'Atendimento' }}</span>
            </div>
            <span class="appointment-status" :class="`status-${appointment.status}`">{{ statusLabels[appointment.status] }}</span>
          </article>
        </div>
        <p v-else class="empty-agenda">Nenhum compromisso em andamento ou previsto para o restante do dia.</p>
        <p v-if="summary.upcoming.length > 5" class="more-appointments">E mais {{ summary.upcoming.length - 5 }} compromisso(s) na agenda.</p>
      </div>
    </template>
  </section>

  <section class="quick-access" aria-labelledby="quick-access-title">
    <div class="quick-heading"><h3 id="quick-access-title">Acesso rápido</h3><p>Os caminhos mais usados, em um só lugar.</p></div>
    <div class="quick-grid">
      <RouterLink to="/agendamentos" class="quick-link"><span class="quick-icon" aria-hidden="true">▤</span><span><strong>Agenda</strong><small>Consulte seus compromissos</small></span><span class="arrow" aria-hidden="true">→</span></RouterLink>
      <RouterLink to="/agendamentos/novo" class="quick-link"><span class="quick-icon" aria-hidden="true">＋</span><span><strong>Novo agendamento</strong><small>Organize um atendimento ou evento</small></span><span class="arrow" aria-hidden="true">→</span></RouterLink>
      <RouterLink v-if="user.role === 'master'" to="/pacientes" class="quick-link"><span class="quick-icon" aria-hidden="true">♧</span><span><strong>Pacientes</strong><small>Acesse os cadastros</small></span><span class="arrow" aria-hidden="true">→</span></RouterLink>
      <RouterLink v-else to="/consultorio" class="quick-link"><span class="quick-icon" aria-hidden="true">◷</span><span><strong>Consultório</strong><small>Acesse seus atendimentos</small></span><span class="arrow" aria-hidden="true">→</span></RouterLink>
    </div>
  </section>
</template>

<style scoped>
.home-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 20px; }
.home-heading .action-button { flex-shrink: 0; }
.dashboard { margin-top: 34px; padding: 26px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 16px; background: #fff; }
.dashboard-heading, .upcoming-heading { display: flex; align-items: center; justify-content: space-between; gap: 16px; }
.dashboard-heading h3, .quick-heading h3 { margin: 8px 0 5px; color: var(--tenant-ink, #294a38); font-size: 18px; }
.dashboard-heading p, .quick-heading p, .upcoming-heading p { margin: 0; color: var(--tenant-muted, #718379); font-size: 12px; line-height: 1.5; }
.refresh-button { flex-shrink: 0; padding: 9px 12px; border: 1px solid var(--tenant-border, #dce5de); border-radius: 8px; background: #fff; color: var(--tenant-ink, #285d43); font-size: 12px; font-weight: 650; }
.refresh-button:disabled { opacity: .6; cursor: wait; }
.dashboard-message { padding: 30px 0 6px; color: var(--tenant-muted, #718379); font-size: 13px; }
.dashboard-message .error { margin: 0; }
.retry-button { margin-top: 10px; }
.stats-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; margin-top: 24px; }
.stat-card { display: flex; flex-direction: column; min-width: 0; min-height: 130px; padding: 16px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 11px; }
.stat-total { background: var(--tenant-surface, #edf5ef); }
.stat-card span { color: var(--tenant-ink, #385044); font-size: 12px; font-weight: 650; }
.stat-card strong { margin: 10px 0 5px; color: var(--tenant-ink, #285d43); font-size: 27px; line-height: 1; }
.stat-card small { margin-top: auto; color: var(--tenant-muted, #718379); font-size: 10px; line-height: 1.4; }
.upcoming { margin-top: 30px; }
.upcoming-heading h4 { margin: 0 0 4px; color: var(--tenant-ink, #294a38); font-size: 14px; }
.dashboard-link { flex-shrink: 0; color: var(--tenant-ink, #285d43); text-decoration: none; font-size: 12px; font-weight: 700; }
.dashboard-link:hover { text-decoration: underline; }
.appointment-list { margin-top: 14px; border-top: 1px solid var(--tenant-border, #e5ece6); }
.appointment-row { display: flex; align-items: center; gap: 16px; padding: 14px 0; border-bottom: 1px solid var(--tenant-border, #e5ece6); }
.appointment-time { display: grid; flex: 0 0 64px; gap: 4px; color: var(--tenant-ink, #285d43); font-size: 13px; }
.appointment-time span, .appointment-details span { color: var(--tenant-muted, #718379); font-size: 11px; }
.appointment-details { display: grid; flex: 1; min-width: 0; gap: 4px; }
.appointment-details strong { color: var(--tenant-ink, #294a38); font-size: 13px; overflow-wrap: anywhere; }
.appointment-details span { overflow-wrap: anywhere; }
.appointment-status { flex-shrink: 0; padding: 5px 8px; border-radius: 20px; background: var(--tenant-surface, #edf5ef); color: var(--tenant-ink, #285d43); font-size: 10px; font-weight: 700; }
.status-pending { background: #fff5e3; color: #806020; }
.empty-agenda, .more-appointments { margin: 16px 0 0; color: var(--tenant-muted, #718379); font-size: 12px; line-height: 1.6; }
.empty-agenda { padding: 24px; border: 1px dashed var(--tenant-border, #dce5de); border-radius: 10px; text-align: center; }
.quick-access { margin-top: 34px; }
.quick-heading h3 { margin-top: 0; }
.quick-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-top: 16px; }
.quick-link { display: flex; align-items: center; gap: 12px; min-width: 0; padding: 16px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 11px; background: #fff; text-decoration: none; }
.quick-link:hover { border-color: var(--tenant-ink, #85a58f); }
.quick-link:focus-visible, .dashboard-link:focus-visible { outline: 3px solid var(--tenant-ink, #94b9a0); outline-offset: 3px; }
.quick-icon { display: grid; flex-shrink: 0; place-items: center; width: 40px; height: 40px; border-radius: 11px; background: var(--tenant-surface, #edf5ef); color: var(--tenant-ink, #285d43); font-size: 21px; }
.quick-link > span:nth-child(2) { display: grid; min-width: 0; gap: 4px; }
.quick-link strong { color: var(--tenant-ink, #294a38); font-size: 12px; }
.quick-link small { color: var(--tenant-muted, #718379); font-size: 11px; line-height: 1.4; }
.arrow { margin-left: auto; color: var(--tenant-ink, #285d43); }
@media (max-width: 1000px) {
  .stats-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
@media (max-width: 760px) {
  .home-heading { align-items: flex-start; flex-direction: column; }
  .quick-grid { grid-template-columns: 1fr; }
}
@media (max-width: 500px) {
  .dashboard { padding: 20px 16px; }
  .stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .dashboard-heading, .upcoming-heading { align-items: flex-start; }
  .appointment-row { flex-wrap: wrap; gap: 8px 12px; }
  .appointment-status { margin-left: 76px; }
}
</style>
