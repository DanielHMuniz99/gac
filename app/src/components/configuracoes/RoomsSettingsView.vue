<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { getCsrfToken, request } from '../../api'

const emit = defineEmits<{ 'session-expired': [] }>()
const weekDays = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado']
interface Room { uid: string; name: string; is_active: boolean }
interface Therapist { uid: string; name: string }
interface Assignment { uid: string; therapist: Therapist; room: Room; day_of_week: number; starts_at: string; ends_at: string; is_active: boolean }

const rooms = ref<Room[]>([])
const therapists = ref<Therapist[]>([])
const assignments = ref<Assignment[]>([])
const reservationMode = ref<'advance' | 'at_start'>('at_start')
const roomName = ref('')
const therapistUid = ref('')
const roomUid = ref('')
const dayOfWeek = ref(new Date().getDay())
const startsAt = ref('09:00')
const endsAt = ref('17:00')
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const success = ref('')

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [roomResponse, therapistResponse] = await Promise.all([request('/api/settings/rooms'), request('/api/therapists')])
    if (roomResponse.status === 401 || therapistResponse.status === 401) { emit('session-expired'); return }
    if (!roomResponse.ok || !therapistResponse.ok) throw new Error('Não foi possível carregar salas e profissionais.')
    const data = await roomResponse.json()
    const therapistData = await therapistResponse.json()
    rooms.value = data.rooms
    assignments.value = data.assignments
    reservationMode.value = data.reservation_mode
    therapists.value = therapistData.therapists.filter((therapist: Therapist & { role: string; is_active: boolean }) => therapist.role === 'therapist' && therapist.is_active)
    if (!roomUid.value) roomUid.value = rooms.value.find((room) => room.is_active)?.uid ?? ''
    if (!therapistUid.value) therapistUid.value = therapists.value[0]?.uid ?? ''
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar as salas.'
  } finally { loading.value = false }
}

async function createRoom() {
  const name = roomName.value.trim()
  if (!name) return
  saving.value = true
  error.value = ''
  success.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request('/api/settings/rooms', {
      method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ name }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Não foi possível cadastrar a sala.')
    rooms.value = [...rooms.value, data.room].sort((left, right) => left.name.localeCompare(right.name, 'pt-BR'))
    roomUid.value = data.room.uid
    roomName.value = ''
    success.value = 'Sala cadastrada.'
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível cadastrar a sala.'
  } finally { saving.value = false }
}

async function changeMode() {
  saving.value = true
  error.value = ''
  success.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request('/api/settings/room-reservation-mode', {
      method: 'PUT', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ reservation_mode: reservationMode.value }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Não foi possível salvar a modalidade de reserva.')
    reservationMode.value = data.reservation_mode
    success.value = 'Modalidade de reserva salva.'
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível salvar a modalidade.'
  } finally { saving.value = false }
}

async function addAssignment() {
  saving.value = true
  error.value = ''
  success.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request('/api/settings/room-assignments', {
      method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ therapist_uid: therapistUid.value, room_uid: roomUid.value, day_of_week: dayOfWeek.value, starts_at: startsAt.value, ends_at: endsAt.value }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Não foi possível alocar a sala.')
    success.value = 'Alocação semanal salva.'
    await load()
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível alocar a sala.'
  } finally { saving.value = false }
}

async function removeAssignment(assignment: Assignment) {
  saving.value = true
  error.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request(`/api/settings/room-assignments/${assignment.uid}`, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': token } })
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error('Não foi possível remover a alocação.')
    assignments.value = assignments.value.filter((item) => item.uid !== assignment.uid)
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível remover a alocação.'
  } finally { saving.value = false }
}

async function toggleRoom(room: Room) {
  saving.value = true
  error.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request(`/api/settings/rooms/${room.uid}`, {
      method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ is_active: !room.is_active }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Não foi possível atualizar a sala.')
    Object.assign(room, data.room)
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível atualizar a sala.'
  } finally { saving.value = false }
}

onMounted(load)
</script>

