<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { getCsrfToken, request } from '../../api'

const emit = defineEmits<{ 'session-expired': [] }>()
const weekDays = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado']
type RoomStatus = 'active' | 'maintenance' | 'inactive'
interface Room { uid: string; name: string; is_active: boolean; is_shared: boolean; type: string | null; capacity: number | null; color: string | null; operational_status: RoomStatus; resources: string | null; notes: string | null }
interface Therapist { uid: string; name: string }
interface Assignment { uid: string; therapist: Therapist; room: Room; day_of_week: number; starts_at: string; ends_at: string; is_active: boolean }
interface TherapistMode { therapist: Therapist; mode: 'fixed' | 'dynamic'; explicit: boolean }
interface RoomBlock { uid: string; room: Room; starts_at: string; ends_at: string; reason: string | null }

const rooms = ref<Room[]>([])
const therapists = ref<Therapist[]>([])
const assignments = ref<Assignment[]>([])
const therapistModes = ref<TherapistMode[]>([])
const blocks = ref<RoomBlock[]>([])
const reservationMode = ref<'advance' | 'at_start'>('at_start')
const roomName = ref('')
const roomType = ref('')
const roomCapacity = ref<number | null>(null)
const roomColor = ref('#285d43')
const roomShared = ref(false)
const roomStatus = ref<RoomStatus>('active')
const roomResources = ref('')
const roomNotes = ref('')
const createError = ref('')
const therapistUid = ref('')
const roomUid = ref('')
const dayOfWeek = ref(new Date().getDay())
const startsAt = ref('09:00')
const endsAt = ref('17:00')
const blockRoomUid = ref('')
const blockStartsAt = ref('')
const blockEndsAt = ref('')
const blockReason = ref('')
const blockError = ref('')
const blockSuccess = ref('')
const loading = ref(true)
const loaded = ref(false)
const saving = ref(false)
const error = ref('')
const success = ref('')
const search = ref('')
const roomFilter = ref<'all' | RoomStatus>('all')
const createDialog = ref<HTMLDialogElement | null>(null)
const blockDialog = ref<HTMLDialogElement | null>(null)
const activeRooms = computed(() => rooms.value.filter((room) => room.is_active).length)
const maintenanceRooms = computed(() => rooms.value.filter((room) => room.operational_status === 'maintenance').length)
const inactiveRooms = computed(() => rooms.value.filter((room) => room.operational_status === 'inactive').length)
const statusLabels: Record<RoomStatus, string> = { active: 'Ativa', maintenance: 'Manutenção', inactive: 'Inativa' }
const filteredRooms = computed(() => {
  const term = search.value.trim().toLocaleLowerCase('pt-BR')
  return rooms.value.filter((room) =>
    (roomFilter.value === 'all' || room.operational_status === roomFilter.value)
    && room.name.toLocaleLowerCase('pt-BR').includes(term),
  )
})

function openCreate() {
  const color = getComputedStyle(document.documentElement).getPropertyValue('--tenant-primary').trim()
  roomColor.value = /^#[0-9a-f]{6}$/i.test(color) ? color : '#285d43'
  createError.value = ''
  createDialog.value?.showModal()
}

function closeCreate() {
  if (saving.value) return
  createDialog.value?.close()
  roomName.value = ''
  roomType.value = ''
  roomCapacity.value = null
  roomShared.value = false
  roomStatus.value = 'active'
  roomResources.value = ''
  roomNotes.value = ''
  createError.value = ''
}

function openBlocks() {
  if (!rooms.value.some((room) => room.uid === blockRoomUid.value && room.is_active)) {
    blockRoomUid.value = rooms.value.find((room) => room.is_active)?.uid ?? ''
  }
  blockError.value = ''
  blockSuccess.value = ''
  blockDialog.value?.showModal()
}

