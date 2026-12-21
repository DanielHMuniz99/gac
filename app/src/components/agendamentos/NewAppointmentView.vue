<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import MonthCalendar from '../MonthCalendar.vue'
import { getCsrfToken, request } from '../../api'

const emit = defineEmits<{ 'session-expired': [] }>()

const modes = [
  { id: 'service', title: 'Agendar serviço', description: 'Atendimento com paciente, profissional, convênio e serviço.' },
  { id: 'event', title: 'Agendar evento', description: 'Reuniões, plantões, bloqueios ou atividades coletivas.' },
] as const
type Mode = typeof modes[number]['id']

const mode = ref<Mode>('service')
const eventName = ref('')
const visibility = ref('publico')
const eventDate = ref('')
const eventTime = ref('')
const eventDuration = ref(60)
const selectedEventTherapistUids = ref<string[]>([])
const selectedDate = ref(new Date())
const selectedTime = ref('')
const availableSlots = ref<Array<{ starts_at: string; ends_at: string }>>([])
const availabilityLoading = ref(false)
const availabilityError = ref('')
const appointmentType = ref<'consultation' | 'return'>('consultation')
const availableDateKeys = ref<string[]>([])
const calendarHolidays = ref<Array<{ date: string; name: string; behavior: 'block' | 'allow' | 'confirm' }>>([])
const calendarAvailabilityReady = ref(false)
const calendarAvailabilityError = ref('')
const calendarRange = ref({ from: '', to: '' })
const comments = ref([{ id: 0, text: '' }])
let nextCommentId = 1
interface Patient { uid: string; name: string; birth_date: string; guardian_name: string | null; phone: string | null; email: string | null; is_active: boolean }
interface Therapist { uid: string; name: string; email: string; role: 'therapist' | 'master'; is_active: boolean }
interface Insurance { uid: string; name: string; description: string | null; is_active: boolean }
interface Service { uid: string; name: string; duration_minutes: number; price: string | null; is_active: boolean }
const patients = ref<Patient[]>([])
const selectedPatientUid = ref('')
const patientsLoading = ref(false)
const patientsError = ref('')
const therapists = ref<Therapist[]>([])
const selectedTherapistUid = ref('')
const therapistsLoading = ref(false)
const therapistsError = ref('')
const therapistServiceUids = ref<string[]>([])
const therapistServicesLoading = ref(false)
const therapistServicesError = ref('')
const insurances = ref<Insurance[]>([])
const selectedInsuranceUid = ref('')
const insurancesLoading = ref(false)
const insurancesError = ref('')
const services = ref<Service[]>([])
const selectedServiceUid = ref('')
const servicesLoading = ref(false)
const servicesError = ref('')
const showNewPatient = ref(false)
const patientSaving = ref(false)
const patientError = ref('')
const appointmentSaving = ref(false)
const appointmentError = ref('')
const appointmentSuccess = ref('')
const newPatient = ref({ name: '', birth_date: '', guardian_name: '', phone: '', email: '' })

