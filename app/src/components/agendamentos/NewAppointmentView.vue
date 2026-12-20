<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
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
const selectedDate = ref(new Date())
const showNewService = ref(false)
const serviceName = ref('')
const serviceDuration = ref('')
const servicePrice = ref('')
const saveService = ref(false)
const comments = ref([{ id: 0, text: '' }])
let nextCommentId = 1
interface Patient { uid: string; name: string; birth_date: string; guardian_name: string | null; phone: string | null; email: string | null }
interface Therapist { uid: string; name: string; email: string; role: 'therapist' | 'master'; is_active: boolean }
interface Insurance { uid: string; name: string; description: string | null; is_active: boolean }
const patients = ref<Patient[]>([])
const selectedPatientUid = ref('')
const patientsLoading = ref(false)
const patientsError = ref('')
const therapists = ref<Therapist[]>([])
const selectedTherapistUid = ref('')
const therapistsLoading = ref(false)
const therapistsError = ref('')
const insurances = ref<Insurance[]>([])
const selectedInsuranceUid = ref('')
const insurancesLoading = ref(false)
const insurancesError = ref('')
const showNewPatient = ref(false)
const patientSaving = ref(false)
const patientError = ref('')
const newPatient = ref({ name: '', birth_date: '', guardian_name: '', phone: '', email: '' })

const selectedMode = computed(() => modes.find((item) => item.id === mode.value)!.title)
const selectedPatientName = computed(() => patients.value.find((patient) => patient.uid === selectedPatientUid.value)?.name ?? 'Não selecionado')
const selectedTherapistName = computed(() => therapists.value.find((therapist) => therapist.uid === selectedTherapistUid.value)?.name ?? 'Ainda não definido')
const selectedInsuranceName = computed(() => insurances.value.find((insurance) => insurance.uid === selectedInsuranceUid.value)?.name ?? 'Particular / sem convênio')
const summaryDate = computed(() => mode.value === 'event'
  ? (!eventDate.value && !eventTime.value
      ? 'Aguardando escolha'
      : `${eventDate.value ? eventDate.value.split('-').reverse().join('/') : 'Sem data'}${eventTime.value ? ` às ${eventTime.value}` : ''}`)
  : `${selectedDate.value.toLocaleDateString('pt-BR')} · horário não selecionado`)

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
})

function cancelNewService() {
  showNewService.value = false
  serviceName.value = ''
  serviceDuration.value = ''
  servicePrice.value = ''
  saveService.value = false
}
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
        <p>Preencha as informações para visualizar o resumo. Nada será salvo.</p>
        <form @submit.prevent>
          <template v-if="mode === 'event'">
            <label for="event-name">Nome para o evento</label>
            <input id="event-name" v-model="eventName" type="text" placeholder="Ex.: reunião clínica ou treinamento" />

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
              <p class="field-help">A privacidade será aplicada quando o cadastro for implementado.</p>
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
              <option v-for="patient in patients" :key="patient.uid" :value="patient.uid">{{ patient.name }}</option>
            </select>
          </template>

          <div class="field-grid">
            <div>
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
          <p v-if="mode === 'event'" class="field-help">A seleção de profissionais adicionais estará disponível após a integração.</p>

          <template v-if="mode === 'service'">
            <label for="appointment-procedure">Procedimento do convênio</label>
            <select id="appointment-procedure" disabled>
              <option>Seleção disponível após integração</option>
            </select>
            <p class="field-help">Os procedimentos dependerão do convênio e do profissional selecionados.</p>
            <button type="button" class="secondary-button inline-action" disabled>+ Cadastrar guia</button>

            <div class="field-heading">
              <label for="appointment-service">Serviço</label>
              <button type="button" class="secondary-button" :aria-expanded="showNewService" @click="showNewService = !showNewService">
                {{ showNewService ? 'Fechar' : '+ Novo serviço' }}
              </button>
            </div>
            <select id="appointment-service" disabled>
              <option>Seleção disponível após integração</option>
            </select>

            <div v-if="showNewService" class="new-service">
              <h3>Novo serviço</h3>
              <label for="service-name">Nome do serviço</label>
              <input id="service-name" v-model="serviceName" type="text" />
              <div class="field-grid">
                <div>
                  <label for="service-duration">Duração (minutos)</label>
                  <input id="service-duration" v-model="serviceDuration" type="number" min="1" />
                </div>
                <div>
                  <label for="service-price">Preço <span class="optional">(opcional)</span></label>
                  <input id="service-price" v-model="servicePrice" type="text" inputmode="decimal" placeholder="0,00" />
                </div>
              </div>
              <label class="checkbox-label"><input v-model="saveService" type="checkbox" /> Salvar serviço para uso futuro</label>
              <p class="field-help">Nesta prévia, o serviço não será cadastrado.</p>
              <button type="button" class="secondary-button inline-action" @click="cancelNewService">Cancelar novo serviço</button>
            </div>

            <div class="calendar-section">
              <div class="calendar-title">
                <div>
                  <h3>Calendário inteligente</h3>
                  <p>Selecione uma data para a prévia. A disponibilidade ainda não é verificada.</p>
                </div>
                <span class="status-badge">Não integrado</span>
              </div>
              <MonthCalendar v-model="selectedDate" />
              <p class="condition-note">Os horários disponíveis serão exibidos após a integração.</p>
            </div>
          </template>

          <div v-else class="field-grid">
            <div>
              <label for="event-date">Data</label>
              <input id="event-date" v-model="eventDate" type="date" />
            </div>
            <div>
              <label for="event-time">Hora</label>
              <input id="event-time" v-model="eventTime" type="time" />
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
            <button type="submit" class="action-button" disabled>Salvar agendamento</button>
          </div>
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
          <div><dt>Profissional</dt><dd>{{ mode === 'event' && !selectedTherapistUid ? 'Ainda não definido' : selectedTherapistName }}</dd></div>
          <div v-if="mode === 'service'"><dt>Convênio</dt><dd>{{ selectedInsuranceName }}</dd></div>
          <div><dt>{{ mode === 'event' ? 'Evento' : 'Serviço' }}</dt><dd>{{ mode === 'event' ? eventName || 'Aguardando nome' : (showNewService && serviceName) || 'Aguardando seleção' }}</dd></div>
          <div><dt>Data e hora</dt><dd>{{ summaryDate }}</dd></div>
        </dl>
      </section>
      <section class="content-card form-card" aria-labelledby="guidance-title">
        <h3 id="guidance-title">Boas práticas</h3>
        <p>Confira os dados antes de registrar um atendimento ou evento.</p>
        <p class="condition-note">Use um paciente já cadastrado para manter o histórico organizado.</p>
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
.new-service { margin-top: 16px; padding: 18px; border: 1px solid var(--tenant-border, #dce5de); border-radius: 10px; }
.checkbox-label { display: flex !important; align-items: flex-start; gap: 8px; }
.calendar-section { margin-top: 28px; }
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