<template>
  <header class="section-heading rooms-heading">
    <div><span class="section-label">AGENDA</span><h2>Salas<span class="heading-dot">.</span></h2><p class="subtitle">Configure alocações fixas para reservar salas nos atendimentos.</p></div>
    <RouterLink to="/agendamentos" class="secondary-button">← Voltar para agenda</RouterLink>
  </header>

  <p v-if="loading" class="rooms-state" role="status">Carregando salas e profissionais...</p>
  <template v-else>
    <p v-if="error" class="error" role="alert">{{ error }} <button type="button" class="text-button" @click="load">Tentar novamente</button></p>
    <p v-if="success" class="notice notice-success" role="status">{{ success }}</p>
    <section class="content-card form-card rooms-card">
      <h3>Modalidade de reserva</h3>
      <p>A reserva antecipada tenta comprometer uma sala ao criar o atendimento. A outra modalidade tenta reservar uma sala fixa quando o atendimento começa.</p>
      <div class="rooms-mode-row">
        <label><input v-model="reservationMode" type="radio" value="advance" /> Reservar ao agendar</label>
        <label><input v-model="reservationMode" type="radio" value="at_start" /> Reservar no início</label>
        <button type="button" class="secondary-button" :disabled="saving" @click="changeMode">Salvar modalidade</button>
      </div>
    </section>

    <section class="content-card form-card rooms-card">
      <h3>Salas cadastradas</h3>
      <form class="room-create-form" @submit.prevent="createRoom"><label>Nome da sala<input v-model="roomName" type="text" maxlength="120" required placeholder="Ex.: Sala 1" /></label><button type="submit" class="action-button" :disabled="saving || !roomName.trim()">Cadastrar sala</button></form>
      <div v-if="!rooms.length" class="rooms-empty">Nenhuma sala cadastrada.</div>
      <ul v-else class="rooms-list"><li v-for="room in rooms" :key="room.uid"><span><strong>{{ room.name }}</strong><small>{{ room.is_active ? 'Ativa' : 'Inativa' }}</small></span><button type="button" class="secondary-button" :disabled="saving" @click="toggleRoom(room)">{{ room.is_active ? 'Desativar' : 'Ativar' }}</button></li></ul>
    </section>

    <section class="content-card form-card rooms-card">
      <h3>Alocação semanal fixa</h3>
      <p>Uma alocação precisa cobrir o atendimento inteiro. Se a sala estiver ocupada, o atendimento é salvo sem sala.</p>
      <form class="room-assignment-form" @submit.prevent="addAssignment">
        <label>Profissional<select v-model="therapistUid" required><option value="">Selecione</option><option v-for="therapist in therapists" :key="therapist.uid" :value="therapist.uid">{{ therapist.name }}</option></select></label>
        <label>Sala<select v-model="roomUid" required><option value="">Selecione</option><option v-for="room in rooms.filter((item) => item.is_active)" :key="room.uid" :value="room.uid">{{ room.name }}</option></select></label>
        <label>Dia<select v-model.number="dayOfWeek"><option v-for="(day, index) in weekDays" :key="day" :value="index">{{ day }}</option></select></label>
        <label>Início<input v-model="startsAt" type="time" required /></label>
        <label>Fim<input v-model="endsAt" type="time" required /></label>
        <button type="submit" class="action-button" :disabled="saving || !therapistUid || !roomUid">Adicionar</button>
      </form>
      <div v-if="!assignments.length" class="rooms-empty">Nenhuma alocação semanal configurada.</div>
      <ul v-else class="rooms-list"><li v-for="assignment in assignments" :key="assignment.uid"><span><strong>{{ assignment.room.name }} · {{ assignment.therapist.name }}</strong><small>{{ weekDays[assignment.day_of_week] }} · {{ assignment.starts_at }}–{{ assignment.ends_at }}</small></span><button type="button" class="secondary-button" :disabled="saving" @click="removeAssignment(assignment)">Remover</button></li></ul>
    </section>
  </template>
</template>

<style scoped>
.rooms-heading { margin-bottom: 20px; }
.rooms-heading h2 { margin-top: 7px; }
.rooms-card { max-width: 1000px; margin-bottom: 18px; }
.rooms-card > p { color: var(--tenant-muted, #718379); font-size: 12px; line-height: 1.6; }
.rooms-mode-row, .room-create-form, .room-assignment-form { display: flex; flex-wrap: wrap; align-items: end; gap: 12px; }
.rooms-mode-row label { display: flex; align-items: center; gap: 7px; margin: 0; }
.rooms-mode-row input { width: auto; }
.room-create-form label, .room-assignment-form label { display: grid; flex: 1 1 140px; gap: 6px; margin: 0; }
.room-create-form .action-button, .room-assignment-form .action-button { min-height: 40px; }
.rooms-list { display: grid; gap: 8px; margin: 16px 0 0; padding: 0; list-style: none; }
.rooms-list li { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 8px; }
.rooms-list li span { display: grid; gap: 3px; }
.rooms-list strong { color: var(--tenant-ink, #294a38); font-size: 13px; }
.rooms-list small, .rooms-empty { color: var(--tenant-muted, #718379); font-size: 12px; }
.rooms-empty { margin-top: 14px; }
.rooms-state { color: var(--tenant-muted, #718379); }
</style>