const selectedMode = computed(() => modes.find((item) => item.id === mode.value)!.title)
const selectedPatientName = computed(() => patients.value.find((patient) => patient.uid === selectedPatientUid.value)?.name ?? 'Não selecionado')
const selectedTherapistName = computed(() => therapists.value.find((therapist) => therapist.uid === selectedTherapistUid.value)?.name ?? 'Ainda não definido')
const selectedEventTherapistNames = computed(() => therapists.value.filter((therapist) => selectedEventTherapistUids.value.includes(therapist.uid)).map((therapist) => therapist.name).join(', ') || 'Nenhum profissional selecionado')
const selectedInsuranceName = computed(() => insurances.value.find((insurance) => insurance.uid === selectedInsuranceUid.value)?.name ?? 'Particular / sem convênio')
const selectedService = computed(() => services.value.find((service) => service.uid === selectedServiceUid.value))
const selectedDateKey = computed(() => {
  const year = selectedDate.value.getFullYear()
  const month = String(selectedDate.value.getMonth() + 1).padStart(2, '0')
  const day = String(selectedDate.value.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
})
const selectedCalendarHoliday = computed(() => calendarHolidays.value.find((holiday) => holiday.date === selectedDateKey.value) ?? null)
const summaryDate = computed(() => mode.value === 'event'
  ? (!eventDate.value && !eventTime.value
      ? 'Aguardando escolha'
      : `${eventDate.value ? eventDate.value.split('-').reverse().join('/') : 'Sem data'}${eventTime.value ? ` às ${eventTime.value}` : ''}`)
  : `${selectedDate.value.toLocaleDateString('pt-BR')}${selectedTime.value ? ` às ${selectedTime.value}` : ' · horário não selecionado'}`)

let availabilityRequest = 0
let calendarRequest = 0
let therapistServicesRequest = 0
async function loadTherapistServices(uid: string) {
  const requestId = ++therapistServicesRequest
  therapistServiceUids.value = []
  therapistServicesError.value = ''
  if (!uid) { therapistServicesLoading.value = false; return }
  therapistServicesLoading.value = true
  try {
    const response = await request(`/api/therapists/${uid}/services`)
    if (requestId !== therapistServicesRequest) return
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error('Não foi possível carregar os serviços deste profissional.')
    const data = await response.json()
    therapistServiceUids.value = data.service_uids
    if (selectedServiceUid.value && !therapistServiceUids.value.includes(selectedServiceUid.value)) selectedServiceUid.value = ''
    therapistServicesLoading.value = false
    void loadAvailableSlots()
    if (calendarRange.value.from && calendarRange.value.to) void loadAvailableDates(calendarRange.value)
  } catch (cause) {
    if (requestId === therapistServicesRequest) therapistServicesError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar os serviços deste profissional.'
  } finally { if (requestId === therapistServicesRequest) therapistServicesLoading.value = false }
}

watch(selectedTherapistUid, (uid) => { void loadTherapistServices(uid) })

async function loadAvailableSlots() {
  const requestId = ++availabilityRequest
  selectedTime.value = ''
  availableSlots.value = []
  appointmentType.value = 'consultation'
  availabilityError.value = ''
  if (mode.value !== 'service' || !selectedTherapistUid.value || !therapistServiceUids.value.length || therapistServicesLoading.value || therapistServicesError.value) {
    availabilityLoading.value = false
    return
  }
  availabilityLoading.value = true
  try {
    const query = new URLSearchParams({ therapist_uid: selectedTherapistUid.value, date: selectedDateKey.value })
    if (selectedPatientUid.value) query.set('patient_uid', selectedPatientUid.value)
    if (selectedServiceUid.value) query.set('service_uid', selectedServiceUid.value)
    if (selectedInsuranceUid.value) query.set('insurance_uid', selectedInsuranceUid.value)
    const response = await request(`/api/availability/slots?${query.toString()}`)
    if (requestId !== availabilityRequest) return
    if (response.status === 401) { emit('session-expired'); return }
    const data = await response.json().catch(() => ({}))
    if (!response.ok) throw new Error(data.message || 'Não foi possível consultar os horários.')
    availableSlots.value = data.slots
    appointmentType.value = data.appointment_type
  } catch (cause) {
    if (requestId === availabilityRequest) availabilityError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível consultar os horários.'
  } finally {
    if (requestId === availabilityRequest) availabilityLoading.value = false
  }
}

async function loadAvailableDates(range: { from: string; to: string }) {
  calendarRange.value = range
  const requestId = ++calendarRequest
  availableDateKeys.value = []
  calendarHolidays.value = []
  calendarAvailabilityReady.value = false
  calendarAvailabilityError.value = ''
  if (mode.value !== 'service' || !selectedTherapistUid.value || !therapistServiceUids.value.length || therapistServicesLoading.value || therapistServicesError.value) return
  try {
    const query = new URLSearchParams({ therapist_uid: selectedTherapistUid.value, from: range.from, to: range.to })
    if (selectedPatientUid.value) query.set('patient_uid', selectedPatientUid.value)
    if (selectedServiceUid.value) query.set('service_uid', selectedServiceUid.value)
    if (selectedInsuranceUid.value) query.set('insurance_uid', selectedInsuranceUid.value)
    const response = await request(`/api/availability/days?${query.toString()}`)
    if (requestId !== calendarRequest) return
    if (response.status === 401) { emit('session-expired'); return }
    const data = await response.json().catch(() => ({}))
    if (!response.ok) throw new Error(data.message || 'Não foi possível consultar os dias disponíveis.')
    availableDateKeys.value = data.available_dates
    calendarHolidays.value = data.calendar_holidays ?? []
    calendarAvailabilityReady.value = true
  } catch (cause) {
    if (requestId === calendarRequest) calendarAvailabilityError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível consultar os dias disponíveis.'
  }
}

watch([selectedDateKey, selectedTherapistUid, selectedServiceUid, selectedInsuranceUid, selectedPatientUid, mode], () => {
  void loadAvailableSlots()
  if (calendarRange.value.from && calendarRange.value.to) void loadAvailableDates(calendarRange.value)
})

async function createAppointment() {
  const isEvent = mode.value === 'event'
  if (isEvent && (!eventName.value.trim() || !eventDate.value || !eventTime.value || (visibility.value === 'publico' && selectedEventTherapistUids.value.length === 0))) return
  if (!isEvent && (!selectedPatientUid.value || !selectedTherapistUid.value || !selectedServiceUid.value || !selectedTime.value)) return
  appointmentSaving.value = true
  appointmentError.value = ''
  appointmentSuccess.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request('/api/appointments', {
      method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify(isEvent ? {
        type: 'event',
        event_title: eventName.value.trim(),
        visibility: visibility.value === 'privado' ? 'private' : 'public',
        participant_uids: selectedEventTherapistUids.value,
        date: eventDate.value,
        starts_at: eventTime.value,
        duration_minutes: eventDuration.value,
        notes: comments.value.map((comment) => comment.text.trim()).filter(Boolean).join('\n') || null,
      } : {
        type: 'service',
        patient_uid: selectedPatientUid.value,
        therapist_uid: selectedTherapistUid.value,
        service_uid: selectedServiceUid.value,
        insurance_uid: selectedInsuranceUid.value || null,
        date: selectedDateKey.value,
        starts_at: selectedTime.value,
        notes: comments.value.map((comment) => comment.text.trim()).filter(Boolean).join('\n') || null,
      }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 422) throw new Error(data.errors?.starts_at?.[0] || data.message || 'Confira os dados e tente novamente.')
    if (!response.ok) throw new Error(data.message || 'Não foi possível salvar o agendamento.')
    if (isEvent) {
      appointmentSuccess.value = `Evento “${data.appointment.event_title}” salvo para ${data.appointment.starts_at.slice(11)}.`
      return
    }
    const billingMessage = data.appointment.charge
      ? ` Cobrança pendente de ${Number(data.appointment.charge.amount).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })} gerada.`
      : data.appointment.appointment_type === 'return' ? ' Retorno gratuito, sem cobrança.' : ''
    appointmentSuccess.value = `Agendamento salvo para ${data.appointment.starts_at.slice(11)}. A situação inicial é pendente.${billingMessage}`
    await loadAvailableSlots()
    if (calendarRange.value.from && calendarRange.value.to) await loadAvailableDates(calendarRange.value)
  } catch (cause) {
    appointmentError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível salvar o agendamento.'
  } finally { appointmentSaving.value = false }
}

async function loadPatients() {
  patientsLoading.value = true
  patientsError.value = ''
  try {
    const response = await request('/api/patients')
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 403) throw new Error('Você não tem permissão para listar pacientes.')
    if (!response.ok) throw new Error('Não foi possível carregar os pacientes.')
    const data: { patients: Patient[] } = await response.json()
    patients.value = data.patients
  } catch (cause) {
    patientsError.value = cause instanceof Error ? cause.message : 'Não foi possível carregar os pacientes.'
  } finally {
    patientsLoading.value = false
  }
}

async function loadTherapists() {
  therapistsLoading.value = true
  therapistsError.value = ''
  try {
    const response = await request('/api/therapists')
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 403) throw new Error('Você não tem permissão para listar profissionais.')
    if (!response.ok) throw new Error('Não foi possível carregar os profissionais.')
    const data: { therapists: Therapist[] } = await response.json()
    therapists.value = data.therapists.filter((therapist) => therapist.role === 'therapist')
  } catch (cause) {
    therapistsError.value = cause instanceof Error ? cause.message : 'Não foi possível carregar os profissionais.'
  } finally {
    therapistsLoading.value = false
  }
}

