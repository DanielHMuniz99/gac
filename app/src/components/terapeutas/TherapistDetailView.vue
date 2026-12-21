<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { getCsrfToken, request } from '../../api'

const emit = defineEmits<{ 'session-expired': [] }>()

interface Therapist {
  uid: string
  name: string
  cpf: string | null
  cellphone: string | null
  birth_date: string | null
  email: string
  role: 'therapist' | 'master'
  is_active: boolean
  must_change_password: boolean
  created_at: string
}

const route = useRoute()
const therapist = ref<Therapist | null>(null)
const loading = ref(true)
const error = ref('')
const availability = ref<Array<{ day_of_week: number; starts_at: string; ends_at: string }>>([])
const availabilityLoading = ref(false)
const availabilitySaving = ref(false)
const availabilityError = ref('')
const availabilitySuccess = ref('')
interface Opening { uid: string; starts_on: string; ends_on: string; starts_at: string; ends_at: string; slot_minutes: number }
interface Block { uid: string; starts_at: string; ends_at: string; reason: string | null }
const openings = ref<Opening[]>([])
const blocks = ref<Block[]>([])
const openingForm = ref({ starts_on: '', ends_on: '', starts_at: '', ends_at: '', slot_minutes: 30 })
const blockForm = ref({ starts_at: '', ends_at: '', reason: '' })
const adjustmentBusy = ref(false)
const adjustmentError = ref('')
interface InsuranceOption { uid: string; name: string }
interface InsuranceRange { day_of_week: number; starts_at: string; ends_at: string }
interface ReturnRange { day_of_week: number | null; specific_date: string | null; starts_at: string; ends_at: string; is_active: boolean }
interface InsuranceAssignment { insurance_uid: string; name: string; is_active: boolean; availability: InsuranceRange[]; free_return: boolean; return_days: number | null; return_availability: ReturnRange[] }
const insuranceOptions = ref<InsuranceOption[]>([])
const insuranceAssignments = ref<InsuranceAssignment[]>([])
const insuranceSaving = ref(false)
const insuranceError = ref('')
const insuranceSuccess = ref('')
interface ServiceOption { uid: string; name: string; duration_minutes: number; is_active: boolean }
const serviceOptions = ref<ServiceOption[]>([])
const selectedServiceUids = ref<string[]>([])
const servicesSaving = ref(false)
const servicesError = ref('')
const servicesSuccess = ref('')
const weekDays = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado']
const initials = computed(() => therapist.value?.name.trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase() ?? '•')
type TabId = 'details' | 'availability' | 'adjustments' | 'insurances' | 'services'
const activeTab = ref<TabId>('details')
const tabs = computed<{ id: TabId; label: string }[]>(() => [
  { id: 'details', label: 'Dados pessoais' },
  ...(therapist.value?.role === 'therapist' ? [
    { id: 'availability' as const, label: 'Disponibilidade' },
    { id: 'adjustments' as const, label: 'Aberturas e bloqueios' },
    { id: 'insurances' as const, label: 'Convênios' },
    { id: 'services' as const, label: 'Serviços' },
  ] : []),
])

function navigateTabs(event: KeyboardEvent, index: number) {
  let nextIndex: number
  if (event.key === 'ArrowRight') nextIndex = (index + 1) % tabs.value.length
  else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + tabs.value.length) % tabs.value.length
  else if (event.key === 'Home') nextIndex = 0
  else if (event.key === 'End') nextIndex = tabs.value.length - 1
  else return
  event.preventDefault()
  const next = tabs.value[nextIndex]
  if (!next) return
  activeTab.value = next.id
  document.getElementById(`therapist-tab-${next.id}`)?.focus()
}

async function load(uid: string) {
  loading.value = true
  error.value = ''
  therapist.value = null
  try {
    const response = await request(`/api/therapists/${uid}`)
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 404) throw new Error('Terapeuta não encontrado.')
    if (!response.ok) throw new Error('Não foi possível carregar o terapeuta.')
    therapist.value = (await response.json()).therapist
    await loadAvailability(uid)
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar o terapeuta.'
  } finally {
    loading.value = false
  }
}

