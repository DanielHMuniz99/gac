<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import { getCsrfToken, request } from '../../api'

const emit = defineEmits<{ 'session-expired': [] }>()
const weekdays = [
  { value: 0, label: 'Dom' }, { value: 1, label: 'Seg' }, { value: 2, label: 'Ter' },
  { value: 3, label: 'Qua' }, { value: 4, label: 'Qui' }, { value: 5, label: 'Sex' }, { value: 6, label: 'Sáb' },
]
interface Patient { uid: string; name: string; is_active: boolean }
interface Therapist { uid: string; name: string; role: 'therapist' | 'master'; is_active: boolean }
interface Service { uid: string; name: string; duration_minutes: number; price: string | null; is_active: boolean }
interface Insurance { uid: string; name: string; is_active: boolean }
interface Slot { starts_at: string; ends_at: string }

function localDate(date = new Date()) {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

const patients = ref<Patient[]>([])
const therapists = ref<Therapist[]>([])
const services = ref<Service[]>([])
const insurances = ref<Insurance[]>([])
const patientsError = ref('')
const therapistsError = ref('')
const servicesError = ref('')
const insurancesError = ref('')
const selectedPatientUid = ref('')
const selectedTherapistUid = ref('')
const selectedServiceUid = ref('')
const selectedInsuranceUid = ref('')
const therapistServiceUids = ref<string[]>([])
const startsOn = ref(localDate())
const startsAt = ref('')
const frequency = ref<'once' | 'daily' | 'weekly' | 'monthly'>('weekly')
const interval = ref(1)
const selectedWeekdays = ref<number[]>([new Date().getDay()])
const endsType = ref<'date' | 'occurrences'>('occurrences')
const endsOn = ref('')
const occurrenceCount = ref(8)
const notes = ref('')
const slots = ref<Slot[]>([])
const calendarHoliday = ref<{ name: string; behavior: 'block' | 'allow' | 'confirm' } | null>(null)
const slotsLoading = ref(false)
const slotsError = ref('')
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const success = ref('')
let availabilityRequest = 0
let serviceRequest = 0

const selectedService = computed(() => services.value.find((service) => service.uid === selectedServiceUid.value))
const minEndDate = computed(() => startsOn.value)
const loadError = computed(() => patientsError.value || therapistsError.value || servicesError.value || insurancesError.value)

async function loadReferenceData() {
  loading.value = true
  patientsError.value = ''
  therapistsError.value = ''
  servicesError.value = ''
  insurancesError.value = ''
  const results = await Promise.allSettled([
    request('/api/patients'), request('/api/therapists'), request('/api/services'), request('/api/insurances'),
  ])
  const paths = ['/api/patients', '/api/therapists', '/api/services', '/api/insurances']
  const errors = [patientsError, therapistsError, servicesError, insurancesError]
  for (let index = 0; index < results.length; index++) {
    const result = results[index]
    if (result.status === 'rejected') {
      errors[index].value = result.reason instanceof TypeError ? 'Não foi possível conectar à API.' : 'Não foi possível carregar os dados.'
      continue
    }
    const response = result.value
    if (response.status === 401) { emit('session-expired'); continue }
    if (!response.ok) {
      errors[index].value = response.status === 403 ? 'Você não tem permissão para acessar esses dados.' : 'Não foi possível carregar os dados.'
      continue
    }
    const data = await response.json()
    if (paths[index] === '/api/patients') patients.value = data.patients.filter((patient: Patient) => patient.is_active)
    if (paths[index] === '/api/therapists') therapists.value = data.therapists.filter((therapist: Therapist) => therapist.role === 'therapist' && therapist.is_active)
    if (paths[index] === '/api/services') services.value = data.services.filter((service: Service) => service.is_active)
    if (paths[index] === '/api/insurances') insurances.value = data.insurances.filter((insurance: Insurance) => insurance.is_active)
  }
  loading.value = false
}

async function loadTherapistServices(uid: string) {
  const requestId = ++serviceRequest
  therapistServiceUids.value = []
  if (!uid) return
  try {
    const response = await request(`/api/therapists/${uid}/services`)
    if (requestId !== serviceRequest) return
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error('Não foi possível carregar os serviços deste profissional.')
    therapistServiceUids.value = (await response.json()).service_uids
    if (selectedServiceUid.value && !therapistServiceUids.value.includes(selectedServiceUid.value)) selectedServiceUid.value = ''
  } catch (cause) {
    if (requestId === serviceRequest) slotsError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar os serviços.'
  }
}

async function loadSlots() {
  const requestId = ++availabilityRequest
  slots.value = []
  calendarHoliday.value = null
  startsAt.value = ''
  slotsError.value = ''
  if (!selectedPatientUid.value || !selectedTherapistUid.value || !selectedServiceUid.value || !startsOn.value || !therapistServiceUids.value.includes(selectedServiceUid.value)) return
  slotsLoading.value = true
  try {
    const query = new URLSearchParams({
      patient_uid: selectedPatientUid.value,
      therapist_uid: selectedTherapistUid.value,
      service_uid: selectedServiceUid.value,
      date: startsOn.value,
    })
    if (selectedInsuranceUid.value) query.set('insurance_uid', selectedInsuranceUid.value)
    const response = await request(`/api/availability/slots?${query}`)
    if (requestId !== availabilityRequest) return
    if (response.status === 401) { emit('session-expired'); return }
    const data = await response.json().catch(() => ({}))
    if (!response.ok) throw new Error(data.message || 'Não foi possível consultar os horários iniciais.')
    slots.value = data.slots
    calendarHoliday.value = data.calendar_holiday
  } catch (cause) {
    if (requestId === availabilityRequest) slotsError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível consultar os horários.'
  } finally {
    if (requestId === availabilityRequest) slotsLoading.value = false
  }
}

watch(selectedTherapistUid, (uid) => { void loadTherapistServices(uid) })
watch([selectedPatientUid, selectedTherapistUid, selectedServiceUid, selectedInsuranceUid, startsOn, therapistServiceUids], () => { void loadSlots() })
watch(startsOn, (date, previousDate) => {
  const previousWeekday = new Date(`${previousDate}T12:00:00`).getDay()
  if (selectedWeekdays.value.length === 1 && selectedWeekdays.value[0] === previousWeekday) {
    selectedWeekdays.value = [new Date(`${date}T12:00:00`).getDay()]
  }
  if (!selectedWeekdays.value.length) selectedWeekdays.value = [new Date(`${date}T12:00:00`).getDay()]
  if (endsOn.value && endsOn.value < date) endsOn.value = date
})

async function createSeries() {
  if (!startsAt.value || !selectedService.value) return
  saving.value = true
  error.value = ''
  success.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request('/api/appointment-series', {
      method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({
        patient_uid: selectedPatientUid.value,
        therapist_uid: selectedTherapistUid.value,
        service_uid: selectedServiceUid.value,
        insurance_uid: selectedInsuranceUid.value || null,
        starts_on: startsOn.value,
        starts_at: startsAt.value,
        frequency: frequency.value,
        interval: interval.value,
        weekdays: frequency.value === 'weekly' ? selectedWeekdays.value : undefined,
        ends_type: frequency.value === 'once' ? undefined : endsType.value,
        ends_on: endsType.value === 'date' ? endsOn.value : undefined,
        occurrence_count: endsType.value === 'occurrences' ? occurrenceCount.value : undefined,
        notes: notes.value.trim() || null,
      }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) {
      const firstError = Object.values(data.errors ?? {}).flat()[0]
      throw new Error(firstError || data.message || 'Não foi possível criar a série.')
    }
    success.value = `Série criada com ${data.series.appointment_uids.length} atendimento(s). As sessões foram adicionadas à agenda.`
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível criar a série.'
  } finally { saving.value = false }
}

onMounted(loadReferenceData)
</script>

<template>
  <header class="section-heading series-heading">
    <div>
      <span class="section-label">AGENDA</span>
      <h2>Nova série<span class="heading-dot">.</span></h2>
      <p class="subtitle">Configure atendimentos recorrentes. Todas as datas são validadas antes de salvar.</p>
    </div>
    <RouterLink to="/agendamentos" class="secondary-button">← Voltar para agenda</RouterLink>
  </header>

  <section class="content-card form-card series-card">
    <p v-if="loading" class="series-message" role="status">Carregando pacientes e serviços...</p>
    <p v-else-if="loadError" class="error" role="alert">{{ loadError }} <button type="button" class="text-button" @click="loadReferenceData">Tentar novamente</button></p>
    <form v-else @submit.prevent="createSeries">
      <h3>Atendimento</h3>
      <div class="series-grid">
        <label>Paciente
          <select v-model="selectedPatientUid" required><option value="">Selecione um paciente</option><option v-for="patient in patients" :key="patient.uid" :value="patient.uid">{{ patient.name }}</option></select>
        </label>
        <label>Profissional
          <select v-model="selectedTherapistUid" required><option value="">Selecione um profissional</option><option v-for="therapist in therapists" :key="therapist.uid" :value="therapist.uid">{{ therapist.name }}</option></select>
        </label>
        <label>Serviço
          <select v-model="selectedServiceUid" required :disabled="!selectedTherapistUid"><option value="">{{ selectedTherapistUid ? 'Selecione um serviço' : 'Selecione o profissional primeiro' }}</option><option v-for="service in services.filter((item) => therapistServiceUids.includes(item.uid))" :key="service.uid" :value="service.uid">{{ service.name }} · {{ service.duration_minutes }} min</option></select>
        </label>
        <label>Convênio
          <select v-model="selectedInsuranceUid"><option value="">Particular / sem convênio</option><option v-for="insurance in insurances" :key="insurance.uid" :value="insurance.uid">{{ insurance.name }}</option></select>
        </label>
      </div>

      <h3 class="series-section-title">Recorrência</h3>
      <div class="series-grid">
        <label>Primeira data<input v-model="startsOn" type="date" :min="localDate()" required /></label>
        <label>Horário
          <select v-model="startsAt" required :disabled="slotsLoading || !slots.length"><option value="">{{ slotsLoading ? 'Consultando horários...' : slots.length ? 'Selecione um horário' : 'Nenhum horário disponível' }}</option><option v-for="slot in slots" :key="slot.starts_at" :value="slot.starts_at">{{ slot.starts_at }}–{{ slot.ends_at }}</option></select>
        </label>
        <label>Frequência<select v-model="frequency"><option value="once">Uma vez</option><option value="daily">Diária</option><option value="weekly">Semanal</option><option value="monthly">Mensal</option></select></label>
        <label v-if="frequency !== 'once'">Repetir a cada<input v-model.number="interval" type="number" min="1" max="52" required /><small>Intervalo em dias, semanas ou meses.</small></label>
      </div>
      <p v-if="slotsError" class="error" role="alert">{{ slotsError }}</p>
      <p v-if="calendarHoliday" class="series-hint">{{ calendarHoliday.name }}: {{ calendarHoliday.behavior === 'block' ? 'a agenda fica fechada nesta data.' : calendarHoliday.behavior === 'confirm' ? 'os horários estão liberados com aviso.' : 'os horários estão liberados normalmente.' }}</p>
      <fieldset v-if="frequency === 'weekly'" class="weekday-picker">
        <legend>Dias da semana</legend>
        <label v-for="day in weekdays" :key="day.value" :class="{ selected: selectedWeekdays.includes(day.value) }"><input v-model="selectedWeekdays" type="checkbox" :value="day.value" />{{ day.label }}</label>
      </fieldset>
      <div v-if="frequency !== 'once'" class="series-grid series-ending">
        <label>Encerrar por
          <select v-model="endsType"><option value="occurrences">Quantidade de ocorrências</option><option value="date">Data final</option></select>
        </label>
        <label v-if="endsType === 'occurrences'">Quantidade<input v-model.number="occurrenceCount" type="number" min="1" max="1000" required /></label>
        <label v-else>Data final<input v-model="endsOn" type="date" :min="minEndDate" :max="`${Number(startsOn.slice(0, 4)) + 2}${startsOn.slice(4)}`" required /><small>Limite de 24 meses para esta série.</small></label>
      </div>
      <label class="series-notes">Observações<textarea v-model="notes" rows="3" maxlength="5000" /></label>

      <p class="series-hint">A série só será gravada se todas as ocorrências estiverem disponíveis. Para séries longas, escolha até 1.000 sessões ou uma data final em até 24 meses.</p>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <p v-if="success" class="notice notice-success" role="status">{{ success }}</p>
      <div class="form-actions"><RouterLink to="/agendamentos" class="secondary-button">Cancelar</RouterLink><button class="action-button" type="submit" :disabled="saving || !selectedPatientUid || !selectedTherapistUid || !selectedServiceUid || !startsAt || (frequency === 'weekly' && !selectedWeekdays.length)">{{ saving ? 'Validando e salvando...' : 'Criar série' }}</button></div>
    </form>
  </section>
</template>

<style scoped>
.series-heading { margin-bottom: 20px; }
.series-heading h2 { margin-top: 7px; }
.series-card { max-width: 900px; }
.series-card form { max-width: none; }
.series-card h3 { margin: 0 0 18px; }
.series-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 18px; }
.series-grid label { display: grid; gap: 7px; min-width: 0; }
.series-grid small { color: var(--tenant-muted, #718379); font-weight: 400; }
.series-section-title { margin-top: 30px !important; padding-top: 22px; border-top: 1px solid var(--tenant-border, #e5ece6); }
.weekday-picker { display: flex; flex-wrap: wrap; gap: 8px; margin: 22px 0 0; padding: 0; border: 0; }
.weekday-picker legend { width: 100%; margin-bottom: 8px; color: var(--tenant-ink, #385044); font-size: 13px; font-weight: 650; }
.weekday-picker label { display: inline-flex; align-items: center; gap: 6px; margin: 0; padding: 8px 11px; border: 1px solid var(--tenant-border, #dce5de); border-radius: 20px; cursor: pointer; }
.weekday-picker label.selected { border-color: var(--tenant-ink, #285d43); background: var(--tenant-surface, #edf5ef); }
.weekday-picker input { width: auto; margin: 0; }
.series-ending { margin-top: 8px; }
.series-notes { display: grid !important; gap: 7px; }
.series-hint { margin-top: 22px; padding: 12px 14px; border-radius: 8px; background: var(--tenant-surface, #edf5ef); color: var(--tenant-muted, #5c7164); font-size: 12px; line-height: 1.6; }
.series-message { margin: 8px 0; color: var(--tenant-muted, #718379); }
@media (max-width: 680px) { .series-grid { grid-template-columns: 1fr; } }
</style>
