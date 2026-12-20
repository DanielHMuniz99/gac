<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { getCsrfToken, request } from '../../api'

const emit = defineEmits<{ 'session-expired': [] }>()

interface Patient { uid: string; name: string; birth_date: string; guardian_name: string | null; is_active: boolean }

const router = useRouter()
const patients = ref<Patient[]>([])
const search = ref('')
const loading = ref(true)
const starting = ref('')
const error = ref('')

const filtered = computed(() => {
  const term = search.value.trim().toLowerCase()
  return patients.value.filter((p) => p.is_active && p.name.toLowerCase().includes(term))
})

function fail(cause: unknown, fallback: string) {
  error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : fallback
}

onMounted(async () => {
  try {
    const response = await request('/api/patients')
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error('Não foi possível carregar os pacientes.')
    patients.value = (await response.json()).patients
  } catch (cause) {
    fail(cause, 'Não foi possível carregar os pacientes.')
  } finally {
    loading.value = false
  }
})

async function start(patient: Patient) {
  if (starting.value) return
  starting.value = patient.uid
  error.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request(`/api/patients/${patient.uid}/cycle`, { method: 'POST', headers: { 'X-CSRF-TOKEN': token } })
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error('Não foi possível iniciar o atendimento.')
    await router.push(`/ciclos/${(await response.json()).cycle.uid}`)
  } catch (cause) {
    fail(cause, 'Não foi possível iniciar o atendimento.')
  } finally {
    starting.value = ''
  }
}
</script>

<template>
  <div class="section-heading heading-row">
    <div>
      <span class="section-label">CONSULTÓRIO</span>
      <h2>Iniciar atendimento<span class="heading-dot">.</span></h2>
      <p class="subtitle">Selecione o paciente. O ciclo dele será aberto, ou criado caso ainda não exista.</p>
    </div>
    <RouterLink to="/consultorio" class="secondary-button">← Voltar</RouterLink>
  </div>
  <section class="content-card form-card">
    <label for="patient-search" class="search-label">Buscar paciente</label>
    <input id="patient-search" v-model="search" type="search" placeholder="Nome do paciente" autocomplete="off" />
    <p v-if="error" class="error notice-error" role="alert">{{ error }}</p>
    <p v-if="loading" class="empty-state" role="status">Carregando...</p>
    <p v-else-if="!filtered.length" class="empty-state">Nenhum paciente encontrado.</p>
    <ul v-else class="patient-picker">
      <li v-for="p in filtered" :key="p.uid">
        <div><strong>{{ p.name }}</strong><small>{{ new Date(p.birth_date + 'T00:00').toLocaleDateString('pt-BR') }}<template v-if="p.guardian_name"> · Resp.: {{ p.guardian_name }}</template></small></div>
        <button type="button" class="action-button" :disabled="!!starting" @click="start(p)">{{ starting === p.uid ? 'Abrindo...' : 'Iniciar' }}</button>
      </li>
    </ul>
  </section>
</template>