async function loadInsurances() {
  insurancesLoading.value = true
  insurancesError.value = ''
  try {
    const response = await request('/api/insurances')
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 403) throw new Error('Você não tem permissão para listar convênios.')
    if (!response.ok) throw new Error('Não foi possível carregar os convênios.')
    const data: { insurances: Insurance[] } = await response.json()
    insurances.value = data.insurances
  } catch (cause) {
    insurancesError.value = cause instanceof Error ? cause.message : 'Não foi possível carregar os convênios.'
  } finally {
    insurancesLoading.value = false
  }
}

async function loadServices() {
  servicesLoading.value = true
  servicesError.value = ''
  try {
    const response = await request('/api/services')
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 403) throw new Error('Você não tem permissão para listar serviços.')
    if (!response.ok) throw new Error('Não foi possível carregar os serviços.')
    const data: { services: Service[] } = await response.json()
    services.value = data.services
  } catch (cause) {
    servicesError.value = cause instanceof Error ? cause.message : 'Não foi possível carregar os serviços.'
  } finally {
    servicesLoading.value = false
  }
}

function closeNewPatient() {
  showNewPatient.value = false
  patientError.value = ''
}

async function createPatient() {
  patientSaving.value = true
  patientError.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request('/api/patients', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({
        ...newPatient.value,
        guardian_name: newPatient.value.guardian_name || null,
        phone: newPatient.value.phone || null,
        email: newPatient.value.email || null,
      }),
    })
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 403) throw new Error('Você não tem permissão para cadastrar pacientes.')
    if (response.status === 422) {
      const data: { errors?: Record<string, string[]> } = await response.json()
      const field = Object.keys(data.errors ?? {})[0]
      const messages: Record<string, string> = {
        name: 'Informe o nome do paciente.',
        birth_date: 'Informe uma data de nascimento válida, posterior a 01/01/1900 e não futura.',
        email: 'Informe um e-mail válido.',
      }
      throw new Error((field && messages[field]) || 'Verifique os dados informados e tente novamente.')
    }
    if (!response.ok) throw new Error('Não foi possível cadastrar o paciente.')
    const data: { patient: Patient } = await response.json()
    patients.value = [...patients.value, data.patient].sort((a, b) => a.name.localeCompare(b.name, 'pt-BR'))
    selectedPatientUid.value = data.patient.uid
    newPatient.value = { name: '', birth_date: '', guardian_name: '', phone: '', email: '' }
    closeNewPatient()
  } catch (cause) {
    patientError.value = cause instanceof TypeError
      ? 'Não foi possível conectar à API.'
      : cause instanceof Error ? cause.message : 'Não foi possível cadastrar o paciente.'
  } finally {
    patientSaving.value = false
  }
}

