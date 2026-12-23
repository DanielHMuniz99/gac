<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { getCsrfToken, request } from '../../api'

const emit = defineEmits<{ 'session-expired': [] }>()
type AppointmentStatus = 'pending' | 'confirmed' | 'in_progress' | 'completed' | 'cancelled'
interface Patient {
  uid: string
  name: string
  birth_date: string
  guardian_name: string | null
  phone: string | null
  email: string | null
  is_active: boolean
  created_at: string
}
interface PatientAppointment {
  uid: string
  starts_at: string
  ends_at: string
  status: AppointmentStatus
  appointment_type: 'consultation' | 'return' | 'event'
  therapist: { uid: string; name: string } | null
  service: { uid: string; name: string } | null
  insurance: { uid: string; name: string } | null
  room: { uid: string; name: string } | null
}
interface AppointmentSummary { upcoming: number; completed: number; cancelled: number }

const route = useRoute()
const patient = ref<Patient | null>(null)
const upcoming = ref<PatientAppointment[]>([])
const recent = ref<PatientAppointment[]>([])
const summary = ref<AppointmentSummary>({ upcoming: 0, completed: 0, cancelled: 0 })
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const success = ref('')
const statusLabels: Record<AppointmentStatus, string> = {
  pending: 'Pendente', confirmed: 'Confirmado', in_progress: 'Em atendimento', completed: 'Concluído', cancelled: 'Cancelado',
}

const initials = computed(() => (patient.value?.name ?? '').split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase())
const age = computed(() => {
  if (!patient.value) return ''
  const birthDate = parseBirthDate(patient.value.birth_date)
  if (Number.isNaN(birthDate.getTime())) return ''
  const today = new Date()
  let years = today.getFullYear() - birthDate.getFullYear()
  const beforeBirthday = today.getMonth() < birthDate.getMonth() || (today.getMonth() === birthDate.getMonth() && today.getDate() < birthDate.getDate())
  if (beforeBirthday) years -= 1
  return `${years} ${years === 1 ? 'ano' : 'anos'}`
})

function formatDate(value: string) {
  return new Date(value).toLocaleDateString('pt-BR', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }).replace('.', '')
}
function parseBirthDate(value: string) {
  const datePart = value?.slice(0, 10) ?? ''
  return new Date(`${datePart}T00:00:00`)
}
function formatBirthDate(value: string) {
  const date = parseBirthDate(value)
  return Number.isNaN(date.getTime()) ? 'Não informado' : date.toLocaleDateString('pt-BR')
}
function formatTime(value: string) {
  return new Date(value).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })
}
function formatCreatedAt(value: string) {
  return new Date(value).toLocaleDateString('pt-BR', { day: '2-digit', month: 'long', year: 'numeric' })
}

async function load(uid: string) {
  loading.value = true
  error.value = ''
  patient.value = null
  try {
    const response = await request(`/api/patients/${uid}`)
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(response.status === 404 ? 'Paciente não encontrado.' : 'Não foi possível carregar os dados do paciente.')
    const data = await response.json()
    patient.value = data.patient
    upcoming.value = data.appointments.upcoming
    recent.value = data.appointments.recent
    summary.value = data.appointments.summary
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar o paciente.'
  } finally { loading.value = false }
}

async function reactivate() {
  if (!patient.value) return
  busy.value = true
  error.value = ''
  success.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request(`/api/patients/${patient.value.uid}/reactivate`, { method: 'POST', headers: { 'X-CSRF-TOKEN': token } })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Não foi possível reativar o paciente.')
    patient.value = data.patient
    success.value = 'Paciente reativado. Ele já pode receber novos agendamentos.'
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível reativar o paciente.'
  } finally { busy.value = false }
}

watch(() => route.params.uid, (uid) => { if (typeof uid === 'string') load(uid) }, { immediate: true })
</script>