function closeBlocks() {
  if (saving.value) return
  blockDialog.value?.close()
  blockStartsAt.value = ''
  blockEndsAt.value = ''
  blockReason.value = ''
  blockError.value = ''
  blockSuccess.value = ''
}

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
    therapistModes.value = data.therapist_modes
    blocks.value = data.blocks
    reservationMode.value = data.reservation_mode
    therapists.value = therapistData.therapists.filter((therapist: Therapist & { role: string; is_active: boolean }) => therapist.role === 'therapist' && therapist.is_active)
    loaded.value = true
    if (!roomUid.value) roomUid.value = rooms.value.find((room) => room.is_active)?.uid ?? ''
    if (!blockRoomUid.value) blockRoomUid.value = rooms.value.find((room) => room.is_active)?.uid ?? ''
    if (!therapistUid.value) therapistUid.value = therapists.value[0]?.uid ?? ''
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar as salas.'
  } finally { loading.value = false }
}

async function createRoom() {
  const name = roomName.value.trim()
  if (!name) return
  saving.value = true
  createError.value = ''
  success.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request('/api/settings/rooms', {
      method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({
        name, type: roomType.value.trim() || null, capacity: roomCapacity.value,
        color: roomColor.value, is_shared: roomShared.value, operational_status: roomStatus.value,
        resources: roomResources.value.trim() || null, notes: roomNotes.value.trim() || null,
      }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Não foi possível cadastrar a sala.')
    rooms.value = [...rooms.value, data.room].sort((left, right) => left.name.localeCompare(right.name, 'pt-BR'))
    if (data.room.is_active) {
      roomUid.value = data.room.uid
      if (!blockRoomUid.value) blockRoomUid.value = data.room.uid
    }
    roomFilter.value = 'all'
    search.value = ''
    success.value = 'Sala cadastrada.'
    saving.value = false
    closeCreate()
  } catch (cause) {
    createError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível cadastrar a sala.'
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

async function setRoomShared(room: Room, isShared: boolean) {
  saving.value = true
  error.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request(`/api/settings/rooms/${room.uid}`, {
      method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ is_shared: isShared }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Não foi possível alterar o compartilhamento da sala.')
    Object.assign(room, data.room)
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível alterar a sala.'
  } finally { saving.value = false }
}

async function saveTherapistMode(item: TherapistMode) {
  saving.value = true
  error.value = ''
  success.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request(`/api/settings/therapists/${item.therapist.uid}/room-mode`, {
      method: 'PUT', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ mode: item.mode }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Não foi possível salvar a modalidade do profissional.')
    item.explicit = true
    success.value = `Modalidade de ${item.therapist.name} salva. As alocações semanais foram preservadas.`
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível salvar a modalidade.'
  } finally { saving.value = false }
}

async function addBlock() {
  saving.value = true
  blockError.value = ''
  blockSuccess.value = ''
  let saved = false
  try {
    const token = await getCsrfToken()
    const response = await request('/api/settings/room-blocks', {
      method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ room_uid: blockRoomUid.value, starts_at: blockStartsAt.value, ends_at: blockEndsAt.value, reason: blockReason.value.trim() || null }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Não foi possível bloquear a sala.')
    saved = true
    blockStartsAt.value = ''
    blockEndsAt.value = ''
    blockReason.value = ''
    blockSuccess.value = 'Bloqueio administrativo registrado.'
    const refresh = await request('/api/settings/rooms')
    if (refresh.status === 401) { emit('session-expired'); return }
    if (!refresh.ok) throw new Error('Não foi possível atualizar a lista de bloqueios.')
    blocks.value = (await refresh.json()).blocks
  } catch (cause) {
    blockError.value = saved
      ? 'O bloqueio foi registrado, mas não foi possível atualizar a lista. Feche e recarregue a página para consultá-la.'
      : cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível bloquear a sala.'
  } finally { saving.value = false }
}

async function removeBlock(block: RoomBlock) {
  saving.value = true
  blockError.value = ''
  blockSuccess.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request(`/api/settings/room-blocks/${block.uid}`, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': token } })
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error('Não foi possível remover o bloqueio.')
    blocks.value = blocks.value.filter((item) => item.uid !== block.uid)
    blockSuccess.value = 'Bloqueio removido.'
  } catch (cause) {
    blockError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível remover o bloqueio.'
  } finally { saving.value = false }
}

onMounted(load)
</script>

<template>
  <header class="section-heading rooms-heading">
    <div><h2>Salas<span class="heading-dot">.</span></h2><p class="subtitle">Organize os ambientes e acompanhe as configurações da clínica.</p></div>
    <RouterLink to="/agendamentos" class="secondary-button">← Voltar para agenda</RouterLink>
  </header>

  <p v-if="error" class="error" role="alert">{{ error }} <button type="button" class="text-button" @click="load">Tentar novamente</button></p>
  <p v-if="loading" class="rooms-state" role="status">Carregando salas e profissionais...</p>
  <template v-else-if="loaded">
    <p v-if="success" class="notice notice-success" role="status">{{ success }}</p>

    <section class="rooms-hero">
      <div>
        <span class="rooms-eyebrow">GESTÃO DOS AMBIENTES</span>
        <h3>Acompanhe cada sala da sua clínica<span class="heading-dot">.</span></h3>
        <p>Consulte as salas, organize bloqueios e configure as alocações.</p>
      </div>
      <div class="rooms-hero-actions">
        <button type="button" class="secondary-button" disabled title="Disponível em breve">+ Reservar sala · Em breve</button>
        <button type="button" class="secondary-button" @click="openBlocks">Bloquear período</button>
        <button type="button" class="action-button" @click="openCreate">+ Nova sala</button>
      </div>
    </section>

    <section class="rooms-metrics" aria-label="Resumo das salas">
      <article class="rooms-metric"><span class="metric-icon" aria-hidden="true">▦</span><span class="metric-label">Salas ativas</span><strong>{{ activeRooms }}</strong><small>Ambientes habilitados para utilização.</small></article>
      <article class="rooms-metric"><span class="metric-icon" aria-hidden="true">✓</span><span class="metric-label">Disponíveis agora</span><strong>—</strong><small>Disponibilidade ainda não integrada.</small></article>
      <article class="rooms-metric"><span class="metric-icon" aria-hidden="true">◷</span><span class="metric-label">Ocupadas agora</span><strong>—</strong><small>Ocupação ainda não integrada.</small></article>
      <article class="rooms-metric"><span class="metric-icon" aria-hidden="true">▣</span><span class="metric-label">Reservas de hoje</span><strong>—</strong><small>Reservas ainda não integradas.</small></article>
    </section>

    <section class="rooms-overview">
      <div class="rooms-overview-heading">
        <div><h3>Visão dos ambientes</h3><p>{{ filteredRooms.length }} de {{ rooms.length }} salas · Cadastro de ambientes</p></div>
        <div class="rooms-view-actions">
          <button type="button" class="secondary-button" disabled title="Disponível em breve">Realocar reservas · Em breve</button>
          <nav class="rooms-views" aria-label="Visualizações de salas">
            <button type="button" class="active" aria-current="page">Salas</button>
            <button type="button" disabled title="Disponível em breve">Utilizações do dia</button>
            <button type="button" disabled title="Disponível em breve">Planejamento</button>
          </nav>
        </div>
      </div>
      <div class="rooms-toolbar">
        <div class="rooms-filters" aria-label="Filtrar salas">
          <button type="button" :class="{ active: roomFilter === 'all' }" :aria-pressed="roomFilter === 'all'" @click="roomFilter = 'all'">Todas <span>{{ rooms.length }}</span></button>
          <button type="button" :class="{ active: roomFilter === 'active' }" :aria-pressed="roomFilter === 'active'" @click="roomFilter = 'active'">Ativas <span>{{ activeRooms }}</span></button>
          <button type="button" :class="{ active: roomFilter === 'maintenance' }" :aria-pressed="roomFilter === 'maintenance'" @click="roomFilter = 'maintenance'">Manutenção <span>{{ maintenanceRooms }}</span></button>
          <button type="button" :class="{ active: roomFilter === 'inactive' }" :aria-pressed="roomFilter === 'inactive'" @click="roomFilter = 'inactive'">Inativas <span>{{ inactiveRooms }}</span></button>
        </div>
        <label class="rooms-search"><span class="sr-only">Buscar sala</span><input v-model="search" type="search" placeholder="Buscar sala" /></label>
      </div>
      <p v-if="!filteredRooms.length" class="rooms-empty">{{ rooms.length ? 'Nenhuma sala encontrada para os filtros selecionados.' : 'Nenhuma sala cadastrada.' }}</p>
      <div v-else class="room-grid">
        <article v-for="room in filteredRooms" :key="room.uid" class="room-tile" :class="{ inactive: !room.is_active }" :style="room.color ? { borderTopColor: room.color } : undefined">
          <div class="room-tile-heading"><span class="room-icon" aria-hidden="true">▦</span><div><h4>{{ room.name }}</h4><small>{{ room.type ? `${room.type} · ` : '' }}{{ room.is_shared ? 'Uso compartilhado' : 'Uso exclusivo' }}{{ room.capacity ? ` · Capacidade: ${room.capacity}` : '' }}</small></div></div>
          <span class="room-status" :class="{ inactive: !room.is_active }">● {{ statusLabels[room.operational_status] }}</span>
          <dl v-if="room.resources || room.notes" class="room-details">
            <div v-if="room.resources"><dt>Recursos / equipamentos</dt><dd>{{ room.resources }}</dd></div>
            <div v-if="room.notes"><dt>Observações</dt><dd>{{ room.notes }}</dd></div>
          </dl>
          <p>Disponibilidade em tempo real ainda não integrada.</p>
          <div class="room-tile-actions">
            <label><input type="checkbox" :checked="room.is_shared" :disabled="saving" @change="setRoomShared(room, ($event.target as HTMLInputElement).checked)" /> Compartilhada</label>
            <button type="button" class="secondary-button" :disabled="saving" @click="toggleRoom(room)">{{ room.is_active ? 'Desativar' : 'Ativar' }}</button>
          </div>
        </article>
      </div>
    </section>

    <dialog ref="createDialog" class="room-dialog" aria-labelledby="create-room-title" aria-describedby="create-room-description" @cancel.prevent="closeCreate">
      <div class="room-dialog-heading">
        <div><h3 id="create-room-title">Nova sala<span class="heading-dot">.</span></h3><p id="create-room-description">Cadastre um ambiente para utilização nos atendimentos.</p></div>
        <button type="button" class="room-dialog-close" aria-label="Fechar" :disabled="saving" @click="closeCreate">×</button>
      </div>
      <form class="room-create-form" @submit.prevent="createRoom">
        <div class="room-form-grid">
          <label class="room-form-wide">Nome da sala *<input v-model="roomName" type="text" maxlength="120" required autofocus placeholder="Ex.: Sala 1" /></label>
          <label>Tipo da sala<input v-model="roomType" type="text" maxlength="120" placeholder="Ex.: Consultório" /></label>
          <label>Capacidade<input v-model.number="roomCapacity" type="number" min="1" max="65535" step="1" placeholder="Número de pessoas" /></label>
          <label>Cor de identificação<input v-model="roomColor" class="room-color-input" type="color" /></label>
          <label>Utilização<select v-model="roomShared"><option :value="false">Exclusiva</option><option :value="true">Simultânea</option></select></label>
          <label class="room-form-wide">Situação operacional<select v-model="roomStatus"><option value="active">Ativa</option><option value="maintenance">Manutenção</option><option value="inactive">Inativa</option></select></label>
          <label class="room-form-wide">Recursos / equipamentos<textarea v-model="roomResources" maxlength="5000" rows="3" placeholder="Ex.: Maca, mesa e cadeiras"></textarea></label>
          <label class="room-form-wide">Observações<textarea v-model="roomNotes" maxlength="5000" rows="3" placeholder="Informações adicionais sobre a sala"></textarea></label>
        </div>
        <p v-if="createError" class="error" role="alert">{{ createError }}</p>
        <div class="room-dialog-actions"><button type="button" class="secondary-button" :disabled="saving" @click="closeCreate">Cancelar</button><button type="submit" class="action-button" :disabled="saving || !roomName.trim()">{{ saving ? 'Salvando...' : 'Cadastrar sala' }}</button></div>
      </form>
    </dialog>

    <dialog ref="blockDialog" class="room-dialog" aria-labelledby="block-room-title" aria-describedby="block-room-description" @cancel.prevent="closeBlocks">
      <div class="room-dialog-heading">
        <div><h3 id="block-room-title">Bloquear período<span class="heading-dot">.</span></h3><p id="block-room-description">Bloqueios impedem a confirmação da sala, inclusive quando ela permite uso compartilhado.</p></div>
        <button type="button" class="room-dialog-close" aria-label="Fechar" :disabled="saving" @click="closeBlocks">×</button>
      </div>
      <form class="room-create-form" @submit.prevent="addBlock">
        <div class="room-form-grid">
          <label class="room-form-wide">Sala<select v-model="blockRoomUid" required autofocus><option value="">Selecione</option><option v-for="room in rooms.filter((item) => item.is_active)" :key="room.uid" :value="room.uid">{{ room.name }}</option></select></label>
          <label>Início<input v-model="blockStartsAt" type="datetime-local" required /></label>
          <label>Fim<input v-model="blockEndsAt" type="datetime-local" required /></label>
          <label class="room-form-wide">Motivo<input v-model="blockReason" type="text" maxlength="255" /></label>
        </div>
        <p v-if="blockError" class="error" role="alert">{{ blockError }}</p>
        <p v-if="blockSuccess" class="notice notice-success" role="status">{{ blockSuccess }}</p>
        <div class="room-dialog-actions"><button type="button" class="secondary-button" :disabled="saving" @click="closeBlocks">Fechar</button><button type="submit" class="action-button" :disabled="saving || !blockRoomUid || !blockStartsAt || !blockEndsAt">{{ saving ? 'Salvando...' : 'Bloquear sala' }}</button></div>
      </form>
      <div class="room-blocks-heading"><h4>Bloqueios cadastrados</h4></div>
      <p v-if="!blocks.length" class="rooms-empty">Nenhum bloqueio futuro.</p>
      <ul v-else class="rooms-list"><li v-for="block in blocks" :key="block.uid"><span><strong>{{ block.room.name }}</strong><small>{{ new Date(block.starts_at).toLocaleString('pt-BR') }}–{{ new Date(block.ends_at).toLocaleString('pt-BR') }}{{ block.reason ? ` · ${block.reason}` : '' }}</small></span><button type="button" class="secondary-button" :disabled="saving" @click="removeBlock(block)">Remover</button></li></ul>
    </dialog>

    <details class="rooms-settings">
      <summary><span><strong>Configurações de salas</strong><small>Modalidades de reserva e alocações semanais</small></span><span aria-hidden="true">⌄</span></summary>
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
      <h3>Modalidade por profissional</h3>
      <p>Profissionais dinâmicos escolhem a sala ao iniciar o atendimento. A grade semanal fica salva para possível reutilização.</p>
      <ul v-if="therapistModes.length" class="rooms-list"><li v-for="item in therapistModes" :key="item.therapist.uid"><span><strong>{{ item.therapist.name }}</strong><small>{{ item.explicit ? 'Modalidade configurada' : 'Modalidade inferida da grade existente' }}</small></span><div class="room-row-actions"><select v-model="item.mode" :disabled="saving"><option value="fixed">Fixa</option><option value="dynamic">Dinâmica</option></select><button type="button" class="secondary-button" :disabled="saving" @click="saveTherapistMode(item)">Salvar</button></div></li></ul>
      <p v-else class="rooms-empty">Nenhum profissional ativo.</p>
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
    </details>
  </template>
</template>

<style scoped>
.rooms-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 20px; margin-bottom: 24px; }
.rooms-heading h2 { margin-top: 7px; }
.rooms-hero { display: flex; align-items: center; justify-content: space-between; gap: 24px; padding: 28px; border: 1px solid var(--tenant-border, #dae9dd); border-radius: 14px; background: var(--tenant-surface, #edf5ee); }
.rooms-eyebrow { color: var(--tenant-muted, #718379); font-size: 10px; font-weight: 750; letter-spacing: 1.4px; }
.rooms-hero h3 { margin: 10px 0 7px; color: var(--tenant-ink, #294a38); font-family: Georgia, serif; font-size: 24px; font-weight: 400; }
.rooms-hero p, .rooms-overview-heading p { margin: 0; color: var(--tenant-muted, #718379); font-size: 12px; line-height: 1.6; }
.rooms-hero-actions, .rooms-view-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.rooms-hero-actions .secondary-button { background: #fff; }
.rooms-hero-actions button:disabled, .rooms-view-actions button:disabled { cursor: not-allowed; }
.rooms-metrics { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-top: 16px; }
.rooms-metric { display: grid; justify-items: start; gap: 7px; min-width: 0; padding: 18px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 12px; background: #fff; }
.metric-icon, .room-icon { display: grid; place-items: center; width: 36px; height: 36px; flex-shrink: 0; border-radius: 10px; background: var(--tenant-surface, #edf5ee); color: var(--tenant-ink, #285d43); font-size: 18px; }
.metric-label { margin-top: 4px; color: var(--tenant-muted, #718379); font-size: 10px; font-weight: 750; letter-spacing: .5px; text-transform: uppercase; }
.rooms-metric strong { color: var(--tenant-ink, #294a38); font-size: 23px; line-height: 1; }
.rooms-metric small, .room-tile small { color: var(--tenant-muted, #718379); font-size: 11px; line-height: 1.5; }
.rooms-overview { margin-top: 28px; }
.rooms-overview-heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; }
.rooms-overview-heading h3 { margin: 0 0 4px; color: var(--tenant-ink, #294a38); font-size: 17px; }
.rooms-views { display: flex; flex-wrap: wrap; gap: 3px; padding: 4px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 9px; background: #fff; }
.rooms-views button, .rooms-filters button { padding: 9px 11px; border: 0; border-radius: 6px; background: transparent; color: var(--tenant-muted, #718379); font-size: 12px; font-weight: 650; }
.rooms-views button.active, .rooms-filters button.active { background: var(--tenant-surface, #edf5ee); color: var(--tenant-ink, #285d43); }
.rooms-views button:disabled { opacity: .55; }
.rooms-toolbar { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin: 20px 0 16px; }
.rooms-filters { display: flex; flex-wrap: wrap; gap: 4px; }
.rooms-search input { width: 240px; max-width: 100%; height: 40px; font-size: 12px; }
.room-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 290px), 1fr)); gap: 14px; }
.room-tile { min-width: 0; padding: 20px; border: 1px solid var(--tenant-border, #e5ece6); border-top: 3px solid var(--tenant-primary, #285d43); border-radius: 12px; background: #fff; }
.room-tile.inactive { border-top-color: var(--tenant-border, #cbd6ce); }
.room-tile-heading { display: flex; align-items: center; gap: 12px; }
.room-tile h4 { margin: 0 0 3px; overflow-wrap: anywhere; color: var(--tenant-ink, #294a38); font-size: 15px; }
.room-status { display: inline-block; margin-top: 18px; padding: 5px 9px; border-radius: 6px; background: var(--tenant-surface, #edf5ee); color: var(--tenant-ink, #285d43); font-size: 11px; font-weight: 700; }
.room-status.inactive { background: #f0f1f0; color: #626963; }
.room-details { display: grid; gap: 8px; margin: 16px 0 0; color: var(--tenant-muted, #718379); font-size: 11px; }
.room-details dt { font-weight: 700; }
.room-details dd { margin: 3px 0 0; overflow-wrap: anywhere; white-space: pre-wrap; }
.room-tile p { min-height: 34px; margin: 18px 0; color: var(--tenant-muted, #718379); font-size: 12px; line-height: 1.5; }
.room-tile-actions { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; padding-top: 14px; border-top: 1px solid var(--tenant-border, #e5ece6); }
.room-tile-actions label { display: flex; align-items: center; gap: 6px; color: var(--tenant-muted, #718379); font-size: 12px; }
.room-tile-actions input { width: auto; height: auto; }
.room-tile-actions .secondary-button { min-height: 36px; padding: 0 12px; font-size: 12px; }
.rooms-card { margin-bottom: 18px; }
.rooms-card form { max-width: none; margin-top: 18px; }
.room-dialog { width: min(660px, calc(100% - 32px)); max-height: calc(100dvh - 32px); padding: 28px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 14px; background: #fff; box-shadow: 0 20px 60px rgba(20, 35, 27, .2); }
.room-dialog::backdrop { background: rgba(20, 35, 27, .48); }
.room-dialog-heading { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; }
.room-dialog-heading h3 { margin: 0 0 6px; color: var(--tenant-ink, #294a38); font-family: Georgia, serif; font-size: 25px; font-weight: 400; }
.room-dialog-heading p { margin: 0; color: var(--tenant-muted, #718379); font-size: 12px; line-height: 1.5; }
.room-dialog-close { flex-shrink: 0; padding: 0 4px; border: 0; background: transparent; color: var(--tenant-muted, #718379); font-size: 26px; line-height: 1; }
.room-create-form { display: block; margin-top: 22px; }
.room-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
.room-form-grid label { display: grid; gap: 7px; min-width: 0; margin: 0; }
.room-form-wide { grid-column: 1 / -1; }
.room-form-grid input, .room-form-grid select { min-width: 0; height: 44px; }
.room-form-grid textarea { height: auto; min-height: 78px; padding: 12px 15px; resize: vertical; font: inherit; }
.room-form-grid .room-color-input { width: 100%; padding: 5px; cursor: pointer; }
.room-dialog-actions { display: flex; justify-content: flex-end; flex-wrap: wrap; gap: 10px; margin-top: 24px; }
.room-blocks-heading { margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--tenant-border, #e5ece6); }
.room-blocks-heading h4 { margin: 0; color: var(--tenant-ink, #294a38); font-size: 13px; }
.rooms-settings { margin-top: 24px; }
.rooms-settings > summary { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 18px 20px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 12px; background: #fff; color: var(--tenant-ink, #294a38); cursor: pointer; list-style: none; }
.rooms-settings > summary::-webkit-details-marker { display: none; }
.rooms-settings > summary strong, .rooms-settings > summary small { display: block; }
.rooms-settings > summary strong { font-size: 14px; }
.rooms-settings > summary small { margin-top: 4px; color: var(--tenant-muted, #718379); font-size: 12px; }
.rooms-settings .rooms-card { margin-top: 12px; }
.rooms-card > p { color: var(--tenant-muted, #718379); font-size: 12px; line-height: 1.6; }
.rooms-mode-row, .room-assignment-form { display: flex; flex-wrap: wrap; align-items: end; gap: 12px; }
.rooms-mode-row { margin-top: 18px; }
.rooms-mode-row label { display: flex; align-items: center; gap: 7px; margin: 0; }
.rooms-mode-row input { width: auto; height: auto; }
.room-assignment-form label { display: grid; flex: 1 1 140px; gap: 6px; margin: 0; }
.room-row-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
.room-row-actions label { display: flex; align-items: center; gap: 6px; margin: 0; color: var(--tenant-muted, #718379); font-size: 11px; }
.room-row-actions input { width: auto; height: auto; }
.room-row-actions select { min-width: 120px; min-height: 38px; }
.room-assignment-form .action-button { min-height: 40px; }
.rooms-list { display: grid; gap: 8px; margin: 16px 0 0; padding: 0; list-style: none; }
.rooms-list li { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 8px; }
.rooms-list li span { display: grid; gap: 3px; }
.rooms-list strong { color: var(--tenant-ink, #294a38); font-size: 13px; }
.rooms-list small, .rooms-empty { color: var(--tenant-muted, #718379); font-size: 12px; }
.rooms-empty { margin-top: 14px; }
.rooms-state { color: var(--tenant-muted, #718379); }
@media (max-width: 900px) {
  .rooms-hero { align-items: flex-start; flex-direction: column; }
  .rooms-metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 600px) {
  .rooms-heading { align-items: flex-start; flex-direction: column; }
  .rooms-hero { padding: 22px; }
  .rooms-metric { padding: 14px; }
  .rooms-search, .rooms-search input { width: 100%; }
  .rooms-card { padding: 20px; }
  .rooms-list li { align-items: flex-start; flex-direction: column; }
  .room-dialog { padding: 20px; }
  .room-form-grid { grid-template-columns: minmax(0, 1fr); }
  .room-form-wide { grid-column: auto; }
}
</style>
