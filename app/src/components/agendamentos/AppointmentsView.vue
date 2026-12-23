<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import AppointmentMonthCalendar from './AppointmentMonthCalendar.vue'
import AppointmentDayTimeline from './AppointmentDayTimeline.vue'
import { getCsrfToken, request } from '../../api'
import type { User } from '../../api'

const props = defineProps<{ user?: User }>()
const emit = defineEmits<{ 'session-expired': [] }>()

const views = [
  { id: 'agenda', label: 'Agenda' },
  { id: 'report', label: 'Relatório total' },
  { id: 'mine', label: 'Meus agendamentos' },
  { id: 'trash', label: 'Lixeira' },
] as const
type View = typeof views[number]['id']

const view = ref<View>('agenda')
const dayLayout = ref<'list' | 'timeline'>('list')
const selectedAppointmentUid = ref('')
const selected = ref(new Date())
const selectedLabel = computed(() => {
  const label = selected.value.toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' })
  return label.charAt(0).toUpperCase() + label.slice(1)
})
interface Appointment {
  uid: string
  patient: { uid: string; name: string } | null
  therapist: { uid: string; name: string } | null
  participants: Array<{ uid: string; name: string }>
  service: { uid: string; name: string; duration_minutes: number } | null
  insurance: { uid: string; name: string } | null
  starts_at: string
  ends_at: string
  status: 'pending' | 'confirmed' | 'in_progress' | 'completed' | 'cancelled'
  appointment_type: 'consultation' | 'return' | 'event'
  event_title: string | null
  visibility: 'public' | 'private'
  notes: string | null
  charge: { uid: string; description: string; amount: string; status: string } | null
  room_reservation_status: 'reserved' | 'in_use' | 'completed' | 'cancelled' | null
  room: { uid: string; name: string } | null
}
interface RoomOption { uid: string; name: string; is_shared: boolean; can_select: boolean; reason: string | null }
const appointments = ref<Appointment[]>([])
const loading = ref(false)
const error = ref('')
const calendarAppointments = ref<Appointment[]>([])
const calendarRange = ref<{ from: string; to: string } | null>(null)
const calendarLoading = ref(false)
const calendarError = ref('')
let dayRequestId = 0
let calendarRequestId = 0
const statusError = ref('')
const busyUid = ref('')
const roomDialogAppointment = ref<Appointment | null>(null)
const roomOptions = ref<RoomOption[]>([])
const roomLoading = ref(false)
const roomError = ref('')
const roomReservation = ref<{ uid: string; name: string } | null>(null)
const selectedRoomUid = ref('')
const roomSaving = ref(false)
const isMaster = computed(() => props.user?.role === 'master')
const dateKey = computed(() => `${selected.value.getFullYear()}-${String(selected.value.getMonth() + 1).padStart(2, '0')}-${String(selected.value.getDate()).padStart(2, '0')}`)
const statusLabels = { pending: 'Pendente', confirmed: 'Confirmado', in_progress: 'Em atendimento', completed: 'Concluído', cancelled: 'Cancelado' }
const visibleAppointments = computed(() => dayLayout.value === 'timeline'
  ? appointments.value.filter((appointment) => appointment.uid === selectedAppointmentUid.value)
  : appointments.value)
function participantNames(appointment: Appointment) { return appointment.participants.map((participant) => participant.name).join(', ') || 'Pessoal' }

async function loadAppointments() {
  const requestId = ++dayRequestId
  if (view.value !== 'agenda' && view.value !== 'mine') return
  loading.value = true
  error.value = ''
  try {
    const query = new URLSearchParams({ date: dateKey.value, scope: view.value === 'mine' ? 'mine' : 'all' })
    const response = await request(`/api/appointments?${query.toString()}`)
    if (requestId !== dayRequestId) return
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error('Não foi possível carregar os agendamentos.')
    const data: { appointments: Appointment[] } = await response.json()
    if (requestId === dayRequestId) appointments.value = data.appointments
  } catch (cause) {
    if (requestId === dayRequestId) error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar os agendamentos.'
  } finally { if (requestId === dayRequestId) loading.value = false }
}