<template>
  <header class="section-heading patient-page-heading">
    <div class="patient-page-title">
      <span class="section-label">PACIENTES / PERFIL</span>
      <h2>{{ patient?.name ?? 'Paciente' }}<span class="heading-dot">.</span></h2>
      <p class="subtitle">Dados cadastrais e acompanhamento na agenda.</p>
    </div>
    <div class="patient-page-actions">
      <RouterLink to="/agendamentos" class="secondary-button">Ver agenda</RouterLink>
      <RouterLink to="/pacientes" class="secondary-button">← Pacientes</RouterLink>
    </div>
  </header>

  <p v-if="loading" class="empty-state" role="status">Carregando perfil e atendimentos...</p>
  <p v-else-if="error && !patient" class="error notice-error" role="alert">{{ error }}</p>
  <template v-else-if="patient">
    <p v-if="error" class="error notice-error" role="alert">{{ error }}</p>
    <p v-if="success" class="notice notice-success" role="status">{{ success }}</p>

    <section class="patient-summary-grid" aria-label="Resumo dos atendimentos">
      <article class="patient-summary-card summary-upcoming">
        <span class="summary-icon" aria-hidden="true">◷</span>
        <div><span>PRÓXIMOS</span><strong>{{ summary.upcoming }}</strong><small>agendamentos futuros</small></div>
      </article>
      <article class="patient-summary-card summary-completed">
        <span class="summary-icon" aria-hidden="true">✓</span>
        <div><span>REALIZADOS</span><strong>{{ summary.completed }}</strong><small>atendimentos concluídos</small></div>
      </article>
      <article class="patient-summary-card summary-cancelled">
        <span class="summary-icon" aria-hidden="true">↗</span>
        <div><span>CANCELADOS</span><strong>{{ summary.cancelled }}</strong><small>registros na agenda</small></div>
      </article>
    </section>

    <div class="patient-profile-layout">
      <section class="content-card patient-profile-card">
        <div class="patient-profile-identity">
          <span class="patient-avatar" aria-hidden="true">{{ initials }}</span>
          <div><span class="section-label">DADOS CADASTRAIS</span><h3>{{ patient.name }}</h3><p>{{ age }}<template v-if="patient.birth_date"> · Nascimento em {{ formatBirthDate(patient.birth_date) }}</template></p></div>
          <span class="patient-state" :class="patient.is_active ? 'patient-active' : 'patient-inactive'">{{ patient.is_active ? 'Ativo' : 'Inativo' }}</span>
        </div>
        <div class="patient-info-grid">
          <div><span>Responsável</span><strong>{{ patient.guardian_name || 'Não informado' }}</strong></div>
          <div><span>Telefone</span><strong>{{ patient.phone || 'Não informado' }}</strong><a v-if="patient.phone" :href="`tel:${patient.phone}`">Ligar para paciente</a></div>
          <div><span>E-mail</span><strong>{{ patient.email || 'Não informado' }}</strong><a v-if="patient.email" :href="`mailto:${patient.email}`">Enviar e-mail</a></div>
          <div><span>Cadastro realizado</span><strong>{{ formatCreatedAt(patient.created_at) }}</strong></div>
        </div>
        <div v-if="!patient.is_active" class="patient-reactivate-row">
          <p>O cadastro está inativo e não pode receber novos agendamentos.</p>
          <button type="button" class="action-button" :disabled="busy" @click="reactivate">{{ busy ? 'Reativando...' : 'Reativar paciente' }}</button>
        </div>
      </section>

      <aside class="content-card patient-care-card">
        <span class="section-label">ACOMPANHAMENTO</span>
        <h3>Agenda do paciente</h3>
        <p>Visualize os próximos horários e o histórico recente de atendimentos.</p>
        <RouterLink to="/agendamentos" class="patient-agenda-link">Abrir agenda <span aria-hidden="true">→</span></RouterLink>
      </aside>
    </div>

    <section class="content-card patient-appointments-card">
      <div class="patient-section-heading">
        <div><span class="section-label">AGENDA</span><h3>Próximos atendimentos</h3><p>Agendamentos futuros vinculados a este paciente.</p></div>
        <span class="appointment-count">{{ summary.upcoming }} {{ summary.upcoming === 1 ? 'agendamento' : 'agendamentos' }}</span>
      </div>
      <div v-if="upcoming.length" class="patient-appointment-list">
        <article v-for="appointment in upcoming" :key="appointment.uid" class="patient-appointment-row">
          <div class="appointment-date-block"><strong>{{ formatDate(appointment.starts_at) }}</strong><span>{{ formatTime(appointment.starts_at) }}–{{ formatTime(appointment.ends_at) }}</span></div>
          <div class="appointment-description"><strong>{{ appointment.service?.name || 'Atendimento' }}<template v-if="appointment.appointment_type === 'return'"> · Retorno</template></strong><span v-if="appointment.therapist">Profissional: {{ appointment.therapist.name }}</span><span v-if="appointment.insurance">Convênio: {{ appointment.insurance.name }}</span><span v-if="appointment.room">{{ appointment.room.name }} · sala reservada</span></div>
          <span class="appointment-pill" :class="`appointment-${appointment.status}`">{{ statusLabels[appointment.status] }}</span>
        </article>
      </div>
      <div v-else class="patient-empty-appointments"><span aria-hidden="true">◷</span><strong>Nenhum atendimento futuro</strong><p>Os próximos agendamentos deste paciente aparecerão aqui.</p></div>
    </section>

    <section class="content-card patient-appointments-card patient-history-card">
      <div class="patient-section-heading">
        <div><span class="section-label">HISTÓRICO</span><h3>Atendimentos recentes</h3><p>Últimos registros e atendimentos concluídos ou cancelados.</p></div>
        <RouterLink to="/agendamentos" class="history-link">Ver agenda completa →</RouterLink>
      </div>
      <div v-if="recent.length" class="patient-appointment-list">
        <article v-for="appointment in recent" :key="appointment.uid" class="patient-appointment-row">
          <div class="appointment-date-block"><strong>{{ formatDate(appointment.starts_at) }}</strong><span>{{ formatTime(appointment.starts_at) }}–{{ formatTime(appointment.ends_at) }}</span></div>
          <div class="appointment-description"><strong>{{ appointment.service?.name || 'Atendimento' }}<template v-if="appointment.appointment_type === 'return'"> · Retorno</template></strong><span v-if="appointment.therapist">Profissional: {{ appointment.therapist.name }}</span><span v-if="appointment.insurance">Convênio: {{ appointment.insurance.name }}</span><span v-if="appointment.room">{{ appointment.room.name }} · sala utilizada</span></div>
          <span class="appointment-pill" :class="`appointment-${appointment.status}`">{{ statusLabels[appointment.status] }}</span>
        </article>
      </div>
      <div v-else class="patient-empty-appointments"><span aria-hidden="true">▤</span><strong>Sem histórico de atendimentos</strong><p>Os atendimentos anteriores aparecerão aqui.</p></div>
    </section>
  </template>