onMounted(() => {
  void loadPatients()
  void loadTherapists()
  void loadInsurances()
  void loadServices()
})
</script>

<template>
  <header class="section-heading appointment-heading">
    <div>
      <h2>Novo agendamento<span class="heading-dot">.</span></h2>
      <p class="subtitle">Cadastre um atendimento ou evento na agenda.</p>
    </div>
    <div class="heading-actions">
      <button type="button" class="hero-outline" disabled>Calendário operacional</button>
      <RouterLink to="/agendamentos" class="secondary-button">← Voltar para agenda</RouterLink>
    </div>
  </header>

  <div class="appointment-layout">
    <div>
      <section class="content-card form-card" aria-labelledby="appointment-mode-title">
        <h3 id="appointment-mode-title">Tipo de agendamento</h3>
        <p>Escolha o tipo para visualizar os campos correspondentes.</p>
        <div class="mode-grid">
          <button
            v-for="item in modes"
            :key="item.id"
            type="button"
            class="option-card mode-option"
            :class="{ 'mode-option-active': mode === item.id }"
            :aria-pressed="mode === item.id"
            @click="mode = item.id"
          >
            <strong>{{ item.title }}</strong>
            <small>{{ item.description }}</small>
          </button>
        </div>
      </section>

      <section class="content-card form-card appointment-form" aria-labelledby="appointment-data-title">
        <h3 id="appointment-data-title">Dados do agendamento</h3>
        <p>{{ mode === 'event' ? 'Informe os dados e os participantes do evento.' : 'Preencha os dados para consultar horários e salvar o atendimento.' }}</p>
        <form @submit.prevent="createAppointment">
          <template v-if="mode === 'event'">
            <label for="event-name">Nome para o evento</label>
            <input id="event-name" v-model="eventName" type="text" maxlength="180" required placeholder="Ex.: reunião clínica ou treinamento" />

            <fieldset class="visibility-field">
              <legend>Visibilidade do evento</legend>
              <div class="visibility-options">
                <label class="visibility-option">
                  <input v-model="visibility" type="radio" value="publico" name="visibility" />
                  <span><strong>Público</strong><small>Visível na agenda geral da empresa.</small></span>
                </label>
                <label class="visibility-option">
                  <input v-model="visibility" type="radio" value="privado" name="visibility" />
                  <span><strong>Privado</strong><small>Visível para você e os profissionais selecionados.</small></span>
                </label>
              </div>
            </fieldset>
            <fieldset class="event-participants">
              <legend>Profissionais participantes</legend>
              <p class="field-help">Eventos públicos precisam ter ao menos um profissional. Eventos privados podem ser pessoais.</p>
              <p v-if="therapistsError" class="error" role="alert">{{ therapistsError }} <button type="button" class="text-button" @click="loadTherapists">Tentar novamente</button></p>
              <p v-else-if="therapistsLoading" class="field-help" role="status">Carregando profissionais...</p>
              <p v-else-if="!therapists.length" class="field-help">Nenhum profissional cadastrado.</p>
              <label v-for="therapist in therapists" :key="therapist.uid" class="event-participant-option">
                <input v-model="selectedEventTherapistUids" type="checkbox" :value="therapist.uid" :disabled="!therapist.is_active" />
                <span>{{ therapist.name }}{{ therapist.is_active ? '' : ' (inativo)' }}</span>
              </label>
            </fieldset>
          </template>

          <template v-else>
            <div class="field-heading">
              <label for="appointment-patient">Paciente existente</label>
              <button type="button" class="secondary-button" @click="showNewPatient = true">+ Novo paciente</button>
            </div>
            <p v-if="patientsError" class="error" role="alert">{{ patientsError }} <button type="button" class="text-button" @click="loadPatients">Tentar novamente</button></p>
            <select id="appointment-patient" v-model="selectedPatientUid" :disabled="patientsLoading || Boolean(patientsError)">
              <option value="" disabled>{{ patientsLoading ? 'Carregando pacientes...' : patients.length ? 'Selecione um paciente' : 'Nenhum paciente cadastrado' }}</option>
              <option v-for="patient in patients" :key="patient.uid" :value="patient.uid" :disabled="!patient.is_active">{{ patient.name }}{{ patient.is_active ? '' : ' (inativo)' }}</option>
            </select>
          </template>

          <div v-if="mode === 'service'" class="field-grid">
            <div v-if="mode === 'service'">
              <label for="appointment-professional">Profissional</label>
              <p v-if="therapistsError" class="error" role="alert">{{ therapistsError }} <button type="button" class="text-button" @click="loadTherapists">Tentar novamente</button></p>
              <select id="appointment-professional" v-model="selectedTherapistUid" :disabled="therapistsLoading || Boolean(therapistsError)">
                <option value="" disabled>{{ therapistsLoading ? 'Carregando profissionais...' : therapists.length ? 'Selecione um profissional' : 'Nenhum profissional cadastrado' }}</option>
                <option v-for="therapist in therapists" :key="therapist.uid" :value="therapist.uid" :disabled="!therapist.is_active">
                  {{ therapist.name }}{{ therapist.is_active ? '' : ' (inativo)' }}
                </option>
              </select>
            </div>
            <div v-if="mode === 'service'">
              <label for="appointment-insurance">Convênio</label>
              <p v-if="insurancesError" class="error" role="alert">{{ insurancesError }} <button type="button" class="text-button" @click="loadInsurances">Tentar novamente</button></p>
              <select id="appointment-insurance" v-model="selectedInsuranceUid" :disabled="insurancesLoading || Boolean(insurancesError)">
                <option value="">Particular / Sem convênio</option>
                <option v-for="insurance in insurances" :key="insurance.uid" :value="insurance.uid" :disabled="!insurance.is_active">
                  {{ insurance.name }}{{ insurance.is_active ? '' : ' (inativo)' }}
                </option>
              </select>
            </div>
          </div>
          <template v-if="mode === 'service'">
            <div class="field-heading">
              <label for="appointment-service">Serviço</label>
              <RouterLink to="/servicos/novo" class="secondary-button">+ Novo serviço</RouterLink>
            </div>
            <p v-if="servicesError" class="error" role="alert">{{ servicesError }} <button type="button" class="text-button" @click="loadServices">Tentar novamente</button></p>
            <p v-if="therapistServicesError" class="error" role="alert">{{ therapistServicesError }} <button type="button" class="text-button" @click="loadTherapistServices(selectedTherapistUid)">Tentar novamente</button></p>
            <p v-else-if="selectedTherapistUid && !therapistServicesLoading && !therapistServiceUids.length" class="field-help">Nenhum serviço ativo está vinculado a este profissional.</p>
            <select id="appointment-service" v-model="selectedServiceUid" :disabled="servicesLoading || therapistServicesLoading || !selectedTherapistUid || Boolean(servicesError) || Boolean(therapistServicesError)">
              <option value="">{{ servicesLoading || therapistServicesLoading ? 'Carregando serviços...' : !selectedTherapistUid ? 'Selecione um profissional primeiro' : therapistServiceUids.length ? 'Selecione um serviço' : 'Nenhum serviço vinculado' }}</option>
              <option v-for="service in services" :key="service.uid" :value="service.uid" :disabled="!service.is_active || !therapistServiceUids.includes(service.uid)">
                {{ service.name }} · {{ service.duration_minutes }} min{{ service.price ? ` · ${Number(service.price).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}` : '' }}{{ !service.is_active ? ' (inativo)' : !therapistServiceUids.includes(service.uid) ? ' (não vinculado)' : '' }}
              </option>
            </select>

            <div class="calendar-section">
              <div class="calendar-title">
                <div>
                  <h3>Calendário inteligente</h3>
                  <p>Selecione uma data para consultar os horários compatíveis.</p>
                </div>
              </div>
              <MonthCalendar v-model="selectedDate" :available-dates="availableDateKeys" :availability-ready="calendarAvailabilityReady" :disable-past="true" @month-change="loadAvailableDates" />
              <div class="slot-picker" aria-live="polite">
                <p v-if="selectedCalendarHoliday" class="calendar-holiday-note">{{ selectedCalendarHoliday.name }}: {{ selectedCalendarHoliday.behavior === 'block' ? 'a agenda fica fechada nesta data.' : selectedCalendarHoliday.behavior === 'confirm' ? 'horários liberados com aviso.' : 'horários liberados normalmente.' }}</p>
                <p v-if="calendarAvailabilityError" class="error" role="alert">{{ calendarAvailabilityError }}</p>
                <p v-if="!selectedTherapistUid" class="condition-note">Selecione um profissional para consultar a disponibilidade.</p>
                <p v-else-if="availabilityLoading" class="condition-note" role="status">Consultando horários...</p>
                <p v-else-if="availabilityError" class="error" role="alert">{{ availabilityError }}</p>
                <template v-else>
                  <p class="condition-note">{{ selectedService ? `Vagas de ${selectedService.duration_minutes} minutos` : 'Prévia com duração padrão de 30 minutos' }}</p>
                  <p v-if="!availableSlots.length" class="condition-note">Nenhum horário disponível nesta data.</p>
                  <div v-else class="slot-grid">
                    <button v-for="slot in availableSlots" :key="slot.starts_at" type="button" class="slot-button" :class="{ 'slot-selected': selectedTime === slot.starts_at }" :aria-pressed="selectedTime === slot.starts_at" @click="selectedTime = slot.starts_at">
                      {{ slot.starts_at }}<small>até {{ slot.ends_at }}</small>
                    </button>
                  </div>
                  <p v-if="appointmentType === 'return'" class="notice notice-success">Este agendamento está dentro da regra de retorno gratuito do convênio.</p>
                </template>
              </div>
            </div>
          </template>

          <div v-else class="field-grid">
            <div>
              <label for="event-date">Data</label>
              <input id="event-date" v-model="eventDate" type="date" required />
            </div>
            <div>
              <label for="event-time">Hora</label>
              <input id="event-time" v-model="eventTime" type="time" required />
            </div>
            <div>
              <label for="event-duration">Duração (minutos)</label>
              <input id="event-duration" v-model.number="eventDuration" type="number" min="10" max="720" step="10" required />
            </div>
          </div>

          <div class="comments">
            <label for="appointment-comment-0">Observações / Comentários</label>
            <div v-for="(comment, index) in comments" :key="comment.id" class="comment-row">
              <label v-if="index > 0" :for="`appointment-comment-${comment.id}`" class="sr-only">Comentário {{ index + 1 }}</label>
              <textarea :id="`appointment-comment-${comment.id}`" v-model="comment.text" placeholder="Escreva uma observação..."></textarea>
              <button v-if="index > 0" type="button" class="secondary-button" :aria-label="`Remover comentário ${index + 1}`" @click="comments.splice(index, 1)">Remover</button>
            </div>
            <button type="button" class="secondary-button inline-action" @click="comments.push({ id: nextCommentId++, text: '' })">+ Adicionar comentário</button>
          </div>

          <div class="form-actions">
            <RouterLink to="/agendamentos" class="secondary-button">Voltar</RouterLink>
            <button type="submit" class="action-button" :disabled="appointmentSaving || (mode === 'service' ? (!selectedPatientUid || !selectedTherapistUid || !selectedServiceUid || !selectedTime) : (!eventName.trim() || !eventDate || !eventTime || eventDuration < 10 || eventDuration > 720 || (visibility === 'publico' && !selectedEventTherapistUids.length)))">{{ appointmentSaving ? 'Salvando...' : mode === 'event' ? 'Salvar evento' : 'Salvar agendamento' }}</button>
          </div>
          <p v-if="appointmentError" class="error" role="alert">{{ appointmentError }}</p>
          <p v-if="appointmentSuccess" class="notice notice-success" role="status">{{ appointmentSuccess }}</p>
        </form>
      </section>
    </div>

    <aside class="appointment-sidebar">
      <section class="content-card form-card" aria-labelledby="summary-title">
        <h3 id="summary-title">Resumo rápido</h3>
        <p>As informações são apenas uma prévia.</p>
        <dl class="summary-list">
          <div><dt>Modo atual</dt><dd>{{ selectedMode }}</dd></div>
          <div><dt>Paciente</dt><dd>{{ mode === 'event' ? 'Não se aplica' : selectedPatientName }}</dd></div>
          <div><dt>Profissional</dt><dd>{{ mode === 'event' ? selectedEventTherapistNames : selectedTherapistName }}</dd></div>
          <div v-if="mode === 'service'"><dt>Convênio</dt><dd>{{ selectedInsuranceName }}</dd></div>
          <div><dt>{{ mode === 'event' ? 'Evento' : 'Serviço' }}</dt><dd>{{ mode === 'event' ? eventName || 'Aguardando nome' : selectedService?.name || 'Aguardando seleção' }}</dd></div>
          <div v-if="mode === 'service' && selectedPatientUid && selectedInsuranceUid"><dt>Tipo</dt><dd>{{ appointmentType === 'return' ? 'Retorno' : 'Consulta' }}</dd></div>
          <div v-if="mode === 'service' && selectedService"><dt>Duração</dt><dd>{{ selectedService.duration_minutes }} min</dd></div>
          <div v-if="mode === 'event'"><dt>Duração</dt><dd>{{ eventDuration }} min</dd></div>
          <div><dt>Data e hora</dt><dd>{{ summaryDate }}</dd></div>
        </dl>
      </section>
      <section class="content-card form-card" aria-labelledby="guidance-title">
        <h3 id="guidance-title">Boas práticas</h3>
        <p>Confira os dados antes de registrar um atendimento ou evento.</p>
        <p v-if="mode === 'service'" class="condition-note">Use um paciente já cadastrado para manter o histórico organizado.</p>
        <p class="condition-note">Para reuniões e atividades sem atendimento individual, utilize o modo de evento.</p>
      </section>
    </aside>
  </div>

  <div v-if="showNewPatient" class="patient-modal-backdrop" @click.self="closeNewPatient">
    <section class="patient-modal content-card form-card" role="dialog" aria-modal="true" aria-labelledby="new-patient-title">
      <div class="patient-modal-heading">
        <div>
          <h3 id="new-patient-title">Novo paciente</h3>
          <p>Cadastre os dados básicos para continuar o agendamento.</p>
        </div>
        <button type="button" class="patient-modal-close" aria-label="Fechar" :disabled="patientSaving" @click="closeNewPatient">×</button>
      </div>
      <form @submit.prevent="createPatient">
        <label for="quick-patient-name">Nome completo</label>
        <input id="quick-patient-name" v-model="newPatient.name" type="text" required maxlength="255" autocomplete="name" />
        <label for="quick-patient-birth-date">Data de nascimento</label>
        <input id="quick-patient-birth-date" v-model="newPatient.birth_date" type="date" required :max="new Date().toISOString().slice(0, 10)" min="1900-01-02" />
        <div class="field-grid">
          <div>
            <label for="quick-patient-guardian">Responsável <span class="optional">(opcional)</span></label>
            <input id="quick-patient-guardian" v-model="newPatient.guardian_name" type="text" maxlength="255" />
          </div>
          <div>
            <label for="quick-patient-phone">Telefone <span class="optional">(opcional)</span></label>
            <input id="quick-patient-phone" v-model="newPatient.phone" type="tel" maxlength="30" />
          </div>
        </div>
        <label for="quick-patient-email">E-mail <span class="optional">(opcional)</span></label>
        <input id="quick-patient-email" v-model="newPatient.email" type="email" maxlength="255" autocomplete="email" />
        <p v-if="patientError" class="error" role="alert">{{ patientError }}</p>
        <div class="form-actions">
          <button type="button" class="secondary-button" :disabled="patientSaving" @click="closeNewPatient">Cancelar</button>
          <button type="submit" class="action-button" :disabled="patientSaving">{{ patientSaving ? 'Salvando...' : 'Cadastrar e selecionar' }}</button>
        </div>
      </form>
    </section>
  </div>