async function loadCalendarAppointments() {
  const requestId = ++calendarRequestId
  const range = calendarRange.value
  if (!range || (view.value !== 'agenda' && view.value !== 'mine')) return
  calendarLoading.value = true
  calendarError.value = ''
  calendarAppointments.value = []
  try {
    const query = new URLSearchParams({ ...range, scope: view.value === 'mine' ? 'mine' : 'all' })
    const response = await request(`/api/appointments?${query.toString()}`)
    if (requestId !== calendarRequestId) return
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error('Não foi possível carregar os compromissos do calendário.')
    const data: { appointments: Appointment[] } = await response.json()
    if (requestId === calendarRequestId) calendarAppointments.value = data.appointments
  } catch (cause) {
    if (requestId === calendarRequestId) calendarError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar os compromissos do calendário.'
  } finally { if (requestId === calendarRequestId) calendarLoading.value = false }
}

async function updateStatus(appointment: Appointment, status: 'confirmed' | 'in_progress' | 'completed' | 'cancelled', roomUid?: string | null) {
  busyUid.value = appointment.uid
  statusError.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request(`/api/appointments/${appointment.uid}/status`, {
      method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ status, ...(status === 'in_progress' ? { room_uid: roomUid || null } : {}) }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Não foi possível atualizar a situação.')
    await Promise.all([loadAppointments(), loadCalendarAppointments()])
    roomDialogAppointment.value = null
  } catch (cause) {
    statusError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível atualizar a situação.'
  } finally { busyUid.value = '' }
}

async function openRoomDialog(appointment: Appointment) {
  roomDialogAppointment.value = appointment
  roomLoading.value = true
  roomError.value = ''
  roomOptions.value = []
  roomReservation.value = null
  selectedRoomUid.value = ''
  try {
    const response = await request(`/api/appointments/${appointment.uid}/rooms`)
    if (response.status === 401) { emit('session-expired'); return }
    const data = await response.json().catch(() => ({}))
    if (!response.ok) throw new Error(data.message || 'Não foi possível carregar as salas.')
    roomOptions.value = data.room_options.rooms
    roomReservation.value = data.room_options.reservation
    selectedRoomUid.value = data.room_options.reservation?.uid ?? ''
  } catch (cause) {
    roomError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar as salas.'
  } finally { roomLoading.value = false }
}

async function reallocateRoom() {
  const appointment = roomDialogAppointment.value
  if (!appointment || !selectedRoomUid.value || !isMaster.value) return
  roomSaving.value = true
  roomError.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request(`/api/appointments/${appointment.uid}/room`, {
      method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ room_uid: selectedRoomUid.value }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Não foi possível realocar a sala.')
    await Promise.all([loadAppointments(), loadCalendarAppointments()])
    await openRoomDialog(appointment)
  } catch (cause) {
    roomError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível realocar a sala.'
  } finally { roomSaving.value = false }
}

function closeRoomDialog() {
  if (busyUid.value) return
  roomDialogAppointment.value = null
  roomError.value = ''
}

watch([dateKey, view], () => { void loadAppointments() })
watch([dateKey, view], () => { selectedAppointmentUid.value = '' })
watch([calendarRange, view], () => { void loadCalendarAppointments() })
onMounted(() => { void loadAppointments() })
</script>