async function loadAvailability(uid: string) {
  availabilityLoading.value = true
  availabilityError.value = ''
  try {
    const response = await request(`/api/therapists/${uid}/availability`)
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error('Não foi possível carregar a disponibilidade.')
    availability.value = (await response.json()).availability
    await loadAdjustments(uid)
    await loadInsuranceRules(uid)
    await loadTherapistServices(uid)
  } catch (cause) {
    availabilityError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar a disponibilidade.'
  } finally {
    availabilityLoading.value = false
  }
}

async function loadTherapistServices(uid: string) {
  const response = await request(`/api/therapists/${uid}/services`)
  if (!response.ok) throw new Error('Não foi possível carregar os serviços do profissional.')
  const data = await response.json()
  serviceOptions.value = data.services
  selectedServiceUids.value = data.service_uids
}

async function saveTherapistServices() {
  if (!therapist.value) return
  servicesSaving.value = true
  servicesError.value = ''
  servicesSuccess.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request(`/api/therapists/${therapist.value.uid}/services`, {
      method: 'PUT', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ service_uids: selectedServiceUids.value }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Não foi possível salvar os serviços.')
    serviceOptions.value = data.services
    selectedServiceUids.value = data.service_uids
    servicesSuccess.value = 'Serviços do profissional salvos.'
  } catch (cause) {
    servicesError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível salvar os serviços.'
  } finally { servicesSaving.value = false }
}

async function loadInsuranceRules(uid: string) {
  const response = await request(`/api/therapists/${uid}/insurances`)
  if (!response.ok) throw new Error('Não foi possível carregar os convênios do profissional.')
  const data = await response.json()
  insuranceOptions.value = data.insurances
  insuranceAssignments.value = data.assignments
}

function addInsurance(uid: string) {
  const insurance = insuranceOptions.value.find((item) => item.uid === uid)
  if (insurance && !insuranceAssignments.value.some((item) => item.insurance_uid === uid)) {
    insuranceAssignments.value.push({ insurance_uid: uid, name: insurance.name, is_active: true, availability: [], free_return: false, return_days: null, return_availability: [] })
  }
}

function addInsuranceRange(assignment: InsuranceAssignment) {
  assignment.availability.push({ day_of_week: 1, starts_at: '', ends_at: '' })
}

function addReturnRange(assignment: InsuranceAssignment, specific: boolean) {
  const date = localToday()
  assignment.return_availability.push({ day_of_week: specific ? null : 1, specific_date: specific ? date : null, starts_at: '', ends_at: '', is_active: true })
}

function setReturnRangeType(range: ReturnRange, type: 'weekly' | 'specific') {
  if (type === 'weekly') {
    range.day_of_week = 1
    range.specific_date = null
  } else {
    range.day_of_week = null
    range.specific_date = localToday()
  }
}

function localToday() {
  const today = new Date()
  return `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`
}

async function saveInsuranceRules() {
  if (!therapist.value) return
  insuranceSaving.value = true
  insuranceError.value = ''
  insuranceSuccess.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request(`/api/therapists/${therapist.value.uid}/insurances`, {
      method: 'PUT', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ assignments: insuranceAssignments.value.map(({ insurance_uid, availability, free_return, return_days, return_availability }) => ({ insurance_uid, availability, free_return, return_days: free_return ? return_days : null, return_availability })) }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Confira as faixas e tente novamente.')
    insuranceOptions.value = data.insurances
    insuranceAssignments.value = data.assignments
    insuranceSuccess.value = 'Convênios e faixas salvos.'
  } catch (cause) {
    insuranceError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível salvar.'
  } finally { insuranceSaving.value = false }
}

async function loadAdjustments(uid: string) {
  const response = await request(`/api/therapists/${uid}/availability-adjustments`)
  if (!response.ok) throw new Error('Não foi possível carregar aberturas e bloqueios.')
  const data = await response.json()
  openings.value = data.openings
  blocks.value = data.blocks
}