</template>

<style scoped>
.appointment-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 24px; }
.heading-actions { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
.hero-outline { min-height: 43px; padding: 0 19px; border: 1px solid var(--tenant-border, #dce5de); border-radius: 8px; background: #fff; color: var(--tenant-muted, #597061); font-size: 13px; font-weight: 650; opacity: .7; cursor: not-allowed; }
.mode-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-top: 20px; }
.mode-option-active { outline: 2px solid var(--tenant-ink, #285d43); outline-offset: -2px; }
.appointment-layout { display: grid; grid-template-columns: minmax(0, 2fr) minmax(220px, 1fr); gap: 20px; align-items: start; }
.appointment-form form { max-width: none; }
.field-heading { display: flex; align-items: end; justify-content: space-between; gap: 12px; margin: 20px 0 8px; }
.field-heading label { margin: 0; }
.field-heading button { min-height: 36px; }
.appointment-form :is(select, input):disabled { background: var(--tenant-surface-subtle, #f7f9f7); color: var(--tenant-muted, #718379); opacity: 1; }
.appointment-form button:disabled { cursor: not-allowed; }
.patient-modal-backdrop { position: fixed; z-index: 20; inset: 0; display: grid; place-items: center; padding: 20px; background: rgba(20, 35, 27, .48); }
.patient-modal { width: min(100%, 620px); max-height: min(90vh, 760px); margin: 0; padding: 26px; overflow-y: auto; box-shadow: 0 20px 60px rgba(20, 40, 30, .24); }
.patient-modal-heading { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; margin-bottom: 18px; }
.patient-modal-heading h3 { margin-bottom: 6px; }
.patient-modal-close { width: 36px; height: 36px; flex-shrink: 0; border: 0; border-radius: 8px; background: var(--tenant-surface-subtle, #f7f9f7); color: var(--tenant-ink, #385044); font-size: 24px; line-height: 1; }
.patient-modal form { max-width: none; }
.field-help { margin-top: 8px !important; font-size: 12px !important; }
.inline-action { margin-top: 12px; }
.visibility-field { border: 0; margin: 20px 0 0; padding: 0; min-width: 0; }
.visibility-field legend { color: var(--tenant-ink, #385044); font-size: 13px; font-weight: 650; }
.visibility-options { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-top: 8px; }
.visibility-option { display: flex !important; align-items: flex-start; gap: 10px; padding: 14px; margin: 0 !important; border: 1px solid var(--tenant-border, #dce5de); border-radius: 8px; }
.visibility-option input, .checkbox-label input { width: auto; height: auto; margin: 3px 0 0; }
.visibility-option small { display: block; margin-top: 5px; font-weight: 400; line-height: 1.5; }
.checkbox-label { display: flex !important; align-items: flex-start; gap: 8px; }
.calendar-section { margin-top: 28px; }
.slot-picker { margin-top: 16px; }
.slot-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(100px, 1fr)); gap: 8px; margin-top: 12px; }
.slot-button { display: grid; gap: 2px; min-height: 48px; padding: 8px 10px; border: 1px solid var(--tenant-border, #dce5de); border-radius: 8px; background: #fff; color: var(--tenant-ink, #285d43); font-size: 13px; font-weight: 700; cursor: pointer; }
.slot-button small { color: var(--tenant-muted, #718379); font-size: 10px; font-weight: 500; }
.slot-button:hover, .slot-selected { border-color: var(--tenant-ink, #285d43); background: var(--tenant-surface, #edf5ef); }
.calendar-holiday-note { margin: 10px 0; padding: 10px 12px; border-radius: 8px; background: var(--tenant-surface, #edf5ef); color: var(--tenant-ink, #285d43); font-size: 12px; }
.event-participants { display: grid; gap: 8px; margin: 20px 0 0; padding: 16px 0 0; border: 0; border-top: 1px solid var(--tenant-border, #e5ece6); }
.event-participants legend { padding-right: 8px; color: var(--tenant-ink, #285d43); font-weight: 700; }
.event-participants .field-help { margin: 0; }
.event-participant-option { display: flex !important; align-items: center; gap: 9px; padding: 8px 10px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 8px; }
.event-participant-option input { width: auto; }
.calendar-title { display: flex; align-items: start; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
.calendar-title .status-badge { white-space: nowrap; }
.comments { margin-top: 24px; }
.comment-row { display: flex; align-items: start; gap: 8px; margin-top: 8px; }
.comment-row textarea { flex: 1; min-width: 0; }
.summary-list { display: grid; gap: 8px; margin: 20px 0 0; }
.summary-list > div { padding: 12px; border: 1px solid var(--tenant-border, #e0e9e2); border-radius: 9px; background: var(--tenant-surface-subtle, #f7f9f7); }
.summary-list dt { color: var(--tenant-muted, #718379); font-size: 10px; font-weight: 700; letter-spacing: .8px; text-transform: uppercase; margin-bottom: 6px; }
.summary-list dd { margin: 0; font-size: 13px; font-weight: 650; overflow-wrap: anywhere; }
@media (max-width: 800px) {
  .appointment-layout { grid-template-columns: 1fr; }
}
@media (max-width: 760px) {
  .appointment-heading { align-items: flex-start; flex-direction: column; }
  .heading-actions { width: 100%; flex-wrap: wrap; }
}
@media (max-width: 480px) {
  .mode-grid { grid-template-columns: 1fr; }
  .visibility-options { grid-template-columns: 1fr; }
  .field-heading, .calendar-title { align-items: flex-start; flex-direction: column; }
}
</style>