<template>
  <header class="section-heading agenda-heading">
    <div>
      <h2>Agendamentos<span class="heading-dot">.</span></h2>
      <p class="subtitle">Organize seus compromissos e acompanhe os atendimentos.</p>
    </div>
    <div class="heading-actions">
      <details class="more-actions">
        <summary>Mais ações <span aria-hidden="true">⌄</span></summary>
        <div class="actions-menu">
          <span class="actions-menu-title">GERENCIAR AGENDA</span>
          <button type="button" disabled>Fechar agenda <small>Em breve</small></button>
          <button type="button" disabled>Bloqueios <small>Em breve</small></button>
          <button type="button" disabled>Importar agenda <small>Em breve</small></button>
        </div>
      </details>
      <RouterLink v-if="props.user?.role === 'master'" to="/agendamentos/series/nova" class="secondary-button">Criar série</RouterLink>
      <RouterLink to="/agendamentos/novo" class="action-button">+ Novo agendamento</RouterLink>
    </div>
  </header>

  <div class="agenda-workspace">
    <nav class="appointment-views" aria-label="Visualizações de agendamentos">
      <button
        v-for="item in views"
        :key="item.id"
        type="button"
        :class="{ active: view === item.id }"
        :aria-current="view === item.id ? 'page' : undefined"
        @click="view = item.id"
      >{{ item.label }}</button>
    </nav>

    <details class="appointment-filters">
      <summary class="filter-toggle">
        <span class="filter-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16l-6.5 7.4V19l-3 1v-7.6L4 5Z" /></svg>
        </span>
        <span class="filter-toggle-copy"><strong>Filtros</strong><small>Refine a visualização da agenda</small></span>
        <span class="filter-toggle-action"><span class="filter-closed">Ver filtros</span><span class="filter-open">Ocultar filtros</span><span class="filter-chevron" aria-hidden="true">⌄</span></span>
      </summary>
      <div class="filter-panel">
        <p class="filter-notice" role="status">Prévia dos filtros: estarão disponíveis após a integração com a agenda.</p>
        <fieldset class="filter-fields" disabled>
          <legend class="sr-only">Filtros ainda não disponíveis</legend>
          <div class="filter-group">
            <div class="filter-group-heading"><h3>Pessoas e atendimento</h3><p>Encontre compromissos por paciente ou equipe.</p></div>
            <div class="filter-grid">
              <label>Paciente<input type="search" placeholder="Buscar paciente" /></label>
              <label>Profissionais<select><option>Todos os profissionais</option></select></label>
              <label>Especialidade<select><option>Todas</option></select></label>
              <label>Status<select><option>Todos</option></select></label>
              <label>Presença confirmada<select><option>Todos</option></select></label>
              <label>Tipo de atendimento<select><option>Todos</option></select></label>
            </div>
          </div>
          <div class="filter-group">
            <div class="filter-group-heading"><h3>Período</h3><p>Escolha um intervalo de datas e horários.</p></div>
            <div class="filter-grid">
              <label>Data inicial<input type="date" /></label>
              <label>Data final<input type="date" /></label>
              <label>A partir de<input type="time" /></label>
              <label>Até<input type="time" /></label>
            </div>
            <label class="appointment-checkbox"><input type="checkbox" /> Somente profissionais com disponibilidade no período</label>
          </div>
          <div class="filter-group">
            <div class="filter-group-heading"><h3>Serviços e convênios</h3><p>Detalhes adicionais do atendimento.</p></div>
            <div class="filter-grid">
              <label>Serviço<select><option>Todos</option></select></label>
              <label>Procedimento<select><option>Todos</option></select></label>
              <label>Convênio<select><option>Todos</option></select></label>
              <label>Termo particular<select><option>Todos</option></select></label>
            </div>
          </div>
          <div class="filter-actions">
            <button type="button" class="secondary-button">Limpar filtros</button>
            <button type="button" class="secondary-button">Salvar filtro</button>
            <button type="button" class="action-button">Aplicar filtros</button>
          </div>
        </fieldset>
      </div>
    </details>

    <section v-if="view === 'agenda' || view === 'mine'" class="agenda-content" :aria-label="view === 'mine' ? 'Meus agendamentos' : 'Agenda'">
      <div class="content-heading">
        <div><h3>{{ view === 'mine' ? 'Meus agendamentos' : 'Calendário' }}</h3><p>Selecione um dia para acompanhar os compromissos.</p></div>
        <div class="layout-toggle" role="group" aria-label="Visualização dos compromissos">
          <button type="button" :aria-pressed="dayLayout === 'list'" @click="dayLayout = 'list'">Lista abaixo</button>
          <button type="button" :aria-pressed="dayLayout === 'timeline'" @click="dayLayout = 'timeline'">Linha do tempo</button>
        </div>
      </div>
      <div class="appointment-calendar" :class="{ 'with-timeline': dayLayout === 'timeline' }">
        <div>
          <AppointmentMonthCalendar v-model="selected" :appointments="calendarAppointments" :loading="calendarLoading" @month-change="calendarRange = $event" />
          <p v-if="calendarError" class="error calendar-error" role="alert">{{ calendarError }} <button type="button" class="text-button" @click="loadCalendarAppointments">Tentar novamente</button></p>
        </div>
        <aside class="day-card">
          <span class="section-label">DIA SELECIONADO</span>
          <h3>{{ selectedLabel }}</h3>
          <p v-if="error" class="error" role="alert">{{ error }} <button type="button" class="text-button" @click="loadAppointments">Tentar novamente</button></p>
          <p v-if="statusError" class="error" role="alert">{{ statusError }}</p>
          <p v-if="loading" class="day-loading" role="status">Carregando agendamentos...</p>
          <template v-else-if="!error">
          <template v-if="dayLayout === 'timeline'">
            <p class="timeline-hint">{{ appointments.length ? 'Selecione um compromisso para ver detalhes e ações.' : 'Não há atendimentos cadastrados para esta data.' }}</p>
            <AppointmentDayTimeline :appointments="appointments" :date="dateKey" :selected-uid="selectedAppointmentUid" @select="selectedAppointmentUid = $event" />
          </template>
          <div v-if="dayLayout === 'list' && appointments.length === 0" class="day-empty">
            <span class="day-empty-icon" aria-hidden="true">◷</span>
            <strong>Dia sem agendamentos</strong>
            <p>Não há atendimentos cadastrados para esta data.</p>
          </div>
          <div v-if="visibleAppointments.length" class="day-appointments">
            <article v-for="appointment in visibleAppointments" :key="appointment.uid" class="day-appointment">
              <div class="appointment-time"><strong>{{ appointment.starts_at.slice(11, 16) }}</strong><span>{{ appointment.ends_at.slice(11, 16) }}</span></div>
              <div class="appointment-info"><strong>{{ appointment.appointment_type === 'event' ? appointment.event_title : appointment.patient?.name }}</strong><span v-if="appointment.appointment_type === 'event'">Evento · {{ participantNames(appointment) }}<template v-if="appointment.visibility === 'private'"> · Privado</template></span><span v-else>{{ appointment.service?.name }} · {{ appointment.therapist?.name }}</span><span v-if="appointment.insurance">{{ appointment.insurance.name }}</span><span v-if="appointment.room">{{ appointment.room_reservation_status === 'in_use' ? 'Sala em uso' : 'Sala reservada' }} · {{ appointment.room.name }}</span><span v-if="appointment.appointment_type === 'return'" class="return-label">Retorno gratuito</span><span v-if="appointment.charge" class="charge-label">Cobrança pendente · {{ Number(appointment.charge.amount).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }) }}</span><span v-if="appointment.notes" class="appointment-notes">{{ appointment.notes }}</span></div>
              <span class="appointment-status" :class="`status-${appointment.status}`">{{ statusLabels[appointment.status] }}</span>
              <div class="appointment-status-actions">
                <button v-if="appointment.status === 'pending'" type="button" class="text-button" :disabled="busyUid === appointment.uid" @click="updateStatus(appointment, 'confirmed')">Confirmar</button>
                <button v-if="appointment.status === 'confirmed'" type="button" class="text-button" :disabled="busyUid === appointment.uid" @click="openRoomDialog(appointment)">Iniciar</button>
                <button v-if="appointment.status === 'in_progress'" type="button" class="text-button" :disabled="busyUid === appointment.uid" @click="updateStatus(appointment, 'completed')">Concluir</button>
                <button v-if="appointment.status === 'pending' || appointment.status === 'confirmed' || appointment.status === 'in_progress'" type="button" class="text-button cancel-link" :disabled="busyUid === appointment.uid" @click="updateStatus(appointment, 'cancelled')">Cancelar</button>
              </div>
            </article>
          </div>
          </template>
        </aside>
      </div>
    </section>
    <section v-else class="agenda-content" :aria-label="view === 'trash' ? 'Lixeira' : 'Relatório total'">
      <div class="content-heading">
        <div><h3>{{ view === 'trash' ? 'Lixeira' : 'Relatório total' }}</h3><p>{{ view === 'trash' ? 'Agendamentos excluídos.' : 'Acompanhe todos os agendamentos.' }}</p></div>
        <span class="preview-badge">PRÉVIA</span>
      </div>
      <p class="empty-state">Os agendamentos ainda não estão disponíveis nesta prévia.</p>
    </section>
  </div>
  <div v-if="roomDialogAppointment" class="room-dialog-backdrop" @click.self="closeRoomDialog">
    <section class="room-dialog" role="dialog" aria-modal="true" aria-labelledby="room-dialog-title">
      <button type="button" class="room-dialog-close" aria-label="Fechar" :disabled="!!busyUid" @click="closeRoomDialog">×</button>
      <span class="section-label">INÍCIO DO ATENDIMENTO</span>
      <h2 id="room-dialog-title">Escolha uma sala</h2>
      <p class="room-dialog-copy">{{ roomDialogAppointment.patient?.name ?? roomDialogAppointment.event_title }} · {{ roomDialogAppointment.starts_at.slice(11, 16) }}</p>
      <p v-if="roomLoading" class="room-loading" role="status">Verificando salas...</p>
      <p v-else-if="roomError" class="error" role="alert">{{ roomError }}</p>
      <template v-else>
        <p v-if="roomReservation" class="room-reservation-note">Este agendamento já tem uma reserva válida em <strong>{{ roomReservation.name }}</strong>.</p>
        <p v-if="isMaster" class="room-hint">A realocação vale somente para esta ocorrência; a grade semanal do profissional não muda.</p>
        <p v-if="!roomReservation && roomOptions.length === 0" class="room-reservation-note">Não há salas disponíveis para este atendimento. Você pode continuar sem sala.</p>
        <div v-if="roomOptions.length" class="room-option-list" role="radiogroup" aria-label="Salas disponíveis">
          <label v-for="room in roomOptions" :key="room.uid" class="room-option" :class="{ unavailable: !room.can_select, selected: selectedRoomUid === room.uid }">
            <input v-model="selectedRoomUid" type="radio" name="appointment-room" :value="room.uid" :disabled="!room.can_select || (!!roomReservation && !isMaster)" />
            <span><strong>{{ room.name }}</strong><small>{{ room.reason ?? (room.is_shared ? 'Uso compartilhado permitido' : 'Sala individual') }}</small></span>
            <span v-if="roomReservation && selectedRoomUid === room.uid" class="room-reserved-tag">Reservada</span>
          </label>
        </div>
        <p v-if="roomOptions.some((room) => !room.can_select)" class="room-hint">As salas bloqueadas ou ocupadas aparecem indisponíveis. A confirmação é validada novamente pelo servidor.</p>
      </template>
      <div class="room-dialog-actions">
        <button type="button" class="secondary-button" :disabled="roomLoading || roomSaving || !!busyUid" @click="closeRoomDialog">Voltar</button>
        <button v-if="isMaster && selectedRoomUid && selectedRoomUid !== roomReservation?.uid" type="button" class="secondary-button" :disabled="roomLoading || roomSaving || !!busyUid || !!roomError" @click="reallocateRoom">{{ roomSaving ? 'Salvando...' : 'Salvar realocação' }}</button>
        <button v-if="!roomReservation" type="button" class="secondary-button" :disabled="roomLoading || roomSaving || !!busyUid" @click="updateStatus(roomDialogAppointment, 'in_progress', null)">Iniciar sem sala</button>
        <button type="button" class="action-button" :disabled="roomLoading || roomSaving || !!roomError || !!busyUid || (!roomReservation && !selectedRoomUid) || (isMaster && selectedRoomUid !== roomReservation?.uid)" @click="updateStatus(roomDialogAppointment, 'in_progress', selectedRoomUid)">{{ busyUid ? 'Iniciando...' : 'Iniciar atendimento' }}</button>
      </div>
    </section>
  </div>