async function submitAdjustment(kind: 'opening' | 'block') {
  if (!therapist.value) return
  adjustmentBusy.value = true
  adjustmentError.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request(`/api/therapists/${therapist.value.uid}/availability-${kind === 'opening' ? 'openings' : 'blocks'}`, {
      method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify(kind === 'opening' ? openingForm.value : blockForm.value),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Confira os dados e tente novamente.')
    if (kind === 'opening') openingForm.value = { starts_on: '', ends_on: '', starts_at: '', ends_at: '', slot_minutes: 30 }
    else blockForm.value = { starts_at: '', ends_at: '', reason: '' }
    await loadAdjustments(therapist.value.uid)
  } catch (cause) {
    adjustmentError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível salvar.'
  } finally { adjustmentBusy.value = false }
}

async function removeAdjustment(kind: 'opening' | 'block', itemUid: string) {
  if (!therapist.value) return
  adjustmentBusy.value = true
  adjustmentError.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request(`/api/therapists/${therapist.value.uid}/availability-${kind === 'opening' ? 'openings' : 'blocks'}/${itemUid}`, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': token } })
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error('Não foi possível remover o item.')
    await loadAdjustments(therapist.value.uid)
  } catch (cause) { adjustmentError.value = cause instanceof Error ? cause.message : 'Não foi possível remover o item.' }
  finally { adjustmentBusy.value = false }
}

function addRange(day: number) {
  availability.value.push({ day_of_week: day, starts_at: '', ends_at: '' })
}

function removeRange(index: number) {
  availability.value.splice(index, 1)
}

async function saveAvailability() {
  if (!therapist.value) return
  availabilitySaving.value = true
  availabilityError.value = ''
  availabilitySuccess.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request(`/api/therapists/${therapist.value.uid}/availability`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ availability: availability.value }),
    })
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 422) throw new Error('Confira os horários: cada fim deve ser posterior ao início e as faixas não podem se sobrepor.')
    if (!response.ok) throw new Error('Não foi possível salvar a disponibilidade.')
    availability.value = (await response.json()).availability
    availabilitySuccess.value = 'Disponibilidade semanal salva.'
  } catch (cause) {
    availabilityError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível salvar a disponibilidade.'
  } finally {
    availabilitySaving.value = false
  }
}

function formatDateOnly(value: string) {
  const [year, month, day] = value.slice(0, 10).split('-').map(Number)
  return new Date(year, month - 1, day).toLocaleDateString('pt-BR')
}

function formatCpf(value: string | null) {
  const digits = value?.replace(/\D/g, '') ?? ''
  return digits.length === 11 ? digits.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4') : value || '—'
}

function formatCellphone(value: string | null) {
  const digits = value?.replace(/\D/g, '') ?? ''
  if (digits.length === 11) return digits.replace(/(\d{2})(\d{5})(\d{4})/, '($1) $2-$3')
  if (digits.length === 10) return digits.replace(/(\d{2})(\d{4})(\d{4})/, '($1) $2-$3')
  return value || '—'
}

watch(() => route.params.uid, (uid) => {
  activeTab.value = 'details'
  if (typeof uid === 'string') load(uid)
}, { immediate: true })
</script>

