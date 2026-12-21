<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { getCsrfToken, request } from '../../api'

const emit = defineEmits<{ 'session-expired': [] }>()
interface Patient { uid: string; name: string; birth_date: string; guardian_name: string | null; phone: string | null; email: string | null; is_active: boolean; created_at: string }
const route = useRoute()
const patient = ref<Patient | null>(null)
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const success = ref('')

async function load(uid: string) {
  loading.value = true
  error.value = ''
  try {
    const response = await request(`/api/patients/${uid}`)
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(response.status === 404 ? 'Paciente não encontrado.' : 'Não foi possível carregar o paciente.')
    patient.value = (await response.json()).patient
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
  <header class="section-heading heading-row patient-detail-heading">
    <div><span class="section-label">ATENDIMENTO</span><h2>{{ patient?.name ?? 'Paciente' }}<span class="heading-dot">.</span></h2><p class="subtitle">Cadastro e situação do paciente.</p></div>
    <RouterLink to="/pacientes" class="secondary-button">← Voltar</RouterLink>
  </header>
  <p v-if="loading" class="empty-state" role="status">Carregando...</p>
  <p v-else-if="error && !patient" class="error notice-error" role="alert">{{ error }}</p>
  <template v-else-if="patient">
    <section class="content-card patient-detail-card">
      <div class="patient-detail-top"><h3>Dados do paciente</h3><span class="patient-state" :class="patient.is_active ? 'patient-active' : 'patient-inactive'">{{ patient.is_active ? 'Ativo' : 'Inativo' }}</span></div>
      <dl class="patient-detail-grid">
        <div><dt>Data de nascimento</dt><dd>{{ new Date(`${patient.birth_date}T00:00`).toLocaleDateString('pt-BR') }}</dd></div>
        <div><dt>Responsável</dt><dd>{{ patient.guardian_name || '—' }}</dd></div>
        <div><dt>Telefone</dt><dd>{{ patient.phone || '—' }}</dd></div>
        <div><dt>E-mail</dt><dd>{{ patient.email || '—' }}</dd></div>
      </dl>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <p v-if="success" class="notice notice-success" role="status">{{ success }}</p>
      <button v-if="!patient.is_active" type="button" class="action-button" :disabled="busy" @click="reactivate">{{ busy ? 'Reativando...' : 'Reativar paciente' }}</button>
    </section>
  </template>
</template>

<style scoped>
.patient-detail-heading { margin-bottom: 28px; }
.patient-detail-card { max-width: 760px; padding: 24px; }
.patient-detail-top { display: flex; align-items: center; justify-content: space-between; gap: 14px; }
.patient-detail-top h3 { margin: 0; }
.patient-state { padding: 6px 10px; border-radius: 18px; font-size: 11px; font-weight: 700; }
.patient-active { background: #eaf5ec; color: #356d49; }
.patient-inactive { background: #f5eeee; color: #915454; }
.patient-detail-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; margin: 22px 0; }
.patient-detail-grid dt { margin-bottom: 5px; color: var(--tenant-muted, #718379); font-size: 11px; }
.patient-detail-grid dd { margin: 0; color: var(--tenant-ink, #233832); font-size: 13px; font-weight: 650; overflow-wrap: anywhere; }
@media (max-width: 600px) { .patient-detail-card { padding: 20px; } .patient-detail-grid { grid-template-columns: 1fr; gap: 13px; } }
</style>