</template>

<style scoped>
.agenda-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 24px; }
.heading-actions { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
.more-actions { position: relative; }
.more-actions summary { display: flex; align-items: center; gap: 12px; min-height: 43px; padding: 0 16px; border: 1px solid var(--tenant-border, #dce5de); border-radius: 8px; background: #fff; color: var(--tenant-ink, #385044); font-size: 13px; font-weight: 650; cursor: pointer; list-style: none; }
.more-actions summary::-webkit-details-marker, .filter-toggle::-webkit-details-marker { display: none; }
.more-actions summary:focus-visible, .filter-toggle:focus-visible { outline: 3px solid var(--tenant-ink, #94b9a0); outline-offset: 3px; }
.actions-menu { position: absolute; z-index: 2; top: calc(100% + 8px); right: 0; width: 220px; padding: 10px; border: 1px solid var(--tenant-border, #e0e9e2); border-radius: 10px; background: #fff; box-shadow: 0 12px 30px rgba(20, 40, 30, .12); }
.actions-menu-title { display: block; padding: 7px 10px; color: var(--tenant-muted, #718379); font-size: 10px; font-weight: 700; letter-spacing: 1px; }
.actions-menu button { display: flex; justify-content: space-between; gap: 10px; width: 100%; padding: 10px; border: 0; border-radius: 6px; background: transparent; color: var(--tenant-muted, #718379); text-align: left; font-size: 13px; cursor: not-allowed; }
.actions-menu small { font-size: 10px; }
.agenda-workspace { margin-top: 32px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 16px; background: #fff; overflow: visible; }
.appointment-views { display: flex; gap: 6px; padding: 12px 18px 0; border-bottom: 1px solid var(--tenant-border, #e5ece6); overflow-x: auto; }
.appointment-views button { flex-shrink: 0; padding: 13px 14px; border: 0; border-bottom: 2px solid transparent; background: transparent; color: var(--tenant-muted, #718379); font-size: 13px; font-weight: 650; }
.appointment-views button.active { border-bottom-color: var(--tenant-ink, #285d43); color: var(--tenant-ink, #285d43); }
.appointment-filters { margin: 20px 24px 0; border: 1px solid var(--tenant-border, #e0e9e2); border-radius: 10px; background: var(--tenant-surface-subtle, #fafcfa); }
.filter-toggle { display: flex; align-items: center; gap: 12px; padding: 14px 16px; cursor: pointer; list-style: none; }
.filter-icon { display: grid; flex-shrink: 0; place-items: center; width: 38px; height: 38px; border-radius: 10px; background: var(--tenant-surface, #edf5ef); color: var(--tenant-ink, #285d43); }
.filter-icon svg { width: 19px; height: 19px; }
.filter-toggle-copy { display: grid; gap: 3px; min-width: 0; }
.filter-toggle-copy strong { color: var(--tenant-ink, #294a38); font-size: 13px; }
.filter-toggle-copy small { color: var(--tenant-muted, #718379); font-size: 12px; }
.filter-toggle-action { display: flex; align-items: center; gap: 8px; margin-left: auto; color: var(--tenant-ink, #285d43); font-size: 12px; font-weight: 650; white-space: nowrap; }
.filter-open, .appointment-filters[open] .filter-closed { display: none; }
.appointment-filters[open] .filter-open { display: inline; }
.appointment-filters[open] .filter-chevron { transform: rotate(180deg); }
.filter-panel { padding: 0 16px 18px; }
.filter-notice { margin: 0; padding: 11px 13px; border-radius: 8px; background: var(--tenant-surface, #edf5ef); color: var(--tenant-ink, #385044); font-size: 12px; line-height: 1.5; }
.filter-fields { min-width: 0; margin: 0; padding: 0; border: 0; }
.filter-group { padding: 22px 0; border-bottom: 1px solid var(--tenant-border, #e5ece6); }
.filter-group-heading h3, .content-heading h3 { margin: 0 0 4px; color: var(--tenant-ink, #294a38); font-size: 15px; }
.filter-group-heading p, .content-heading p { margin: 0; color: var(--tenant-muted, #718379); font-size: 12px; line-height: 1.5; }
.filter-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; margin-top: 16px; }
.filter-grid label { min-width: 0; color: var(--tenant-ink, #385044); font-size: 12px; font-weight: 650; }
.filter-grid input, .filter-grid select { display: block; min-width: 0; height: 43px; margin-top: 7px; font-size: 13px; }
.filter-grid :is(input, select):disabled { background: #fff; color: var(--tenant-muted, #718379); opacity: 1; }
.appointment-checkbox { display: flex; align-items: flex-start; gap: 8px; margin-top: 16px; color: var(--tenant-muted, #718379); font-size: 12px; line-height: 1.5; }
.appointment-checkbox input { width: auto; height: auto; margin: 2px 0 0; }
.filter-actions { display: flex; justify-content: flex-end; flex-wrap: wrap; gap: 8px; padding-top: 18px; }
.filter-actions button:disabled { cursor: not-allowed; }
.agenda-content { padding: 26px 24px; }
.content-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 20px; }
.content-heading h3 { font-size: 16px; }
.layout-toggle { display: flex; flex-wrap: wrap; gap: 4px; padding: 4px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 9px; }
.layout-toggle button { padding: 8px 10px; border: 0; border-radius: 6px; background: transparent; color: var(--tenant-muted, #718379); font-size: 12px; font-weight: 650; cursor: pointer; }
.layout-toggle button[aria-pressed="true"] { background: var(--tenant-surface, #edf5ef); color: var(--tenant-ink, #285d43); }
.layout-toggle button:focus-visible { outline: 2px solid var(--tenant-ink, #285d43); outline-offset: 1px; }
.preview-badge { flex-shrink: 0; padding: 6px 9px; border-radius: 6px; background: var(--tenant-surface, #edf5ef); color: var(--tenant-ink, #285d43); font-size: 10px; font-weight: 700; letter-spacing: .8px; }
.appointment-calendar { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; }
.appointment-calendar.with-timeline { grid-template-columns: minmax(0, 1fr) minmax(280px, 320px); align-items: start; }
.calendar-error { margin: 12px 0 0; }
.day-card { padding: 20px; border-radius: 12px; }
.day-card { display: flex; flex-direction: column; }
.day-card h3 { line-height: 1.4; }
.with-timeline .day-card { min-width: 0; border: 1px solid var(--tenant-border, #e5ece6); }
.timeline-hint { margin: 0 0 14px; color: var(--tenant-muted, #718379); font-size: 12px; line-height: 1.5; }
.day-empty { display: grid; justify-items: center; align-content: center; flex: 1; gap: 8px; min-height: 155px; padding: 18px 8px; text-align: center; }
.day-empty-icon { display: grid; place-items: center; width: 42px; height: 42px; margin-bottom: 4px; border-radius: 14px; background: var(--tenant-surface, #edf5ef); color: var(--tenant-ink, #285d43); font-size: 22px; }
.day-empty strong { color: var(--tenant-ink, #385044); font-size: 13px; }
.day-empty p { max-width: 190px; margin: 0; color: var(--tenant-muted, #718379); font-size: 12px; line-height: 1.6; }
.day-loading { padding: 20px 0; font-size: 12px; }
.day-appointments { display: grid; gap: 10px; margin-top: 14px; }
.day-appointment { display: grid; grid-template-columns: 52px minmax(0, 1fr) auto; align-items: start; gap: 10px; padding: 12px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 9px; }
.appointment-time { display: grid; gap: 3px; color: var(--tenant-ink, #285d43); font-size: 13px; }
.appointment-time span { color: var(--tenant-muted, #718379); font-size: 11px; }
.appointment-info { display: grid; min-width: 0; gap: 3px; }
.appointment-info > strong { color: var(--tenant-ink, #233832); font-size: 12px; }
.appointment-info > span { color: var(--tenant-muted, #718379); font-size: 10px; overflow-wrap: anywhere; }
.appointment-info > .appointment-notes { margin-top: 4px; white-space: pre-wrap; }
.return-label { color: var(--tenant-ink, #285d43) !important; font-weight: 700; }
.charge-label { color: var(--tenant-muted, #718379) !important; font-weight: 650; }
.appointment-status { align-self: start; padding: 4px 7px; border-radius: 20px; background: var(--tenant-surface, #edf5ef); color: var(--tenant-ink, #285d43); font-size: 9px; font-weight: 700; white-space: nowrap; }
.status-cancelled { background: #f5eeee; color: #915454; }
.status-completed { background: #edf0f4; color: #526179; }
.appointment-status-actions { grid-column: 2 / -1; display: flex; flex-wrap: wrap; gap: 10px; }
.cancel-link { color: #915454; }
.room-dialog-backdrop { position: fixed; z-index: 20; inset: 0; display: grid; place-items: center; padding: 20px; background: rgba(25, 40, 32, .42); }
.room-dialog { position: relative; width: min(100%, 520px); max-height: min(90vh, 700px); overflow-y: auto; padding: 28px; border: 1px solid var(--tenant-border, #e0e9e2); border-radius: 14px; background: #fff; box-shadow: 0 20px 60px rgba(20, 40, 30, .2); }
.room-dialog-close { position: absolute; top: 14px; right: 16px; border: 0; background: transparent; color: var(--tenant-muted, #718379); font-size: 24px; cursor: pointer; }
.room-dialog h2 { margin: 8px 32px 4px 0; color: var(--tenant-ink, #294a38); font-size: 22px; }
.room-dialog-copy, .room-reservation-note, .room-hint { color: var(--tenant-muted, #718379); font-size: 13px; line-height: 1.5; }
.room-reservation-note { padding: 11px 13px; border-radius: 8px; background: var(--tenant-surface, #edf5ef); }
.room-option-list { display: grid; gap: 8px; margin-top: 16px; }
.room-option { display: flex; align-items: center; gap: 11px; min-height: 60px; padding: 10px 12px; border: 1px solid var(--tenant-border, #dce5de); border-radius: 9px; cursor: pointer; }
.room-option.selected { border-color: var(--tenant-ink, #285d43); background: var(--tenant-surface, #edf5ef); }
.room-option.unavailable { opacity: .55; cursor: not-allowed; }
.room-option input { flex: 0 0 auto; }
.room-option > span:nth-child(2) { display: grid; gap: 3px; }
.room-option strong { color: var(--tenant-ink, #294a38); font-size: 13px; }
.room-option small { color: var(--tenant-muted, #718379); font-size: 11px; }
.room-reserved-tag { margin-left: auto; color: var(--tenant-ink, #285d43); font-size: 11px; font-weight: 700; }
.room-hint { margin: 12px 0 0; font-size: 11px; }
.room-dialog-actions { display: flex; justify-content: flex-end; flex-wrap: wrap; gap: 8px; margin-top: 22px; }
@media (max-width: 800px) {
  .filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .appointment-calendar.with-timeline { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 600px) {
  .agenda-heading { align-items: flex-start; flex-direction: column; }
  .heading-actions { width: 100%; flex-wrap: wrap; }
  .agenda-workspace { margin-top: 24px; }
  .appointment-views { padding-left: 12px; padding-right: 12px; }
  .appointment-filters { margin: 16px 16px 0; }
  .filter-toggle-copy small { display: none; }
  .agenda-content { padding: 22px 16px; }
  .content-heading { flex-wrap: wrap; }
  .filter-grid { grid-template-columns: 1fr; }
  .actions-menu { right: auto; left: 0; }
  .day-appointment { grid-template-columns: 44px minmax(0, 1fr); }
  .appointment-status { grid-column: 2; grid-row: 1; justify-self: start; margin-top: 22px; }
  .appointment-status-actions { grid-column: 2; }
  .room-dialog { padding: 24px 18px; }
  .room-dialog-actions { flex-direction: column-reverse; }
  .room-dialog-actions button { width: 100%; }
}
</style>