<template>
  <header class="section-heading heading-row profile-heading">
    <div>
      <span class="section-label">EQUIPE</span>
      <h2>Detalhes do profissional<span class="heading-dot">.</span></h2>
      <p class="subtitle">Identificação e acesso à plataforma.</p>
    </div>
    <RouterLink to="/terapeutas" class="secondary-button">← Voltar</RouterLink>
  </header>
  <p v-if="loading" class="empty-state" role="status">Carregando...</p>
  <p v-else-if="error" class="error notice-error" role="alert">{{ error }}</p>
  <div v-else-if="therapist" class="therapist-workspace content-card">
    <div class="profile-summary">
      <div class="profile-avatar" aria-hidden="true">{{ initials }}</div>
      <div class="profile-primary">
        <h3>{{ therapist.name }}</h3>
        <p>{{ therapist.email }}</p>
      </div>
      <div class="profile-badges">
        <span class="profile-badge role-badge">{{ therapist.role === 'master' ? 'Administrador' : 'Colaborador' }}</span>
        <span class="profile-badge" :class="therapist.is_active ? 'active-badge' : 'inactive-badge'">{{ therapist.is_active ? 'Ativo' : 'Inativo' }}</span>
      </div>
    </div>

    <nav class="therapist-tabs" role="tablist" aria-label="Informações do profissional">
      <button
        v-for="(tab, index) in tabs"
        :id="`therapist-tab-${tab.id}`"
        :key="tab.id"
        type="button"
        role="tab"
        :class="{ active: activeTab === tab.id }"
        :aria-selected="activeTab === tab.id"
        :aria-controls="`therapist-panel-${tab.id}`"
        :tabindex="activeTab === tab.id ? 0 : -1"
        @click="activeTab = tab.id"
        @keydown="navigateTabs($event, index)"
      >{{ tab.label }}</button>
    </nav>
    <p v-if="therapist.role === 'therapist' && availabilityError" class="workspace-notice error notice-error" role="alert">{{ availabilityError }}</p>

  <section v-show="activeTab === 'details'" id="therapist-panel-details" class="profile-card" role="tabpanel" aria-labelledby="therapist-tab-details" tabindex="0">
    <div class="profile-sections">
      <section class="profile-section" aria-labelledby="identification-title">
        <h4 id="identification-title">Identificação</h4>
        <dl class="profile-detail-grid">
          <div class="profile-detail"><dt>CPF</dt><dd>{{ formatCpf(therapist.cpf) }}</dd></div>
          <div class="profile-detail"><dt>Celular</dt><dd>{{ formatCellphone(therapist.cellphone) }}</dd></div>
          <div class="profile-detail"><dt>Data de nascimento</dt><dd>{{ therapist.birth_date ? formatDateOnly(therapist.birth_date) : '—' }}</dd></div>
        </dl>
      </section>

      <section class="profile-section" aria-labelledby="access-title">
        <h4 id="access-title">Acesso ao sistema</h4>
        <dl class="profile-detail-grid">
          <div class="profile-detail"><dt>E-mail de acesso</dt><dd>{{ therapist.email }}</dd></div>
          <div class="profile-detail"><dt>Senha</dt><dd>{{ therapist.must_change_password ? 'Troca pendente no primeiro acesso' : 'Senha definida pelo usuário' }}</dd></div>
        </dl>
      </section>
    </div>

    <footer class="profile-footer">
      <span>Usuário cadastrado em {{ formatDateOnly(therapist.created_at) }}</span>
    </footer>
  </section>
  <section v-if="therapist.role === 'therapist'" v-show="activeTab === 'availability'" id="therapist-panel-availability" class="availability-card" role="tabpanel" aria-labelledby="therapist-tab-availability" tabindex="0">
    <header class="availability-heading">
      <div>
        <h3 id="availability-title">Disponibilidade semanal</h3>
        <p>Defina os intervalos recorrentes em que este profissional pode atender.</p>
      </div>
      <button type="button" class="action-button" :disabled="availabilityLoading || availabilitySaving" @click="saveAvailability">
        {{ availabilitySaving ? 'Salvando...' : 'Salvar disponibilidade' }}
      </button>
    </header>
    <p v-if="availabilityLoading" class="empty-state" role="status">Carregando horários...</p>
    <p v-if="availabilitySuccess" class="notice-success" role="status">{{ availabilitySuccess }}</p>
    <div v-if="!availabilityLoading" class="availability-days">
      <section v-for="(day, dayIndex) in weekDays" :key="day" class="availability-day">
        <div class="availability-day-heading">
          <h4>{{ day }}</h4>
          <button type="button" class="text-button" @click="addRange(dayIndex)">+ Adicionar horário</button>
        </div>
        <div v-if="!availability.some((range) => range.day_of_week === dayIndex)" class="availability-empty">Sem horários configurados</div>
        <div v-for="(range, rangeIndex) in availability.filter((item) => item.day_of_week === dayIndex)" :key="`${dayIndex}-${rangeIndex}`" class="availability-range">
          <label :for="`availability-start-${dayIndex}-${rangeIndex}`">Início</label>
          <input :id="`availability-start-${dayIndex}-${rangeIndex}`" v-model="range.starts_at" type="time" required />
          <label :for="`availability-end-${dayIndex}-${rangeIndex}`">Fim</label>
          <input :id="`availability-end-${dayIndex}-${rangeIndex}`" v-model="range.ends_at" type="time" required />
          <button type="button" class="secondary-button" :aria-label="`Remover intervalo de ${day}`" @click="removeRange(availability.indexOf(range))">Remover</button>
        </div>
      </section>
    </div>
  </section>
  <section v-if="therapist.role === 'therapist'" v-show="activeTab === 'adjustments'" id="therapist-panel-adjustments" class="availability-card adjustments-section" role="tabpanel" aria-labelledby="therapist-tab-adjustments" tabindex="0">
      <h3>Aberturas e bloqueios</h3>
      <p>Adicione horários extras por período ou bloqueie períodos de ausência.</p>
      <p v-if="adjustmentError" class="error notice-error" role="alert">{{ adjustmentError }}</p>
      <div class="adjustment-forms">
        <form class="adjustment-form" @submit.prevent="submitAdjustment('opening')">
          <h4>Abrir horários extras</h4>
          <div class="adjustment-fields">
            <label>De<input v-model="openingForm.starts_on" type="date" required /></label>
            <label>Até<input v-model="openingForm.ends_on" type="date" required /></label>
            <label>Início<input v-model="openingForm.starts_at" type="time" required /></label>
            <label>Fim<input v-model="openingForm.ends_at" type="time" required /></label>
            <label>Duração da vaga<select v-model.number="openingForm.slot_minutes"><option :value="30">30 min</option><option :value="45">45 min</option><option :value="60">60 min</option><option :value="90">90 min</option><option :value="120">120 min</option></select></label>
          </div>
          <button class="action-button" type="submit" :disabled="adjustmentBusy">Adicionar abertura</button>
          <ul v-if="openings.length" class="adjustment-list"><li v-for="opening in openings" :key="opening.uid">{{ formatDateOnly(opening.starts_on) }}–{{ formatDateOnly(opening.ends_on) }}, {{ opening.starts_at }}–{{ opening.ends_at }} · {{ opening.slot_minutes }} min <button type="button" class="text-button" :disabled="adjustmentBusy" @click="removeAdjustment('opening', opening.uid)">Remover</button></li></ul>
          <p v-else class="availability-empty">Nenhuma abertura futura.</p>
        </form>
        <form class="adjustment-form" @submit.prevent="submitAdjustment('block')">
          <h4>Bloquear horário</h4>
          <div class="adjustment-fields">
            <label>Início<input v-model="blockForm.starts_at" type="datetime-local" required /></label>
            <label>Fim<input v-model="blockForm.ends_at" type="datetime-local" required /></label>
            <label class="wide-field">Motivo (opcional)<input v-model="blockForm.reason" type="text" maxlength="255" /></label>
          </div>
          <button class="action-button" type="submit" :disabled="adjustmentBusy">Adicionar bloqueio</button>
          <ul v-if="blocks.length" class="adjustment-list"><li v-for="block in blocks" :key="block.uid">{{ new Date(block.starts_at).toLocaleString('pt-BR') }}–{{ new Date(block.ends_at).toLocaleString('pt-BR') }}<span v-if="block.reason"> · {{ block.reason }}</span> <button type="button" class="text-button" :disabled="adjustmentBusy" @click="removeAdjustment('block', block.uid)">Remover</button></li></ul>
          <p v-else class="availability-empty">Nenhum bloqueio futuro.</p>
        </form>
      </div>
  </section>
  <section v-if="therapist.role === 'therapist'" v-show="activeTab === 'insurances'" id="therapist-panel-insurances" class="insurance-card" role="tabpanel" aria-labelledby="therapist-tab-insurances" tabindex="0">
    <header class="availability-heading">
      <div><h3 id="insurance-rules-title">Convênios aceitos</h3><p>Sem faixas definidas, o vínculo não restringe a jornada semanal do profissional.</p></div>
      <button type="button" class="action-button" :disabled="insuranceSaving" @click="saveInsuranceRules">{{ insuranceSaving ? 'Salvando...' : 'Salvar convênios' }}</button>
    </header>
    <p v-if="insuranceError" class="error notice-error" role="alert">{{ insuranceError }}</p>
    <p v-if="insuranceSuccess" class="notice-success" role="status">{{ insuranceSuccess }}</p>
    <div class="insurance-add">
      <label for="insurance-select">Adicionar convênio ativo</label>
      <select id="insurance-select" :value="''" @change="addInsurance(($event.target as HTMLSelectElement).value)">
        <option value="">Selecione...</option>
        <option v-for="option in insuranceOptions.filter((item) => !insuranceAssignments.some((selected) => selected.insurance_uid === item.uid))" :key="option.uid" :value="option.uid">{{ option.name }}</option>
      </select>
    </div>
    <div v-if="insuranceAssignments.length" class="insurance-assignment-list">
      <section v-for="assignment in insuranceAssignments" :key="assignment.insurance_uid" class="insurance-assignment">
        <header><h4>{{ assignment.name }}</h4><button type="button" class="text-button" @click="insuranceAssignments = insuranceAssignments.filter((item) => item.insurance_uid !== assignment.insurance_uid)">Remover vínculo</button></header>
        <p class="availability-empty">Sem faixas: usa a disponibilidade normal. Com faixas, somente os intervalos abaixo serão aceitos.</p>
        <button type="button" class="text-button" @click="addInsuranceRange(assignment)">+ Adicionar faixa semanal</button>
        <div v-for="(range, index) in assignment.availability" :key="index" class="insurance-range">
          <label>Dia<select v-model.number="range.day_of_week"><option v-for="(day, dayIndex) in weekDays" :key="day" :value="dayIndex">{{ day }}</option></select></label>
          <label>Início<input v-model="range.starts_at" type="time" required /></label>
          <label>Fim<input v-model="range.ends_at" type="time" required /></label>
          <button type="button" class="secondary-button" @click="assignment.availability.splice(index, 1)">Remover faixa</button>
        </div>
        <div class="return-settings">
          <label class="return-toggle"><input v-model="assignment.free_return" type="checkbox" /> Permite retorno gratuito</label>
          <template v-if="assignment.free_return">
            <label class="return-days">Prazo máximo após atendimento anterior (dias)<input v-model.number="assignment.return_days" type="number" min="1" max="365" required /></label>
            <p class="availability-empty">Janelas semanais e específicas da data são somadas. Sem janela aplicável, vale a disponibilidade normal.</p>
            <div class="return-actions"><button type="button" class="text-button" @click="addReturnRange(assignment, false)">+ Janela semanal</button><button type="button" class="text-button" @click="addReturnRange(assignment, true)">+ Data específica</button></div>
            <div v-for="(range, index) in assignment.return_availability" :key="`return-${index}`" class="return-range">
              <label>Aplicação<select :value="range.specific_date ? 'specific' : 'weekly'" @change="setReturnRangeType(range, ($event.target as HTMLSelectElement).value as 'weekly' | 'specific')"><option value="weekly">Semanal</option><option value="specific">Data específica</option></select></label>
              <label v-if="range.specific_date">Data<input v-model="range.specific_date" type="date" :min="localToday()" required /></label>
              <label v-else>Dia<select v-model.number="range.day_of_week"><option v-for="(day, dayIndex) in weekDays" :key="day" :value="dayIndex">{{ day }}</option></select></label>
              <label>Início<input v-model="range.starts_at" type="time" required /></label>
              <label>Fim<input v-model="range.ends_at" type="time" required /></label>
              <label class="return-active"><input v-model="range.is_active" type="checkbox" /> Ativa</label>
              <button type="button" class="secondary-button" @click="assignment.return_availability.splice(index, 1)">Remover</button>
            </div>
          </template>
        </div>
      </section>
    </div>
    <p v-else class="availability-empty">Nenhum convênio vinculado.</p>
  </section>
  <section v-if="therapist.role === 'therapist'" v-show="activeTab === 'services'" id="therapist-panel-services" class="insurance-card" role="tabpanel" aria-labelledby="therapist-tab-services" tabindex="0">
    <header class="availability-heading">
      <div><h3 id="therapist-services-title">Serviços atendidos</h3><p>Somente os serviços selecionados poderão ser agendados com este profissional.</p></div>
      <button type="button" class="action-button" :disabled="servicesSaving" @click="saveTherapistServices">{{ servicesSaving ? 'Salvando...' : 'Salvar serviços' }}</button>
    </header>
    <p v-if="servicesError" class="error notice-error" role="alert">{{ servicesError }}</p>
    <p v-if="servicesSuccess" class="notice-success" role="status">{{ servicesSuccess }}</p>
    <div v-if="serviceOptions.length" class="therapist-service-options">
      <label v-for="service in serviceOptions" :key="service.uid" class="therapist-service-option" :class="{ 'service-option-inactive': !service.is_active }">
        <input v-model="selectedServiceUids" type="checkbox" :value="service.uid" />
        <span><strong>{{ service.name }}</strong><small>{{ service.duration_minutes }} min{{ service.is_active ? '' : ' · inativo' }}</small></span>
      </label>
    </div>
    <p v-else class="availability-empty">Nenhum serviço cadastrado. Cadastre um serviço antes de vinculá-lo.</p>
  </section>
  </div>