</template>

<style>
.patient-page-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 24px; margin-bottom: 24px; }
.patient-page-title h2 { margin-top: 6px; }
.patient-page-actions { display: flex; flex-wrap: wrap; gap: 9px; }
.patient-summary-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; margin-bottom: 16px; }
.patient-summary-card { display: flex; align-items: center; gap: 13px; min-height: 104px; padding: 18px; border: 1px solid var(--tenant-border, #e3ebe5); border-radius: 12px; background: #fff; }
.summary-icon { display: grid; flex: 0 0 auto; place-items: center; width: 42px; height: 42px; border-radius: 13px; background: var(--tenant-surface, #edf5ef); color: var(--tenant-ink, #285d43); font-size: 20px; }
.summary-completed .summary-icon { background: #edf3f6; color: #4e6978; }
.summary-cancelled .summary-icon { background: #f7efee; color: #98635a; }
.patient-summary-card div { display: grid; gap: 2px; }
.patient-summary-card div > span { color: var(--tenant-muted, #718379); font-size: 9px; font-weight: 750; letter-spacing: 1px; }
.patient-summary-card strong { color: var(--tenant-ink, #233832); font-family: Georgia, serif; font-size: 26px; font-weight: 500; line-height: 1.15; }
.patient-summary-card small { color: var(--tenant-muted, #718379); font-size: 11px; }
.patient-profile-layout { display: grid; grid-template-columns: minmax(0, 1.8fr) minmax(220px, .8fr); gap: 14px; margin-bottom: 16px; }
.patient-profile-card, .patient-care-card, .patient-appointments-card { min-width: 0; padding: 22px; }
.patient-profile-identity { display: flex; align-items: center; gap: 13px; padding-bottom: 20px; border-bottom: 1px solid var(--tenant-border, #e5ece6); }
.patient-avatar { display: grid; flex: 0 0 auto; place-items: center; width: 52px; height: 52px; border-radius: 16px; background: var(--tenant-surface, #edf5ef); color: var(--tenant-ink, #285d43); font-family: Georgia, serif; font-size: 17px; }
.patient-profile-identity > div { min-width: 0; }
.patient-profile-identity h3, .patient-care-card h3, .patient-section-heading h3 { margin: 4px 0; color: var(--tenant-ink, #294a38); font-size: 16px; }
.patient-profile-identity p { margin: 0; color: var(--tenant-muted, #718379); font-size: 12px; }
.patient-state { flex: 0 0 auto; margin-left: auto; padding: 6px 10px; border-radius: 18px; font-size: 10px; font-weight: 700; }
.patient-active { background: #eaf5ec; color: #356d49; }
.patient-inactive { background: #f5eeee; color: #915454; }
.patient-info-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px 20px; padding-top: 20px; }
.patient-info-grid > div { display: grid; gap: 5px; min-width: 0; }
.patient-info-grid span { color: var(--tenant-muted, #718379); font-size: 11px; }
.patient-info-grid strong { color: var(--tenant-ink, #233832); font-size: 13px; overflow-wrap: anywhere; }
.patient-info-grid a, .patient-agenda-link, .history-link { color: var(--tenant-ink, #285d43); font-size: 11px; font-weight: 700; text-decoration: none; }
.patient-info-grid a { width: fit-content; }
.patient-reactivate-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--tenant-border, #e5ece6); }
.patient-reactivate-row p, .patient-care-card p { margin: 0; color: var(--tenant-muted, #718379); font-size: 12px; line-height: 1.55; }
.patient-care-card { display: flex; flex-direction: column; align-items: flex-start; background: var(--tenant-surface-subtle, #fafcfa); }
.patient-care-card h3 { margin-top: 8px; }
.patient-agenda-link { display: flex; align-items: center; gap: 7px; margin-top: auto; padding-top: 20px; }
.patient-section-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 14px; margin-bottom: 14px; }
.patient-section-heading h3 { margin-top: 5px; }
.patient-section-heading p { margin: 0; color: var(--tenant-muted, #718379); font-size: 11px; line-height: 1.5; }
.appointment-count { flex: 0 0 auto; padding: 6px 9px; border-radius: 18px; background: var(--tenant-surface, #edf5ef); color: var(--tenant-ink, #285d43); font-size: 10px; font-weight: 700; }
.patient-appointment-list { display: grid; }
.patient-appointment-row { display: grid; grid-template-columns: 140px minmax(0, 1fr) auto; align-items: center; gap: 16px; padding: 14px 2px; border-top: 1px solid var(--tenant-border, #e8eee9); }
.appointment-date-block, .appointment-description { display: grid; min-width: 0; gap: 4px; }
.appointment-date-block strong, .appointment-description strong { color: var(--tenant-ink, #294a38); font-size: 12px; }
.appointment-date-block span, .appointment-description span { color: var(--tenant-muted, #718379); font-size: 11px; }
.appointment-pill { justify-self: end; padding: 6px 9px; border-radius: 15px; background: #f4f2e9; color: #786b37; font-size: 10px; font-weight: 700; white-space: nowrap; }
.appointment-confirmed { background: #edf5ef; color: #356d49; }
.appointment-in_progress { background: #edf3f6; color: #4e6978; }
.appointment-completed { background: #edf0f4; color: #526179; }
.appointment-cancelled { background: #f5eeee; color: #915454; }
.patient-empty-appointments { display: grid; justify-items: center; gap: 6px; padding: 28px 12px 20px; border-top: 1px solid var(--tenant-border, #e8eee9); text-align: center; }
.patient-empty-appointments > span { display: grid; place-items: center; width: 38px; height: 38px; margin-bottom: 3px; border-radius: 12px; background: var(--tenant-surface, #edf5ef); color: var(--tenant-ink, #285d43); font-size: 18px; }
.patient-empty-appointments strong { color: var(--tenant-ink, #294a38); font-size: 12px; }
.patient-empty-appointments p { margin: 0; color: var(--tenant-muted, #718379); font-size: 11px; }
.history-link { white-space: nowrap; }
@media (max-width: 800px) {
  .patient-profile-layout { grid-template-columns: 1fr; }
  .patient-care-card { min-height: 160px; }
}
@media (max-width: 600px) {
  .patient-page-heading { align-items: flex-start; flex-direction: column; }
  .patient-page-actions { width: 100%; }
  .patient-summary-grid { grid-template-columns: 1fr; gap: 9px; }
  .patient-summary-card { min-height: 84px; padding: 14px; }
  .patient-profile-card, .patient-care-card, .patient-appointments-card { padding: 18px; }
  .patient-profile-identity { align-items: flex-start; flex-wrap: wrap; }
  .patient-state { margin-left: auto; }
  .patient-info-grid { grid-template-columns: 1fr; gap: 14px; }
  .patient-reactivate-row { align-items: flex-start; flex-direction: column; }
  .patient-section-heading { align-items: flex-start; flex-direction: column; }
  .patient-appointment-row { grid-template-columns: minmax(0, 1fr) auto; gap: 9px 12px; }
  .appointment-description { grid-column: 1 / -1; grid-row: 2; }
  .appointment-pill { grid-column: 2; grid-row: 1; }
}
</style>