</template>

<style scoped>
.profile-heading { margin-bottom: 30px; }
.therapist-workspace { margin-top: 0; padding: 0; overflow: hidden; }
.therapist-tabs { display: flex; gap: 6px; padding: 12px 18px 0; border-bottom: 1px solid var(--tenant-border, #e5ece6); overflow-x: auto; }
.therapist-tabs button { flex-shrink: 0; padding: 13px 14px; border: 0; border-bottom: 2px solid transparent; background: transparent; color: var(--tenant-muted, #718379); font-size: 13px; font-weight: 650; cursor: pointer; }
.therapist-tabs button.active { border-bottom-color: var(--tenant-ink, #285d43); color: var(--tenant-ink, #285d43); }
.therapist-tabs button:focus-visible { outline: 2px solid var(--tenant-ink, #285d43); outline-offset: -3px; }
.workspace-notice { margin: 20px 28px 0; }
.profile-card { margin-top: 0; padding: 0; overflow: hidden; }
.profile-summary { display: flex; align-items: center; gap: 18px; padding: 28px; background: var(--tenant-surface-subtle, #f7f9f7); border-bottom: 1px solid var(--tenant-border, #e5ece6); }
.profile-avatar { display: grid; flex: 0 0 58px; width: 58px; height: 58px; place-items: center; border-radius: 18px; background: var(--tenant-surface, #e7f0e8); color: var(--tenant-ink, #285d43); font-size: 19px; font-weight: 750; }
.profile-primary { min-width: 0; }
.profile-primary h3 { margin: 0 0 5px; color: var(--tenant-ink, #294a38); font-family: Georgia, serif; font-size: 24px; font-weight: 400; }
.profile-primary p { overflow-wrap: anywhere; }
.profile-badges { display: flex; flex-wrap: wrap; gap: 8px; margin-left: auto; }
.profile-badge { display: inline-flex; align-items: center; min-height: 28px; padding: 0 11px; border-radius: 20px; font-size: 11px; font-weight: 700; }
.role-badge { background: var(--tenant-surface, #eaf2eb); color: var(--tenant-ink, #285d43); }
.active-badge { background: #eaf5ec; color: #356d49; }
.inactive-badge { background: #f2eeee; color: #8a5555; }
.profile-sections { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
.profile-section { min-width: 0; padding: 26px 28px; }
.profile-section + .profile-section { border-left: 1px solid var(--tenant-border, #e5ece6); }
.profile-section h4 { margin: 0 0 18px; color: var(--tenant-ink, #294a38); font-size: 13px; font-weight: 750; }
.profile-detail-grid { display: grid; gap: 16px; margin: 0; }
.profile-detail { min-width: 0; }
.profile-detail dt { margin-bottom: 5px; color: var(--tenant-muted, #718379); font-size: 11px; font-weight: 650; }
.profile-detail dd { margin: 0; color: var(--tenant-ink, #233832); font-size: 14px; font-weight: 650; overflow-wrap: anywhere; }
.profile-footer { padding: 15px 28px; border-top: 1px solid var(--tenant-border, #e5ece6); color: var(--tenant-muted, #718379); font-size: 11px; }
.availability-card { padding: 26px 28px; }
.insurance-card { padding: 26px 28px; }
.therapist-service-options { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-top: 18px; }
.therapist-service-option { display: flex !important; align-items: flex-start; gap: 10px !important; padding: 12px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 8px; cursor: pointer; }
.therapist-service-option input { width: 16px; height: 16px; margin-top: 2px; }
.therapist-service-option span { display: grid; gap: 4px; }
.therapist-service-option strong { font-size: 12px; }
.therapist-service-option small { color: var(--tenant-muted, #718379); font-size: 10px; }
.service-option-inactive { opacity: .55; cursor: not-allowed; }
.insurance-add { display: grid; grid-template-columns: auto minmax(200px, 360px); align-items: center; gap: 12px; margin: 20px 0; color: var(--tenant-muted, #718379); font-size: 12px; }
.insurance-add select, .insurance-range select, .insurance-range input { min-width: 0; height: 38px; padding: 0 8px; font-size: 12px; }
.insurance-assignment-list { display: grid; gap: 12px; }
.insurance-assignment { padding: 16px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 10px; }
.insurance-assignment > header { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.insurance-assignment h4 { margin: 0; font-size: 13px; }
.insurance-assignment > p { margin: 8px 0; }
.insurance-range { display: grid; grid-template-columns: minmax(130px, 1fr) minmax(100px, .7fr) minmax(100px, .7fr) auto; align-items: end; gap: 10px; margin-top: 10px; }
.insurance-range label { display: grid; gap: 5px; color: var(--tenant-muted, #718379); font-size: 11px; }
.return-settings { margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--tenant-border, #e5ece6); }
.return-toggle, .return-active { display: flex !important; align-items: center; gap: 8px !important; }
.return-toggle input, .return-active input { width: 16px; height: 16px; }
.return-days { display: grid; max-width: 280px; gap: 5px; margin-top: 10px; color: var(--tenant-muted, #718379); font-size: 11px; }
.return-days input, .return-range select, .return-range input:not([type=checkbox]) { min-width: 0; height: 38px; padding: 0 8px; font-size: 12px; }
.return-actions { display: flex; flex-wrap: wrap; gap: 14px; margin: 10px 0; }
.return-range { display: grid; grid-template-columns: minmax(120px, .9fr) minmax(130px, 1fr) minmax(95px, .7fr) minmax(95px, .7fr) auto auto; align-items: end; gap: 8px; margin-top: 10px; }
.return-range label { display: grid; gap: 5px; color: var(--tenant-muted, #718379); font-size: 11px; }
.adjustments-section > h3 { margin-bottom: 5px; }
.adjustments-section > p { color: var(--tenant-muted, #718379); font-size: 12px; }
.adjustment-forms { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin-top: 18px; }
.adjustment-form { min-width: 0; padding: 16px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 10px; }
.adjustment-form h4 { margin: 0 0 12px; font-size: 13px; }
.adjustment-fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-bottom: 14px; }
.adjustment-fields label { display: grid; gap: 5px; color: var(--tenant-muted, #718379); font-size: 11px; }
.adjustment-fields input, .adjustment-fields select { min-width: 0; height: 38px; padding: 0 8px; font-size: 12px; }
.wide-field { grid-column: 1 / -1; }
.adjustment-list { display: grid; gap: 8px; margin: 14px 0 0; padding: 0; list-style: none; font-size: 11px; }
.adjustment-list li { display: flex; flex-wrap: wrap; align-items: center; gap: 5px; padding-top: 8px; border-top: 1px solid var(--tenant-border, #e5ece6); }
.availability-heading { display: flex; align-items: center; justify-content: space-between; gap: 18px; }
.availability-heading h3 { margin-bottom: 5px; }
.availability-days { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin-top: 22px; }
.availability-day { min-width: 0; padding: 16px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 10px; }
.availability-day-heading { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 10px; }
.availability-day-heading h4 { margin: 0; color: var(--tenant-ink, #294a38); font-size: 13px; }
.availability-empty { padding: 8px 0; color: var(--tenant-muted, #718379); font-size: 12px; }
.availability-range { display: grid; grid-template-columns: auto minmax(0, 1fr) auto minmax(0, 1fr) auto; align-items: center; gap: 8px; margin-top: 9px; }
.availability-range label { color: var(--tenant-muted, #718379); font-size: 11px; }
.availability-range input { min-width: 0; height: 38px; padding: 0 8px; font-size: 12px; }
.availability-range .secondary-button { min-height: 38px; padding: 0 10px; font-size: 11px; }
@media (max-width: 760px) {
  .profile-summary { align-items: flex-start; flex-wrap: wrap; padding: 22px; }
  .profile-badges { width: 100%; margin-left: 76px; }
  .profile-sections { grid-template-columns: 1fr; }
  .profile-section { padding: 22px; }
  .profile-section + .profile-section { border-top: 1px solid var(--tenant-border, #e5ece6); border-left: 0; }
  .profile-footer { padding: 15px 22px; }
  .therapist-tabs { padding-left: 12px; padding-right: 12px; }
  .workspace-notice { margin-left: 22px; margin-right: 22px; }
  .availability-card { padding: 22px; }
  .availability-heading { align-items: flex-start; flex-direction: column; }
  .availability-days { grid-template-columns: 1fr; }
  .adjustment-forms { grid-template-columns: 1fr; }
  .insurance-card { padding: 22px; }
  .therapist-service-options { grid-template-columns: 1fr; }
  .insurance-add { grid-template-columns: 1fr; }
  .insurance-range { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .insurance-range .secondary-button { grid-column: 1 / -1; justify-self: end; }
  .return-range { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .return-range > .secondary-button { grid-column: 2; justify-self: end; }
  .availability-range { grid-template-columns: auto minmax(0, 1fr) auto minmax(0, 1fr); }
  .availability-range .secondary-button { grid-column: 2 / -1; justify-self: end; }
}
</style>
